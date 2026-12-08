import { supabase } from './supabase';
import { DesignRoom } from './realtime';
import { exportProposalPdf } from './proposal-pdf';
import { localSolarAudit } from './solar/audit';
import * as turf from './solar/turf';
import {
    BASE_MONTHLY_YIELD_PER_KW,
    CAPEX_PKR_PER_KW,
    CO2_TONS_PER_KWH,
    SEASONAL_MONTHS,
    RECENT_SEARCHES_KEY,
    GUEST_DRAFT_KEY,
    PENDING_SAVE_KEY,
    MAX_RECENT_SEARCHES,
    MAX_UNDO_STEPS,
} from './solar/constants';
import {
    toTurfRing,
    computePolygonArea,
    computePrimaryAzimuth,
    generatePanelLayout,
    haversineKm,
} from './solar/geometry';
import {
    getThemeHex,
    formatCoords,
    resolveZoomForType,
    formatTag,
    formatDistance,
    bearingToCardinal,
    isPointInQuad,
    formatPKR as formatCurrency,
    slugify,
    escapeHtml,
} from './solar/format';

export function registerEliteVision(Alpine) {
    const CARTO_KEY = 'cb1_58l9_1_86bbdf511fd4dc50df84b18d';
    const ESRI_BASE = 'https://server.arcgisonline.com/ArcGIS/rest/services';

    // qrcode is only pulled in when a live session is shared.
    const toQrDataUrl = async (text) => {
        const { default: QRCode } = await import('qrcode');
        return QRCode.toDataURL(text, {
            margin: 1,
            width: 260,
            color: { dark: '#09090b', light: '#f4f4f5' },
        });
    };

    const createSolarCanvasLayer = () => {
        if (typeof L === 'undefined') return null;

        const SolarCanvasLayer = L.Layer.extend({
            initialize() {
                this._panels = [];
                this._disabledSet = new Set();
                this._hoveredId = null;
                this._tiltAngle = 18;
                this._orientation = 'portrait';
            },

            setData({ panels, disabledPanels, hoveredId, tiltAngle, orientation }) {
                if (panels !== undefined) this._panels = panels;
                if (disabledPanels !== undefined) this._disabledSet = new Set(disabledPanels);
                if (hoveredId !== undefined) this._hoveredId = hoveredId;
                if (tiltAngle !== undefined) this._tiltAngle = Number(tiltAngle) || 18;
                if (orientation !== undefined) this._orientation = orientation;
                this._redraw();
            },

            getEvents() {
                const events = {
                    moveend: this._reset,
                    zoomend: this._reset,
                    resize: this._reset,
                    viewreset: this._reset
                };
                if (this._map && this._map.options.zoomAnimation) {
                    events.zoomanim = this._animateZoom;
                }
                return events;
            },

            onAdd(map) {
                this._map = map;
                this._canvas = L.DomUtil.create('canvas', 'leaflet-zoom-animated');
                this._canvas.style.pointerEvents = 'none';
                map.getPanes().overlayPane.appendChild(this._canvas);
                this._reset();
            },

            onRemove() {
                if (this._canvas && this._canvas.parentNode) {
                    this._canvas.parentNode.removeChild(this._canvas);
                }
                this._canvas = null;
                this._map = null;
            },

            _animateZoom(e) {
                if (!this._map || !this._map._loaded || !this._map._mapPane || !this._canvas) return;
                if (!e || !e.center || typeof e.zoom !== 'number') return;
                try {
                    const scale = this._map.getZoomScale(e.zoom);
                    const nw = this._map.getBounds().getNorthWest();
                    const offset = this._map._latLngToNewLayerPoint(nw, e.zoom, e.center);
                    L.DomUtil.setTransform(this._canvas, offset, scale);
                } catch {
                    // Ignore transient frames if map pane is detaching
                }
            },

            _reset() {
                if (!this._map || !this._map._loaded || !this._map._mapPane || !this._canvas) return;
                if (this._map._animatingZoom) return;
                try {
                    const bounds = this._map.getBounds();
                    const topLeft = this._map.latLngToLayerPoint(bounds.getNorthWest());
                    const size = this._map.getSize();
                    const dpr = Math.min(window.devicePixelRatio || 1, 2);

                    L.DomUtil.setPosition(this._canvas, topLeft);
                    this._canvas.width = Math.round(size.x * dpr);
                    this._canvas.height = Math.round(size.y * dpr);
                    this._canvas.style.width = `${size.x}px`;
                    this._canvas.style.height = `${size.y}px`;
                    this._topLeft = topLeft;
                    this._size = size;
                    this._dpr = dpr;

                    this._redraw();
                } catch {
                    // Ignore transient frames
                }
            },

            _redraw() {
                if (!this._map || !this._map._loaded || !this._canvas || !this._topLeft) return;
                if (this._map._animatingZoom) return;

                const ctx = this._canvas.getContext('2d');
                if (!ctx) return;

                const dpr = this._dpr || 1;
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                ctx.clearRect(0, 0, this._size.x, this._size.y);

                if (!this._panels || this._panels.length === 0) return;

                const zoom = this._map.getZoom();
                const bounds = this._map.getBounds();
                const padLat = (bounds.getNorth() - bounds.getSouth()) * 0.08;
                const padLng = (bounds.getEast() - bounds.getWest()) * 0.08;
                const minLat = bounds.getSouth() - padLat;
                const maxLat = bounds.getNorth() + padLat;
                const minLng = bounds.getWest() - padLng;
                const maxLng = bounds.getEast() + padLng;

                const accent = getThemeHex('--accent-text', '#6aa6e0');
                const shadowOffset = Math.max(1, Math.round((this._tiltAngle / 40) * 3.5));

                for (let i = 0; i < this._panels.length; i++) {
                    const panel = this._panels[i];
                    const b = panel.bbox;
                    if (b && (b.maxLat < minLat || b.minLat > maxLat || b.maxLng < minLng || b.minLng > maxLng)) {
                        continue;
                    }

                    const isDisabled = this._disabledSet.has(panel.id);
                    const isHovered = this._hoveredId === panel.id;

                    const pts = panel.corners.map((c) => {
                        const lp = this._map.latLngToLayerPoint([c.lat, c.lng]);
                        return { x: lp.x - this._topLeft.x, y: lp.y - this._topLeft.y };
                    });

                    if (pts.length < 4) continue;

                    if (!isDisabled && zoom >= 18) {
                        ctx.beginPath();
                        ctx.moveTo(pts[0].x + shadowOffset, pts[0].y + shadowOffset);
                        ctx.lineTo(pts[1].x + shadowOffset, pts[1].y + shadowOffset);
                        ctx.lineTo(pts[2].x + shadowOffset, pts[2].y + shadowOffset);
                        ctx.lineTo(pts[3].x + shadowOffset, pts[3].y + shadowOffset);
                        ctx.closePath();
                        ctx.fillStyle = 'rgba(2, 6, 23, 0.52)';
                        ctx.fill();
                    }

                    ctx.beginPath();
                    ctx.moveTo(pts[0].x, pts[0].y);
                    ctx.lineTo(pts[1].x, pts[1].y);
                    ctx.lineTo(pts[2].x, pts[2].y);
                    ctx.lineTo(pts[3].x, pts[3].y);
                    ctx.closePath();

                    if (isDisabled) {
                        ctx.fillStyle = isHovered ? 'rgba(209, 52, 62, 0.28)' : 'rgba(148, 163, 184, 0.14)';
                        ctx.fill();
                        ctx.strokeStyle = isHovered ? 'rgba(240, 106, 114, 0.75)' : 'rgba(148, 163, 184, 0.35)';
                        ctx.lineWidth = 0.8;
                        ctx.stroke();
                        continue;
                    }

                    ctx.fillStyle = isHovered ? 'rgba(26, 70, 123, 0.94)' : 'rgba(16, 42, 74, 0.9)';
                    ctx.fill();

                    if (zoom >= 19) {
                        ctx.strokeStyle = 'rgba(106, 166, 224, 0.26)';
                        ctx.lineWidth = 0.6;
                        ctx.beginPath();
                        ctx.moveTo((pts[0].x + pts[1].x) * 0.5, (pts[0].y + pts[1].y) * 0.5);
                        ctx.lineTo((pts[3].x + pts[2].x) * 0.5, (pts[3].y + pts[2].y) * 0.5);
                        for (let s = 1; s <= 3; s++) {
                            const t = s / 4;
                            ctx.moveTo(pts[0].x + (pts[3].x - pts[0].x) * t, pts[0].y + (pts[3].y - pts[0].y) * t);
                            ctx.lineTo(pts[1].x + (pts[2].x - pts[1].x) * t, pts[1].y + (pts[2].y - pts[1].y) * t);
                        }
                        ctx.stroke();

                        ctx.beginPath();
                        ctx.moveTo(pts[0].x, pts[0].y);
                        ctx.lineTo(pts[1].x, pts[1].y);
                        ctx.lineTo(pts[2].x, pts[2].y);
                        ctx.lineTo(pts[3].x, pts[3].y);
                        ctx.closePath();
                    }

                    ctx.strokeStyle = isHovered ? '#ffffff' : accent;
                    ctx.lineWidth = isHovered ? 1.5 : 0.9;
                    ctx.stroke();
                }
            }
        });

        return new SolarCanvasLayer();
    };

    Alpine.data('eliteVisionApp', () => {
        // Non-reactive Leaflet & internal controller references (never wrapped in Alpine Proxy)
        let map = null;
        let tileLayers = {};
        let currentTileLayer = null;
        let roofPolygonLayer = null;
        let setbackPolygonLayer = null;
        let solarCanvasLayer = null;
        let obstacleLayerGroup = null;
        let draftLayerGroup = null;
        let editHandlesGroup = null;
        let measureLayerGroup = null;
        let nearbyLayerGroup = null;
        let remoteCursorLayer = null;
        let searchPin = null;

        let searchTimer = null;
        let searchAbort = null;
        let nearbyAbort = null;
        let irradianceAbort = null;
        let irradianceCache = {};
        let irradianceKey = null;
        let isFlyingToNeighbor = false;
        let coordFramePending = false;
        let liveRoom = null;
        let cursorBroadcastAt = 0;
        let remoteCursorMarkers = new Map();

        const safeFlyTo = (lat, lng, zoom = 19, options = {}) => {
            if (!map || !map._loaded) return;
            map.stop();
            map.closePopup();
            map.flyTo([lat, lng], zoom, options);
        };

        return {
            modalOpen: false,
            modalClosing: false,
            projectsOpen: false,
            projectsClosing: false,
            menuOpen: false,
            searchOpen: false,
            searchQuery: '',
            searchLoading: false,
            highlightedIndex: -1,
            recentSearches: [],
            remoteResults: [],
            authReady: false,
            savingProject: false,

            // Authenticated User State (Supabase OAuth -> Laravel Session)
            currentUser: null,
            authLoading: false,
            authProvider: null,

            // Tool & Layer State (Starts clean with no fake default roof)
            activeTool: 'select',
            activeLayer: 'satellite',
            selectedWattage: 585,
            orientation: 'portrait',
            tiltAngle: 18,
            setbackPct: 14,
            tariffPkrPerKwh: 60,
            selfConsumptionPct: 75,
            exportTariffPkrPerKwh: 11,
            liveGhi: null,
            liveSeasonalMonths: null,
            irradianceSource: 'Model',
            irradianceLoading: false,
            activeCoords: '33.9982° N, 71.4799° E',

            // Active Roof Workspace State (Empty until user draws or loads a survey)
            activeProjectId: null,
            roofName: 'Untitled Roof Survey',
            roofVertices: [],
            obstacles: [],
            generatedPanels: [],
            disabledPanels: [],
            hoveredPanelId: null,
            setbackRing: [],
            rowPitchM: 0,
            clearGapM: 0,
            undoStack: [],

            // User's Saved Cloud Projects & Real 500m PostGIS Neighbors
            savedProjects: [],
            nearbyEnabled: true,
            nearbyRadiusMeters: 500,
            nearbyNeighbors: [],
            nearbyApiEndpoint: '/api/projects/nearby',

            // Right drawer navigation (Overview / Engineering / Grid)
            drawerTab: 'overview',

            // Supabase Edge Function AI audit
            aiAudit: null,
            aiAuditLoading: false,
            aiAuditSource: null,
            aiAuditError: null,

            // Supabase Realtime co-design room (Presence + Broadcast)
            liveRoomCode: null,
            liveSessionId: null,
            liveStatus: 'offline',
            activePeers: [],
            peersCount: 0,
            applyingRemoteState: false,
            shareOpen: false,
            shareLoading: false,
            shareQr: null,
            shareUrl: '',
            shareCopied: false,
            lastProposalUrl: null,
            lastProposalPath: null,
            pdfLoading: false,

            // Live In-Progress Drawing / Measurement State
            draftVertices: [],
            hoverLatLng: null,
            measurePoints: [],
            measureTotalMeters: 0,

            mapLayers: [
                { id: 'satellite', label: 'Satellite' },
                { id: 'esri', label: 'Esri' },
                { id: 'dark', label: 'Dark Grid' },
                { id: 'irradiance', label: 'Irradiance' }
            ],
            quickSites: [
                {
                    title: 'University of Engineering & Technology Peshawar',
                    subtitle: 'University Road, Peshawar',
                    coords: '33.9982° N, 71.4799° E',
                    lat: 33.9982,
                    lng: 71.4799,
                    zoom: 19,
                    tag: 'University'
                },
                {
                    title: 'Business Incubation Center (BIC)',
                    subtitle: 'University of Peshawar',
                    coords: '34.0086° N, 71.4878° E',
                    lat: 34.0086,
                    lng: 71.4878,
                    zoom: 19,
                    tag: 'Campus'
                },
                {
                    title: 'University Town Commercial Hub',
                    subtitle: 'Jahangir Abad, Peshawar',
                    coords: '34.0014° N, 71.5032° E',
                    lat: 34.0014,
                    lng: 71.5032,
                    zoom: 18,
                    tag: 'Commercial'
                },
                {
                    title: 'Hayatabad Phase 5 Corporate Sector',
                    subtitle: 'Hayatabad, Peshawar',
                    coords: '33.9815° N, 71.4396° E',
                    lat: 33.9815,
                    lng: 71.4396,
                    zoom: 18,
                    tag: 'Industrial'
                },
                {
                    title: 'Saddar Cantonment Plaza',
                    subtitle: 'Mall Road, Peshawar',
                    coords: '33.9995° N, 71.5421° E',
                    lat: 33.9995,
                    lng: 71.5421,
                    zoom: 18,
                    tag: 'Grid Zone'
                }
            ],

            async init() {
                this.loadRecentSearches();

                this.$nextTick(() => {
                    this.initMap();
                    this.restoreGuestDraft();
                    this.rebuildLayout();
                });

                await this.initAuthSession();
                await this.joinRoomFromUrl();

                this.$watch('activeLayer', (layerKey) => {
                    if (!map || !tileLayers[layerKey]) return;
                    map.stop();
                    if (currentTileLayer) {
                        map.removeLayer(currentTileLayer);
                    }
                    currentTileLayer = tileLayers[layerKey].addTo(map);
                });

                this.$watch('orientation', () => {
                    this.disabledPanels = [];
                    this.rebuildLayout();
                });

                this.$watch('setbackPct', () => {
                    this.rebuildLayout();
                });

                this.$watch('tiltAngle', () => {
                    this.rebuildLayout();
                });

                this.$watch('selectedWattage', () => {
                    this.persistGuestDraft();
                });

                this.$watch('tariffPkrPerKwh', () => {
                    this.persistGuestDraft();
                });

                this.$watch('selfConsumptionPct', () => {
                    this.persistGuestDraft();
                });

                this.$watch('exportTariffPkrPerKwh', () => {
                    this.persistGuestDraft();
                });

                this.$watch('roofName', () => {
                    this.persistGuestDraft();
                });

                this.$watch('nearbyEnabled', () => {
                    this.renderNearbyMicrogrid();
                });

                window.EliteVision = {
                    getPayload: () => this.getProjectPayload(),
                    loadPayload: (payload) => this.loadProjectPayload(payload),
                    refreshNearby: () => this.refreshNearbyMicrogrid(),
                    refreshIrradiance: () => this.refreshIrradiance(),
                    runAudit: () => this.runAiAudit(),
                    share: () => this.shareLiveSession(),
                    clear: () => {
                        this.activeProjectId = null;
                        this.roofVertices = [];
                        this.obstacles = [];
                        this.disabledPanels = [];
                        this.clearGuestDraft();
                        this.rebuildLayout();
                    }
                };
            },

            destroy() {
                clearTimeout(searchTimer);
                searchAbort?.abort();
                nearbyAbort?.abort();
                irradianceAbort?.abort();
                liveRoom?.leave();
                if (map) {
                    map.stop();
                    map.remove();
                    map = null;
                }
            },

            get isAuthenticated() {
                return Boolean(this.currentUser && this.currentUser.id);
            },

            hydrateUserFromSupabase(sbUser) {
                if (!sbUser) return null;
                const meta = sbUser.user_metadata || {};
                return {
                    id: sbUser.id,
                    email: sbUser.email || '',
                    name: meta.full_name || meta.name || meta.user_name || (sbUser.email ? sbUser.email.split('@')[0] : 'Surveyor'),
                    avatar: meta.avatar_url || meta.picture || null
                };
            },

            // Supabase OAuth + Laravel Session Synchronization
            async initAuthSession() {
                if (supabase) {
                    supabase.auth.onAuthStateChange(async (event, session) => {
                        if ((event === 'SIGNED_IN' || event === 'TOKEN_REFRESHED') && session?.access_token) {
                            this.currentUser = this.hydrateUserFromSupabase(session.user);
                            this.authReady = true;
                            await this.syncSupabaseTokenToLaravel(session.access_token);
                        } else if (event === 'SIGNED_OUT') {
                            this.currentUser = null;
                            this.savedProjects = [];
                            this.activeProjectId = null;
                        }
                    });
                }
                try {
                    if (supabase) {
                        const { data } = await supabase.auth.getSession();
                        if (data?.session?.access_token) {
                            this.currentUser = this.hydrateUserFromSupabase(data.session.user);
                            this.authReady = true;
                            await this.syncSupabaseTokenToLaravel(data.session.access_token);
                            return;
                        }
                    }

                    const res = await fetch('/api/auth/me', {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin'
                    });

                    if (res.ok) {
                        const data = await res.json();
                        this.currentUser = data.user || null;
                        this.authReady = true;

                        if (this.isAuthenticated) {
                            await this.loadSavedProjects();
                            await this.flushPendingSaveIfNeeded();
                        }
                    }
                } catch {
                    if (!this.currentUser) {
                        this.currentUser = null;
                    }
                } finally {
                    this.authReady = true;
                }
            },

            async syncSupabaseTokenToLaravel(accessToken) {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                try {
                    const res = await fetch('/api/auth/supabase', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrf
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ access_token: accessToken })
                    });

                    if (res.ok) {
                        const data = await res.json();
                        this.currentUser = {
                            ...this.currentUser,
                            ...data.user,
                            avatar: data.user?.avatar || this.currentUser?.avatar || null
                        };
                        await this.loadSavedProjects();
                        await this.flushPendingSaveIfNeeded();
                    } else if (res.status === 401 || res.status === 403) {
                        this.currentUser = null;
                    }
                } catch {
                    // Keep optimistic Supabase user state if network is temporarily slow
                }
            },

            async selectProvider(provider) {
                this.authProvider = provider;

                if (!supabase) {
                    window.showAlert('Configure VITE_SUPABASE_URL & VITE_SUPABASE_ANON_KEY in .env first', 'error');
                    return;
                }

                const providerMap = {
                    Google: 'google',
                    GitHub: 'github',
                    Microsoft: 'azure'
                };
                const oauthProvider = providerMap[provider] || provider.toLowerCase();

                this.persistGuestDraft();
                this.authLoading = true;

                try {
                    const { error } = await supabase.auth.signInWithOAuth({
                        provider: oauthProvider,
                        options: {
                            redirectTo: window.location.origin
                        }
                    });
                    if (error) throw error;
                } catch (err) {
                    this.authLoading = false;
                    window.showAlert(err.message || `Failed to start ${provider} sign-in`, 'error');
                }
            },

            async logoutUser() {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                try {
                    if (supabase) {
                        await supabase.auth.signOut();
                    }
                    await fetch('/api/auth/logout', {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrf
                        },
                        credentials: 'same-origin'
                    });
                } finally {
                    this.currentUser = null;
                    this.savedProjects = [];
                    this.activeProjectId = null;
                    window.showAlert('Signed out of cloud workspace', 'info');
                }
            },

            // Guest Draft Persistence (Protects unauthenticated work across refreshes & OAuth redirects)
            persistGuestDraft() {
                if (this.isAuthenticated) return;
                if (!this.hasRoof) {
                    this.clearGuestDraft();
                    return;
                }
                try {
                    localStorage.setItem(GUEST_DRAFT_KEY, JSON.stringify(this.getProjectPayload()));
                } catch {
                    // Ignore storage quota errors
                }
            },

            restoreGuestDraft() {
                try {
                    const raw = localStorage.getItem(GUEST_DRAFT_KEY);
                    if (!raw) return;
                    const draft = JSON.parse(raw);
                    if (draft && Array.isArray(draft.roof_polygon) && draft.roof_polygon.length >= 3) {
                        this.loadProjectPayload(draft, { skipDraftSave: true });
                    }
                } catch {
                    // Ignore malformed draft
                }
            },

            clearGuestDraft() {
                try {
                    localStorage.removeItem(GUEST_DRAFT_KEY);
                    localStorage.removeItem(PENDING_SAVE_KEY);
                } catch {
                    // Ignore storage errors
                }
            },

            async flushPendingSaveIfNeeded() {
                const shouldAutoSave = localStorage.getItem(PENDING_SAVE_KEY) === '1';
                localStorage.removeItem(PENDING_SAVE_KEY);

                if (shouldAutoSave && this.isAuthenticated) {
                    if (!this.hasRoof) {
                        this.restoreGuestDraft();
                        this.rebuildLayout();
                    }
                    if (this.hasRoof) {
                        await this.saveCurrentProject();
                        this.clearGuestDraft();
                    }
                }
            },

            formatPKR(amount) {
                return formatCurrency(amount);
            },

            // Reactive Engineering & Financial Computed Properties
            get hasRoof() {
                return this.roofVertices.length >= 3;
            },

            get activeAnchorCoords() {
                if (this.hasRoof && typeof turf !== 'undefined') {
                    try {
                        const [lng, lat] = turf.centerOfMass(turf.polygon([toTurfRing(this.roofVertices)])).geometry.coordinates;
                        return { lat, lng };
                    } catch {
                        // Fallback to first vertex
                    }
                }
                if (this.hasRoof) {
                    return { lat: this.roofVertices[0].lat, lng: this.roofVertices[0].lng };
                }
                if (map) {
                    const c = map.getCenter();
                    return { lat: c.lat, lng: c.lng };
                }
                return { lat: 33.9982, lng: 71.4799 };
            },

            get estimatedGhi() {
                if (typeof this.liveGhi === 'number' && this.liveGhi > 0) {
                    return Number(this.liveGhi.toFixed(2));
                }
                const { lat } = this.activeAnchorCoords;
                const latShift = Math.max(-1.6, Math.min(0.6, (34.0 - Math.abs(lat)) * 0.045));
                return Number((5.28 + latShift).toFixed(2));
            },

            get grossRoofArea() {
                return this.hasRoof ? computePolygonArea(this.roofVertices) : 0;
            },

            get obstacleArea() {
                return this.obstacles.reduce((sum, obs) => sum + (obs.area || 0), 0);
            },

            get usableRoofArea() {
                const net = Math.max(0, this.grossRoofArea - this.obstacleArea);
                return net * (1 - Number(this.setbackPct) / 100);
            },

            get roofAzimuth() {
                return this.hasRoof ? computePrimaryAzimuth(this.roofVertices) : 180;
            },

            get roofCardinal() {
                return bearingToCardinal(this.roofAzimuth);
            },

            get activePanelCount() {
                if (!this.hasRoof) return 0;
                const disabledSet = new Set(this.disabledPanels);
                return this.generatedPanels.filter((p) => !disabledSet.has(p.id)).length;
            },

            get tiltEfficiency() {
                const delta = Math.abs(Number(this.tiltAngle) - 22);
                const eff = 0.962 - delta * 0.0028;
                return Math.max(0.82, Math.min(0.965, eff));
            },

            get systemKw() {
                return (this.activePanelCount * Number(this.selectedWattage)) / 1000;
            },

            get monthlyKwh() {
                const tiltScale = this.tiltEfficiency / 0.948;
                const ghiScale = this.estimatedGhi / 5.28;
                return Math.round(this.systemKw * BASE_MONTHLY_YIELD_PER_KW * tiltScale * ghiScale);
            },

            get annualYieldMwh() {
                return (this.monthlyKwh * 12) / 1000;
            },

            get co2OffsetTons() {
                return this.monthlyKwh * 12 * CO2_TONS_PER_KWH;
            },

            get selfConsumedKwh() {
                const ratio = Math.min(100, Math.max(0, Number(this.selfConsumptionPct) || 0)) / 100;
                return Math.round(this.monthlyKwh * ratio);
            },

            get exportedKwh() {
                return Math.max(0, this.monthlyKwh - this.selfConsumedKwh);
            },

            get monthlySavingsPkr() {
                const importRate = Math.max(1, Number(this.tariffPkrPerKwh) || 60);
                const exportRate = Math.max(0, Number(this.exportTariffPkrPerKwh) || 0);
                return Math.round(this.selfConsumedKwh * importRate + this.exportedKwh * exportRate);
            },

            get financial25Year() {
                const capex = this.totalCostPkr;
                const year1Savings = this.monthlySavingsPkr * 12;
                const year1Kwh = this.monthlyKwh * 12;

                if (capex <= 0 || year1Savings <= 0 || year1Kwh <= 0) {
                    return { netSavingsPkr: 0, totalKwh: 0, lcoePkr: 0 };
                }

                const annualDegradation = 0.0055; // 0.55%/yr N-Type linear degradation
                const annualOmCost = capex * 0.01; // 1% annual cleaning & preventive O&M
                const inverterReplacement = capex * 0.22; // Year-13 inverter replacement reserve

                let grossSavings = 0;
                let totalKwh = 0;

                for (let yr = 0; yr < 25; yr++) {
                    const factor = Math.pow(1 - annualDegradation, yr);
                    grossSavings += year1Savings * factor;
                    totalKwh += year1Kwh * factor;
                }

                const totalLifecycleCost = capex + annualOmCost * 25 + inverterReplacement;
                const netSavingsPkr = Math.round(grossSavings - totalLifecycleCost);
                const lcoePkr = Number((totalLifecycleCost / totalKwh).toFixed(2));

                return { netSavingsPkr, totalKwh: Math.round(totalKwh), lcoePkr };
            },

            get totalCostPkr() {
                return Math.round(this.systemKw * CAPEX_PKR_PER_KW);
            },

            get paybackYears() {
                if (this.monthlySavingsPkr <= 0 || this.totalCostPkr <= 0) return 0;
                return this.totalCostPkr / (this.monthlySavingsPkr * 12);
            },

            get monthlyYieldBars() {
                const months = Array.isArray(this.liveSeasonalMonths) && this.liveSeasonalMonths.length === 12
                    ? this.liveSeasonalMonths
                    : SEASONAL_MONTHS;

                const avgWeight = months.reduce((s, m) => s + m.weight, 0) / 12;
                const maxWeight = Math.max(...months.map((m) => m.weight));

                return months.map((m) => {
                    const kwh = Math.round(this.monthlyKwh * (m.weight / avgWeight));
                    const heightPct = Math.round((m.weight / maxWeight) * 100);
                    return {
                        label: m.label,
                        fullMonth: m.full,
                        kwh,
                        heightPct,
                        peak: m.weight === maxWeight
                    };
                });
            },

            get nearbySummary() {
                const neighborKw = this.nearbyNeighbors.reduce((sum, n) => sum + (Number(n.system_kw) || 0), 0);
                const neighborMwh = this.nearbyNeighbors.reduce((sum, n) => sum + (Number(n.annual_mwh) || 0), 0);
                return {
                    count: this.nearbyNeighbors.length,
                    communityKw: this.systemKw + neighborKw,
                    communityAnnualMwh: this.annualYieldMwh + neighborMwh
                };
            },

            get electricalDesign() {
                const count = this.activePanelCount;
                if (!this.hasRoof || count <= 0) {
                    return {
                        strings: 0,
                        summary: '—',
                        vocColdV: 0,
                        dcAcRatio: '—'
                    };
                }

                // N-Type Mono electrical profile (585W ~ 51.8V Voc, 550W ~ 50.2V, 450W ~ 49.4V)
                const vocStc = this.selectedWattage >= 585 ? 51.8 : (this.selectedWattage >= 550 ? 50.2 : 49.4);
                const vocColdPerModule = vocStc * 1.068; // 0°C cold-morning safety margin (-0.25%/°C)
                const maxSystemDcV = this.systemKw <= 10 ? 800 : 1000;
                const maxPerString = Math.max(4, Math.floor(maxSystemDcV / vocColdPerModule));

                const strings = Math.max(1, Math.ceil(count / maxPerString));
                const baseLen = Math.floor(count / strings);
                const remainder = count % strings;

                const summary = remainder === 0
                    ? `${strings}×${baseLen} panels`
                    : `${remainder}×${baseLen + 1} + ${strings - remainder}×${baseLen}`;

                const longestString = remainder > 0 ? baseLen + 1 : baseLen;
                const vocColdV = Math.round(longestString * vocColdPerModule);

                const targetAcKw = this.systemKw / 1.15;
                const acKw = targetAcKw <= 35
                    ? Math.max(5, Math.ceil(targetAcKw / 5) * 5)
                    : Math.max(1, Math.ceil(targetAcKw / 50)) * 50;

                return {
                    strings,
                    summary,
                    vocColdV,
                    dcAcRatio: (this.systemKw / acKw).toFixed(2)
                };
            },

            get auditRecommendation() {
                if (!this.hasRoof || this.systemKw <= 0) {
                    return 'Select the Draw Roof tool (or press D) and click roof corners on the satellite map to begin.';
                }
                const targetAcKw = this.systemKw / 1.15;
                let inverterText = '';
                if (targetAcKw <= 15) {
                    inverterText = `1× ${Math.max(5, Math.ceil(targetAcKw / 5) * 5)}kW Hybrid/On-Grid Inverter`;
                } else if (targetAcKw <= 35) {
                    inverterText = `1× ${Math.ceil(targetAcKw / 5) * 5}kW 3-Phase String Inverter`;
                } else {
                    const count = Math.max(1, Math.ceil(targetAcKw / 50));
                    inverterText = `${count}× 50kW On-Grid String Inverter${count > 1 ? 's' : ''}`;
                }
                return `Recommended ${inverterText} (${this.electricalDesign.dcAcRatio} DC/AC ratio) with ${this.tiltAngle}° ${this.roofCardinal} tilt.`;
            },

            get canUndo() {
                return (
                    this.draftVertices.length > 0 ||
                    this.measurePoints.length > 0 ||
                    this.undoStack.length > 0
                );
            },

            get toolBanner() {
                if (this.activeTool === 'draw') {
                    const count = this.draftVertices.length;
                    const previewPts = this.hoverLatLng && count >= 2
                        ? [...this.draftVertices, this.hoverLatLng]
                        : this.draftVertices;
                    const liveArea = previewPts.length >= 3 ? `${Math.round(computePolygonArea(previewPts))} m²` : null;
                    return {
                        label: count === 0
                            ? 'Click roof corners on the map'
                            : `${count} corner${count === 1 ? '' : 's'} • Double-click or click 1st point to close`,
                        metric: liveArea,
                        canFinish: count >= 3
                    };
                }

                if (this.activeTool === 'edit') {
                    return {
                        label: 'Drag white handles to move corners • Click + to split edges • Right-click to delete',
                        metric: `${Math.round(this.grossRoofArea)} m²`,
                        canFinish: false
                    };
                }

                if (this.activeTool === 'erase') {
                    const count = this.draftVertices.length;
                    return {
                        label: count === 0
                            ? 'Click panels to toggle or draw an obstacle zone on roof'
                            : `Obstacle: ${count} corner${count === 1 ? '' : 's'} • Double-click to cut out`,
                        metric: `${this.activePanelCount} panels`,
                        canFinish: count >= 3
                    };
                }

                if (this.activeTool === 'measure') {
                    return {
                        label: this.measurePoints.length === 0
                            ? 'Click two or more roof points to measure span'
                            : `${this.measurePoints.length} point${this.measurePoints.length === 1 ? '' : 's'} • Double-click to pin`,
                        metric: this.measureTotalMeters > 0 ? `${this.measureTotalMeters.toFixed(2)} m` : null,
                        canFinish: false
                    };
                }

                return null;
            },

            toolBtnClass(tool) {
                return this.activeTool === tool
                    ? 'text-(--accent) bg-(--accent-bg) border-(--accent)'
                    : 'text-(--text-secondary) border-transparent hover:bg-(--accent-bg) hover:border-(--accent) hover:text-(--text-primary)';
            },

            findPanelAtLatLng(lat, lng) {
                if (!this.hasRoof || this.generatedPanels.length === 0) return null;
                for (let i = 0; i < this.generatedPanels.length; i++) {
                    const panel = this.generatedPanels[i];
                    const b = panel.bbox;
                    if (b && (lat < b.minLat || lat > b.maxLat || lng < b.minLng || lng > b.maxLng)) {
                        continue;
                    }
                    if (isPointInQuad(lat, lng, panel.corners)) {
                        return panel;
                    }
                }
                return null;
            },

            initMap() {
                const container = document.getElementById('map');
                if (!container || typeof L === 'undefined') return;

                map = L.map(container, {
                    center: [33.9982, 71.4799],
                    zoom: 18,
                    zoomControl: false,
                    maxZoom: 22
                });

                const googleHybrid = L.tileLayer(
                    'https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}',
                    {
                        subdomains: ['0', '1', '2', '3'],
                        maxNativeZoom: 20,
                        maxZoom: 22,
                        className: 'satellite-tiles',
                        attribution: 'Imagery © Google'
                    }
                );

                const googleIrradiance = L.tileLayer(
                    'https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}',
                    {
                        subdomains: ['0', '1', '2', '3'],
                        maxNativeZoom: 20,
                        maxZoom: 22,
                        opacity: 0.65,
                        className: 'satellite-tiles',
                        attribution: 'Imagery © Google'
                    }
                );

                const esriLabels = L.tileLayer(
                    `${ESRI_BASE}/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}`,
                    {
                        maxNativeZoom: 17,
                        maxZoom: 22,
                        zIndex: 450,
                        attribution: '© Esri, HERE, Garmin'
                    }
                );

                const esriImagery = L.tileLayer(
                    `${ESRI_BASE}/World_Imagery/MapServer/tile/{z}/{y}/{x}`,
                    {
                        maxNativeZoom: 17,
                        maxZoom: 22,
                        className: 'satellite-tiles',
                        attribution: 'Tiles © Esri'
                    }
                );

                tileLayers = {
                    satellite: googleHybrid,
                    esri: L.layerGroup([esriImagery, esriLabels]),
                    dark: L.tileLayer(
                        `https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png?key=${CARTO_KEY}`,
                        {
                            maxNativeZoom: 19,
                            maxZoom: 22,
                            attribution: '© OpenStreetMap © CARTO'
                        }
                    ),
                    irradiance: googleIrradiance
                };

                currentTileLayer = tileLayers[this.activeLayer].addTo(map);

                nearbyLayerGroup = L.layerGroup().addTo(map);
                remoteCursorLayer = L.layerGroup().addTo(map);
                solarCanvasLayer = createSolarCanvasLayer();
                solarCanvasLayer?.addTo(map);
                obstacleLayerGroup = L.layerGroup().addTo(map);
                draftLayerGroup = L.layerGroup().addTo(map);
                editHandlesGroup = L.layerGroup().addTo(map);
                measureLayerGroup = L.layerGroup().addTo(map);

                map.on('mousemove', (e) => {
                    const { lat, lng } = e.latlng;
                    if (!coordFramePending) {
                        coordFramePending = true;
                        requestAnimationFrame(() => {
                            this.activeCoords = formatCoords(lat, lng);
                            coordFramePending = false;
                        });
                    }

                    if (this.liveRoomCode) {
                        const now = performance.now();
                        if (now - cursorBroadcastAt > 90) {
                            cursorBroadcastAt = now;
                            liveRoom?.broadcastCursor({ lat, lng });
                        }
                    }

                    if (
                        (this.activeTool === 'draw' || this.activeTool === 'erase') &&
                        this.draftVertices.length > 0
                    ) {
                        this.hoverLatLng = { lat, lng };
                        this.renderDraftLayer();
                        return;
                    }

                    if (this.activeTool === 'measure' && this.measurePoints.length > 0) {
                        this.hoverLatLng = { lat, lng };
                        this.renderMeasureLayer(true);
                        return;
                    }

                    if (this.activeTool === 'select' || (this.activeTool === 'erase' && this.draftVertices.length === 0)) {
                        const hit = this.findPanelAtLatLng(lat, lng);
                        const nextId = hit ? hit.id : null;
                        if (nextId !== this.hoveredPanelId) {
                            this.hoveredPanelId = nextId;
                            map.getContainer().style.cursor = nextId ? 'pointer' : '';
                            this.renderPanels();
                        }
                    } else if (this.hoveredPanelId) {
                        this.hoveredPanelId = null;
                        this.renderPanels();
                    }
                });

                map.on('moveend', () => {
                    if (isFlyingToNeighbor) {
                        isFlyingToNeighbor = false;
                        return;
                    }
                    if (!this.hasRoof) {
                        this.refreshNearbyMicrogrid();
                    }
                    this.refreshIrradiance();
                });

                map.on('click', (e) => this.handleMapClick(e));
                map.on('dblclick', (e) => this.handleMapDoubleClick(e));
            },

            // Tool Switching & CAD Interaction Handlers
            setTool(tool) {
                if ((tool === 'edit' || tool === 'erase') && !this.hasRoof) {
                    window.showAlert('Draw a roof boundary first', 'info');
                    tool = 'draw';
                }

                this.draftVertices = [];
                this.hoverLatLng = null;
                this.hoveredPanelId = null;
                draftLayerGroup?.clearLayers();

                if (tool !== 'measure') {
                    this.measurePoints = [];
                    this.measureTotalMeters = 0;
                    measureLayerGroup?.clearLayers();
                }

                this.activeTool = tool;
                this.syncMapInteractionState();
                this.renderPanels();

                if (tool === 'edit') {
                    this.renderEditHandles();
                } else {
                    editHandlesGroup?.clearLayers();
                }
            },

            syncMapInteractionState() {
                if (!map) return;
                const container = map.getContainer();
                const isCadCursor = ['draw', 'erase', 'measure'].includes(this.activeTool);
                container.style.cursor = isCadCursor ? 'crosshair' : '';

                if (isCadCursor) {
                    map.doubleClickZoom.disable();
                } else {
                    map.doubleClickZoom.enable();
                }
            },

            handleMapClick(e) {
                if (!map) return;
                const point = { lat: e.latlng.lat, lng: e.latlng.lng };

                if (this.activeTool === 'select' || (this.activeTool === 'erase' && this.draftVertices.length === 0)) {
                    const hit = this.findPanelAtLatLng(point.lat, point.lng);
                    if (hit) {
                        this.togglePanel(hit.id);
                        return;
                    }
                }

                if (this.activeTool === 'draw' || this.activeTool === 'erase') {
                    if (this.draftVertices.length >= 3) {
                        const firstPx = map.latLngToContainerPoint(this.draftVertices[0]);
                        const clickPx = map.latLngToContainerPoint(point);
                        if (firstPx.distanceTo(clickPx) <= 14) {
                            this.finishActiveTool();
                            return;
                        }
                    }

                    this.draftVertices.push(point);
                    this.renderDraftLayer();
                    return;
                }

                if (this.activeTool === 'measure') {
                    this.measurePoints.push(point);
                    this.renderMeasureLayer(true);
                }
            },

            handleMapDoubleClick(e) {
                if (this.activeTool === 'draw' || this.activeTool === 'erase') {
                    L.DomEvent.stop(e);
                    if (map && this.draftVertices.length > 3) {
                        const last = this.draftVertices[this.draftVertices.length - 1];
                        const prev = this.draftVertices[this.draftVertices.length - 2];
                        const d = map.latLngToContainerPoint(last).distanceTo(map.latLngToContainerPoint(prev));
                        if (d < 8) this.draftVertices.pop();
                    }
                    if (this.draftVertices.length >= 3) {
                        this.finishActiveTool();
                    }
                    return;
                }

                if (this.activeTool === 'measure' && this.measurePoints.length >= 2) {
                    L.DomEvent.stop(e);
                    this.hoverLatLng = null;
                    this.renderMeasureLayer(false);
                    this.measurePoints = [];
                }
            },

            finishActiveTool() {
                if (this.activeTool === 'draw' && this.draftVertices.length >= 3) {
                    this.pushUndoSnapshot();
                    this.activeProjectId = null;
                    this.roofVertices = this.draftVertices.map((p) => ({ ...p }));
                    this.obstacles = [];
                    this.disabledPanels = [];
                    this.roofName = `Survey Roof (${formatCoords(this.roofVertices[0].lat, this.roofVertices[0].lng)})`;
                    this.draftVertices = [];
                    this.hoverLatLng = null;
                    draftLayerGroup?.clearLayers();
                    this.rebuildLayout();
                    this.broadcastRoofState();
                    this.setTool('select');
                    window.showAlert(`Packed ${this.activePanelCount} panels (${this.systemKw.toFixed(1)} kWp)`, 'success');
                    return;
                }

                if (this.activeTool === 'erase' && this.draftVertices.length >= 3) {
                    const area = computePolygonArea(this.draftVertices);
                    if (area > 0.5) {
                        this.pushUndoSnapshot();
                        this.obstacles.push({
                            id: Date.now() + Math.random(),
                            vertices: this.draftVertices.map((p) => ({ ...p })),
                            area
                        });
                        this.rebuildLayout();
                        this.broadcastRoofState();
                        window.showAlert(`Obstacle cutout added (-${Math.round(area)} m²)`, 'info');
                    }
                    this.draftVertices = [];
                    this.hoverLatLng = null;
                    draftLayerGroup?.clearLayers();
                }
            },

            cancelActiveTool() {
                this.draftVertices = [];
                this.hoverLatLng = null;
                draftLayerGroup?.clearLayers();
                this.measurePoints = [];
                this.measureTotalMeters = 0;
                measureLayerGroup?.clearLayers();
                this.setTool('select');
            },

            handleEnterKey(e) {
                if (document.activeElement?.tagName === 'INPUT') return;
                if ((this.activeTool === 'draw' || this.activeTool === 'erase') && this.draftVertices.length >= 3) {
                    e.preventDefault();
                    this.finishActiveTool();
                }
            },

            handleEscapeKey() {
                if (this.shareOpen) {
                    this.closeShareModal();
                    return;
                }
                if (this.projectsOpen) {
                    this.closeProjectsModal();
                    return;
                }
                if (this.modalOpen) {
                    this.closeModal();
                    return;
                }
                if (this.searchOpen) {
                    this.searchOpen = false;
                    return;
                }
                if (this.menuOpen) {
                    this.menuOpen = false;
                    return;
                }
                if (this.activeTool !== 'select') {
                    this.cancelActiveTool();
                }
            },

            togglePanel(panelId) {
                this.pushUndoSnapshot();
                if (this.disabledPanels.includes(panelId)) {
                    this.disabledPanels = this.disabledPanels.filter((id) => id !== panelId);
                } else {
                    this.disabledPanels = [...this.disabledPanels, panelId];
                }
                this.renderPanels();
                this.persistGuestDraft();

                if (this.liveRoomCode && !this.applyingRemoteState) {
                    liveRoom?.broadcastPanel(panelId, [...this.disabledPanels], Number(this.systemKw.toFixed(2)));
                }
            },

            pushUndoSnapshot() {
                this.undoStack.push({
                    activeProjectId: this.activeProjectId,
                    roofName: this.roofName,
                    roofVertices: this.roofVertices.map((p) => ({ ...p })),
                    disabledPanels: [...this.disabledPanels],
                    obstacles: this.obstacles.map((o) => ({
                        id: o.id,
                        area: o.area,
                        vertices: o.vertices.map((p) => ({ ...p }))
                    }))
                });
                if (this.undoStack.length > MAX_UNDO_STEPS) {
                    this.undoStack.shift();
                }
            },

            undoLastAction() {
                if (this.draftVertices.length > 0) {
                    this.draftVertices.pop();
                    this.renderDraftLayer();
                    return;
                }

                if (this.measurePoints.length > 0) {
                    this.measurePoints.pop();
                    this.renderMeasureLayer(true);
                    return;
                }

                const prev = this.undoStack.pop();
                if (!prev) return;

                this.activeProjectId = prev.activeProjectId ?? null;
                this.roofName = prev.roofName;
                this.roofVertices = prev.roofVertices;
                this.disabledPanels = prev.disabledPanels || [];
                this.obstacles = prev.obstacles;
                this.rebuildLayout();
                this.broadcastRoofState();

                if (this.activeTool === 'edit') {
                    if (this.hasRoof) {
                        this.renderEditHandles();
                    } else {
                        this.setTool('select');
                    }
                }
                window.showAlert('Reverted last roof change', 'info');
            },

            async confirmClearLayout() {
                if (!this.hasRoof && this.draftVertices.length === 0 && this.measurePoints.length === 0) {
                    window.showAlert('No active roof geometry to clear', 'info');
                    return;
                }

                if (await window.showConfirm('Clear active roof boundary and panels?')) {
                    if (this.hasRoof) {
                        this.pushUndoSnapshot();
                    }
                    this.activeProjectId = null;
                    this.roofVertices = [];
                    this.obstacles = [];
                    this.disabledPanels = [];
                    this.generatedPanels = [];
                    this.hoveredPanelId = null;
                    this.setbackRing = [];
                    this.rowPitchM = 0;
                    this.clearGapM = 0;
                    this.roofName = 'Untitled Roof Survey';
                    this.clearGuestDraft();
                    this.cancelActiveTool();
                    this.rebuildLayout();
                    this.broadcastRoofState();
                    window.showAlert('Roof layout cleared', 'success');
                }
            },

            rebuildLayout() {
                if (this.hasRoof) {
                    const { panels, setbackRing, rowPitchM, clearGapM } = generatePanelLayout(
                        this.roofVertices,
                        this.obstacles,
                        this.setbackPct,
                        this.orientation,
                        this.roofAzimuth,
                        this.tiltAngle
                    );
                    this.generatedPanels = panels;
                    this.setbackRing = setbackRing;
                    this.rowPitchM = rowPitchM;
                    this.clearGapM = clearGapM;
                } else {
                    this.generatedPanels = [];
                    this.setbackRing = [];
                    this.rowPitchM = 0;
                    this.clearGapM = 0;
                }

                this.renderRoofAndObstacles();
                this.renderPanels();
                this.refreshNearbyMicrogrid();
                this.refreshIrradiance();
                this.persistGuestDraft();
            },

            renderPanels() {
                if (!solarCanvasLayer) return;
                solarCanvasLayer.setData({
                    panels: this.hasRoof ? this.generatedPanels : [],
                    disabledPanels: this.disabledPanels,
                    hoveredId: this.hoveredPanelId,
                    tiltAngle: this.tiltAngle,
                    orientation: this.orientation
                });
            },

            renderDraftLayer() {
                if (!draftLayerGroup) return;
                draftLayerGroup.clearLayers();

                const pts = this.draftVertices;
                if (pts.length === 0) return;

                const isObstacle = this.activeTool === 'erase';
                const color = isObstacle ? getThemeHex('--error', '#ef4444') : getThemeHex('--accent-text', '#6aa6e0');
                const preview = this.hoverLatLng ? [...pts, this.hoverLatLng] : pts;

                if (preview.length >= 3) {
                    L.polygon(preview, {
                        color,
                        weight: 1.5,
                        dashArray: '5, 5',
                        fillColor: color,
                        fillOpacity: 0.14,
                        interactive: false
                    }).addTo(draftLayerGroup);
                } else if (preview.length === 2) {
                    L.polyline(preview, {
                        color,
                        weight: 2,
                        dashArray: '5, 5',
                        interactive: false
                    }).addTo(draftLayerGroup);
                }

                pts.forEach((p, idx) => {
                    const isFirst = idx === 0 && pts.length >= 3;
                    L.circleMarker(p, {
                        radius: isFirst ? 6 : 4,
                        color: '#ffffff',
                        weight: 2,
                        fillColor: isFirst ? getThemeHex('--success', '#6aa6e0') : color,
                        fillOpacity: 1,
                        interactive: false
                    }).addTo(draftLayerGroup);
                });
            },

            renderRoofAndObstacles() {
                if (!map) return;
                map.stop();

                if (roofPolygonLayer) {
                    map.removeLayer(roofPolygonLayer);
                    roofPolygonLayer = null;
                }
                if (setbackPolygonLayer) {
                    map.removeLayer(setbackPolygonLayer);
                    setbackPolygonLayer = null;
                }
                obstacleLayerGroup?.clearLayers();

                if (!this.hasRoof) return;

                const accent = getThemeHex('--accent-text', '#6aa6e0');
                const errorColor = getThemeHex('--error', '#ef4444');

                roofPolygonLayer = L.polygon(this.roofVertices, {
                    color: accent,
                    weight: 2,
                    fillColor: accent,
                    fillOpacity: 0.02
                }).addTo(map);

                if (this.setbackRing.length >= 3) {
                    setbackPolygonLayer = L.polygon(this.setbackRing, {
                        color: '#ffffff',
                        opacity: 0.42,
                        weight: 1,
                        dashArray: '4, 4',
                        fill: false,
                        interactive: false
                    }).addTo(map);
                }

                this.obstacles.forEach((obs) => {
                    const poly = L.polygon(obs.vertices, {
                        color: errorColor,
                        weight: 1.8,
                        dashArray: '4, 4',
                        fillColor: errorColor,
                        fillOpacity: 0.34
                    }).addTo(obstacleLayerGroup);

                    poly.bindTooltip(`Obstacle (-${Math.round(obs.area)} m²)`, {
                        direction: 'center',
                        className: 'text-[10px] font-medium'
                    });

                    poly.on('click', (e) => {
                        if (this.activeTool === 'erase' && this.draftVertices.length === 0) {
                            L.DomEvent.stopPropagation(e);
                            this.pushUndoSnapshot();
                            this.obstacles = this.obstacles.filter((item) => item.id !== obs.id);
                            this.rebuildLayout();
                            window.showAlert('Removed roof obstacle', 'info');
                        }
                    });
                });
            },

            renderEditHandles() {
                if (!editHandlesGroup || !map) return;
                editHandlesGroup.clearLayers();
                if (!this.hasRoof || this.activeTool !== 'edit') return;

                const cornerIcon = L.divIcon({
                    className: '',
                    iconSize: [14, 14],
                    iconAnchor: [7, 7],
                    html: `<div class="w-3.5 h-3.5 rounded-full bg-white border-2 border-(--accent) shadow cursor-move hover:scale-125 transition-transform"></div>`
                });

                const midIcon = L.divIcon({
                    className: '',
                    iconSize: [12, 12],
                    iconAnchor: [6, 6],
                    html: `<div class="w-3 h-3 rounded-full bg-(--surface-canvas)/90 border border-(--accent) text-(--accent) flex items-center justify-center text-[9px] font-bold leading-none cursor-pointer hover:scale-125 transition-transform">+</div>`
                });

                const len = this.roofVertices.length;
                for (let i = 0; i < len; i++) {
                    const curr = this.roofVertices[i];
                    const next = this.roofVertices[(i + 1) % len];

                    const marker = L.marker(curr, { icon: cornerIcon, draggable: true }).addTo(editHandlesGroup);
                    marker.on('dragstart', () => {
                        this.pushUndoSnapshot();
                    });
                    marker.on('drag', (ev) => {
                        const pos = ev.target.getLatLng();
                        this.roofVertices[i] = { lat: pos.lat, lng: pos.lng };
                        roofPolygonLayer?.setLatLngs(this.roofVertices);
                    });
                    marker.on('dragend', () => {
                        this.rebuildLayout();
                        this.renderEditHandles();
                        this.broadcastRoofState();
                    });
                    marker.on('contextmenu', (ev) => {
                        L.DomEvent.stop(ev);
                        if (this.roofVertices.length <= 3) {
                            window.showAlert('A roof boundary requires at least 3 corners', 'info');
                            return;
                        }
                        this.pushUndoSnapshot();
                        this.roofVertices.splice(i, 1);
                        this.rebuildLayout();
                        this.renderEditHandles();
                        this.broadcastRoofState();
                        window.showAlert('Removed roof corner', 'info');
                    });

                    const midLat = (curr.lat + next.lat) / 2;
                    const midLng = (curr.lng + next.lng) / 2;
                    const midMarker = L.marker([midLat, midLng], { icon: midIcon }).addTo(editHandlesGroup);
                    midMarker.on('click', (ev) => {
                        L.DomEvent.stopPropagation(ev);
                        this.pushUndoSnapshot();
                        this.roofVertices.splice(i + 1, 0, { lat: midLat, lng: midLng });
                        this.rebuildLayout();
                        this.renderEditHandles();
                        this.broadcastRoofState();
                    });
                }
            },

            renderMeasureLayer(includeHover = false) {
                if (!measureLayerGroup || typeof turf === 'undefined') return;
                measureLayerGroup.clearLayers();

                const pts = includeHover && this.hoverLatLng && this.measurePoints.length > 0
                    ? [...this.measurePoints, this.hoverLatLng]
                    : [...this.measurePoints];

                if (pts.length === 0) {
                    this.measureTotalMeters = 0;
                    return;
                }

                const accent = getThemeHex('--accent-text', '#6aa6e0');

                pts.forEach((p) => {
                    L.circleMarker(p, {
                        radius: 4,
                        color: '#ffffff',
                        weight: 2,
                        fillColor: accent,
                        fillOpacity: 1,
                        interactive: false
                    }).addTo(measureLayerGroup);
                });

                if (pts.length < 2) {
                    this.measureTotalMeters = 0;
                    return;
                }

                L.polyline(pts, {
                    color: '#ffffff',
                    weight: 2.2,
                    dashArray: '6, 4',
                    interactive: false
                }).addTo(measureLayerGroup);

                let total = 0;
                for (let i = 0; i < pts.length - 1; i++) {
                    const a = pts[i];
                    const b = pts[i + 1];
                    const segMeters = turf.distance(
                        turf.point([a.lng, a.lat]),
                        turf.point([b.lng, b.lat]),
                        { units: 'meters' }
                    );
                    total += segMeters;

                    const mid = [(a.lat + b.lat) / 2, (a.lng + b.lng) / 2];
                    L.tooltip({
                        permanent: true,
                        direction: 'center',
                        className: 'text-[10px] font-semibold px-1.5 py-0.5'
                    })
                        .setLatLng(mid)
                        .setContent(`${segMeters.toFixed(1)} m`)
                        .addTo(measureLayerGroup);
                }

                this.measureTotalMeters = total;
            },

            // Live NASA POWER Climatology Irradiance (/api/irradiance)
            async refreshIrradiance() {
                const { lat, lng } = this.activeAnchorCoords;
                const gridKey = `${lat.toFixed(2)},${lng.toFixed(2)}`;

                if (irradianceCache[gridKey]) {
                    const cached = irradianceCache[gridKey];
                    this.liveGhi = cached.annual_ghi;
                    this.liveSeasonalMonths = cached.monthly;
                    this.irradianceSource = cached.source || 'NASA POWER';
                    irradianceKey = gridKey;
                    return;
                }

                if (irradianceKey === gridKey && this.irradianceLoading) return;
                irradianceKey = gridKey;
                this.irradianceLoading = true;

                irradianceAbort?.abort();
                const controller = new AbortController();
                irradianceAbort = controller;

                try {
                    const res = await fetch(`/api/irradiance?lat=${lat}&lng=${lng}`, {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal
                    });

                    if (res.ok) {
                        const data = await res.json();
                        if (typeof data.annual_ghi === 'number' && Array.isArray(data.monthly)) {
                            irradianceCache[gridKey] = data;
                            this.liveGhi = data.annual_ghi;
                            this.liveSeasonalMonths = data.monthly;
                            this.irradianceSource = data.source || 'NASA POWER';
                        }
                    }
                } catch (err) {
                    if (err.name === 'AbortError') return;
                } finally {
                    if (irradianceAbort === controller) {
                        this.irradianceLoading = false;
                    }
                }
            },

            // Real 500m PostGIS ST_DWithin Microgrid Query
            async refreshNearbyMicrogrid() {
                const anchor = this.activeAnchorCoords;
                const radiusM = Number(this.nearbyRadiusMeters) || 500;

                nearbyAbort?.abort();
                const controller = new AbortController();
                nearbyAbort = controller;

                try {
                    const excludeParam = this.activeProjectId ? `&exclude_id=${this.activeProjectId}` : '';
                    const url = `${this.nearbyApiEndpoint}?lat=${anchor.lat}&lng=${anchor.lng}&radius=${radiusM}${excludeParam}`;
                    const res = await fetch(url, {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal
                    });

                    if (res.ok) {
                        const data = await res.json();
                        const list = Array.isArray(data.neighbors) ? data.neighbors : [];
                        this.nearbyNeighbors = list
                            .map((item) => {
                                const lat = Number(item.lat);
                                const lng = Number(item.lng);
                                const distM = Number.isFinite(Number(item.distance_m))
                                    ? Math.round(Number(item.distance_m))
                                    : Math.round(haversineKm(anchor.lat, anchor.lng, lat, lng) * 1000);
                                return { ...item, lat, lng, distance_m: distM };
                            })
                            .filter((item) => (!this.hasRoof || item.distance_m > 5) && item.distance_m <= radiusM)
                            .sort((a, b) => a.distance_m - b.distance_m);

                        this.renderNearbyMicrogrid();
                    }
                } catch (err) {
                    if (err.name !== 'AbortError') {
                        this.nearbyNeighbors = [];
                        this.renderNearbyMicrogrid();
                    }
                }
            },

            renderNearbyMicrogrid() {
                if (!nearbyLayerGroup || !map) return;
                nearbyLayerGroup.clearLayers();

                if (!this.nearbyEnabled) return;

                const anchor = this.activeAnchorCoords;
                const radiusM = Number(this.nearbyRadiusMeters) || 500;
                const neighborColor = getThemeHex('--cyan', '#f06a72');
                const accentColor = getThemeHex('--accent-text', '#6aa6e0');

                L.circle([anchor.lat, anchor.lng], {
                    radius: radiusM,
                    color: neighborColor,
                    weight: 1.2,
                    opacity: 0.45,
                    dashArray: '6, 6',
                    fillColor: neighborColor,
                    fillOpacity: 0.03,
                    interactive: false
                }).addTo(nearbyLayerGroup);

                this.nearbyNeighbors.forEach((neighbor) => {
                    L.polyline(
                        [
                            [anchor.lat, anchor.lng],
                            [neighbor.lat, neighbor.lng]
                        ],
                        {
                            color: neighborColor,
                            weight: 1.2,
                            opacity: 0.4,
                            dashArray: '3, 5',
                            interactive: false
                        }
                    ).addTo(nearbyLayerGroup);

                    let polyLatLngs = [];
                    if (Array.isArray(neighbor.roof_polygon) && neighbor.roof_polygon.length >= 3) {
                        polyLatLngs = neighbor.roof_polygon.map((p) => [Number(p.lat), Number(p.lng)]);
                    } else if (Array.isArray(neighbor.geojson?.coordinates?.[0]) && neighbor.geojson.coordinates[0].length >= 4) {
                        polyLatLngs = neighbor.geojson.coordinates[0].slice(0, -1).map(([lng, lat]) => [lat, lng]);
                    }

                    if (polyLatLngs.length >= 3) {
                        L.polygon(polyLatLngs, {
                            color: neighborColor,
                            weight: 1.5,
                            fillColor: neighborColor,
                            fillOpacity: 0.22
                        })
                            .addTo(nearbyLayerGroup)
                            .bindTooltip(
                                `${neighbor.building_name} • ${Number(neighbor.system_kw).toFixed(1)} kWp`,
                                { direction: 'top', className: 'text-[10px] font-medium' }
                            )
                            .on('click', (e) => {
                                L.DomEvent.stopPropagation(e);
                                e.target.closeTooltip();
                                this.focusNeighborSite(neighbor);
                            });
                    }

                    const nodeIcon = L.divIcon({
                        className: '',
                        iconSize: [14, 14],
                        iconAnchor: [7, 7],
                        html: `<div class="w-3.5 h-3.5 rounded-full bg-(--cyan) ring-2 ring-(--surface-canvas) shadow cursor-pointer hover:scale-125 transition-transform"></div>`
                    });

                    L.marker([neighbor.lat, neighbor.lng], { icon: nodeIcon })
                        .addTo(nearbyLayerGroup)
                        .bindTooltip(
                            `${neighbor.building_name} (${Number(neighbor.system_kw).toFixed(1)} kWp • ${neighbor.distance_m}m)`,
                            { direction: 'top', offset: [0, -8], className: 'text-[10px] font-medium' }
                        )
                        .on('click', (e) => {
                            L.DomEvent.stopPropagation(e);
                            e.target.closeTooltip();
                            this.focusNeighborSite(neighbor);
                        });
                });

                if (this.nearbyNeighbors.length > 0 && this.hasRoof) {
                    L.circleMarker([anchor.lat, anchor.lng], {
                        radius: 4,
                        color: '#ffffff',
                        weight: 1.5,
                        fillColor: accentColor,
                        fillOpacity: 1,
                        interactive: false
                    }).addTo(nearbyLayerGroup);
                }
            },

            focusNeighborSite(neighbor) {
                if (!neighbor || !map) return;
                const lat = Number(neighbor.lat);
                const lng = Number(neighbor.lng);
                if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

                isFlyingToNeighbor = true;
                this.activeCoords = formatCoords(lat, lng);
                safeFlyTo(lat, lng, 19, { duration: 0.9 });
                window.showAlert(
                    `${neighbor.building_name} (${Number(neighbor.system_kw).toFixed(1)} kWp)`,
                    'info'
                );
            },

            // Authenticated Cloud Projects Modal & PostGIS Persistence
            async loadSavedProjects() {
                if (!this.isAuthenticated) {
                    this.savedProjects = [];
                    return;
                }

                try {
                    const res = await fetch('/api/projects', {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin'
                    });
                    if (res.ok) {
                        const data = await res.json();
                        this.savedProjects = Array.isArray(data.projects) ? data.projects : [];
                        this.refreshNearbyMicrogrid();
                    }
                } catch {
                    this.savedProjects = [];
                }
            },

            openProjectsModal() {
                if (!this.authReady) return;
                if (!this.isAuthenticated) {
                    this.openModal();
                    window.showAlert('Sign in to access your saved cloud roof surveys', 'info');
                    return;
                }

                if (!this.projectsOpen) {
                    this.projectsClosing = false;
                    this.projectsOpen = true;
                }
            },

            closeProjectsModal() {
                if (this.projectsOpen && !this.projectsClosing) {
                    this.projectsClosing = true;
                    setTimeout(() => {
                        this.projectsOpen = false;
                        this.projectsClosing = false;
                    }, 180);
                }
            },

            async saveCurrentProject() {
                if (!this.authReady || this.savingProject) return;
                if (!this.hasRoof) {
                    window.showAlert('Draw a roof boundary before saving project', 'error');
                    return;
                }

                if (!this.isAuthenticated) {
                    this.persistGuestDraft();
                    try {
                        localStorage.setItem(PENDING_SAVE_KEY, '1');
                    } catch {
                        // Ignore storage errors
                    }
                    this.closeProjectsModal();
                    this.openModal();
                    window.showAlert('Sign in to save this roof survey — your draft will be saved automatically', 'info');
                    return;
                }

                this.savingProject = true;
                const payload = this.getProjectPayload();
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                const isUpdate = Boolean(this.activeProjectId);
                const headers = {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf
                };

                try {
                    let res = await fetch(
                        isUpdate ? `/api/projects/${this.activeProjectId}` : '/api/projects',
                        {
                            method: isUpdate ? 'PUT' : 'POST',
                            headers,
                            credentials: 'same-origin',
                            body: JSON.stringify(payload)
                        }
                    );

                    // Fallback to POST if PUT endpoint is not registered on the backend
                    if (isUpdate && res.status === 405) {
                        res = await fetch('/api/projects', {
                            method: 'POST',
                            headers,
                            credentials: 'same-origin',
                            body: JSON.stringify(payload)
                        });
                    }

                    if (res.status === 401) {
                        this.currentUser = null;
                        this.persistGuestDraft();
                        try {
                            localStorage.setItem(PENDING_SAVE_KEY, '1');
                        } catch {
                            // Ignore storage errors
                        }
                        this.openModal();
                        window.showAlert('Session expired — please sign in again to save', 'info');
                        return;
                    }

                    const data = await res.json();
                    if (!res.ok) {
                        throw new Error(data.message || 'Validation failed while saving roof survey');
                    }

                    const saved = data.project;
                    this.activeProjectId = saved.id;
                    this.savedProjects = [saved, ...this.savedProjects.filter((p) => p.id !== saved.id)];
                    this.clearGuestDraft();
                    this.refreshNearbyMicrogrid();
                    window.dispatchEvent(new CustomEvent('elite-vision:save', { detail: saved }));
                    window.showAlert(
                        `${isUpdate ? 'Updated' : 'Saved'} "${saved.building_name}" (${saved.system_kw} kWp)`,
                        'success'
                    );
                } catch (err) {
                    window.showAlert(err.message || 'Could not save roof survey', 'error');
                } finally {
                    this.savingProject = false;
                }
            },

            openSavedProject(proj) {
                if (!proj) return;
                this.pushUndoSnapshot();
                this.loadProjectPayload(proj);
                this.closeProjectsModal();
                window.showAlert(`Loaded "${proj.building_name}"`, 'success');
            },

            async deleteSavedProject(id) {
                if (!this.isAuthenticated) return;
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

                try {
                    const res = await fetch(`/api/projects/${id}`, {
                        method: 'DELETE',
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrf
                        },
                        credentials: 'same-origin'
                    });
                    if (!res.ok) {
                        window.showAlert('Failed to delete project from database', 'error');
                        return;
                    }
                } catch {
                    window.showAlert('Network error while deleting project', 'error');
                    return;
                }

                if (this.activeProjectId === id) {
                    this.activeProjectId = null;
                }
                this.savedProjects = this.savedProjects.filter((p) => p.id !== id);
                this.refreshNearbyMicrogrid();
                window.showAlert('Removed saved roof project', 'info');
            },

            getProjectPayload() {
                const center = this.hasRoof && typeof turf !== 'undefined'
                    ? turf.centerOfMass(turf.polygon([toTurfRing(this.roofVertices)])).geometry.coordinates
                    : [71.4799, 33.9982];

                return {
                    session_id: this.liveSessionId,
                    building_name: this.roofName,
                    lat: Number(center[1].toFixed(7)),
                    lng: Number(center[0].toFixed(7)),
                    gross_area_m2: Number(this.grossRoofArea.toFixed(2)),
                    usable_area_m2: Number(this.usableRoofArea.toFixed(2)),
                    panel_count: this.activePanelCount,
                    wattage: Number(this.selectedWattage),
                    tilt_angle: Number(this.tiltAngle),
                    setback_pct: Number(this.setbackPct),
                    row_pitch_m: this.rowPitchM,
                    string_config: this.electricalDesign.summary,
                    azimuth: this.roofAzimuth,
                    orientation: this.orientation,
                    system_kw: Number(this.systemKw.toFixed(2)),
                    annual_mwh: Number(this.annualYieldMwh.toFixed(2)),
                    co2_offset_tons: Number(this.co2OffsetTons.toFixed(2)),
                    ghi: this.estimatedGhi,
                    tariff_pkr: Number(this.tariffPkrPerKwh),
                    monthly_savings_pkr: this.monthlySavingsPkr,
                    total_cost_pkr: this.totalCostPkr,
                    payback_years: Number(this.paybackYears.toFixed(2)),
                    self_consumption_pct: Number(this.selfConsumptionPct),
                    export_tariff_pkr: Number(this.exportTariffPkrPerKwh),
                    self_consumed_kwh: this.selfConsumedKwh,
                    exported_kwh: this.exportedKwh,
                    roof_polygon: this.hasRoof ? this.roofVertices.map((p) => ({ lat: p.lat, lng: p.lng })) : [],
                    obstacles: this.obstacles.map((o) => ({
                        id: o.id,
                        area: Number(o.area.toFixed(2)),
                        vertices: o.vertices.map((p) => ({ lat: p.lat, lng: p.lng })),
                        geojson: { type: 'Polygon', coordinates: [toTurfRing(o.vertices)] }
                    })),
                    disabled_panels: [...this.disabledPanels],
                    geojson: this.hasRoof
                        ? { type: 'Polygon', coordinates: [toTurfRing(this.roofVertices)] }
                        : null,
                    audit_summary: this.auditRecommendation,
                    ai_audit_summary: this.aiAudit,
                    pdf_storage_path: this.lastProposalPath ?? null
                };
            },

            loadProjectPayload(payload, { skipDraftSave = false } = {}) {
                if (!payload) return;
                this.activeProjectId = payload.id ?? null;
                if (payload.building_name) this.roofName = payload.building_name;
                if (payload.orientation) this.orientation = payload.orientation;
                if (payload.wattage || payload.panel_wattage) {
                    this.selectedWattage = Number(payload.wattage || payload.panel_wattage);
                }
                if (payload.tilt_angle !== undefined) this.tiltAngle = Number(payload.tilt_angle);
                if (payload.setback_pct !== undefined) this.setbackPct = Number(payload.setback_pct);
                if (payload.tariff_pkr || payload.tariff_pkr_per_kwh) {
                    this.tariffPkrPerKwh = Number(payload.tariff_pkr || payload.tariff_pkr_per_kwh);
                }
                if (payload.self_consumption_pct !== undefined) {
                    this.selfConsumptionPct = Number(payload.self_consumption_pct);
                }
                if (payload.export_tariff_pkr !== undefined) {
                    this.exportTariffPkrPerKwh = Number(payload.export_tariff_pkr);
                }
                if (payload.session_id) {
                    this.liveSessionId = payload.session_id;
                }
                if (payload.ai_audit_summary && typeof payload.ai_audit_summary === 'object') {
                    this.aiAudit = payload.ai_audit_summary;
                    this.aiAuditSource = payload.ai_audit_summary.engine || 'saved';
                }
                if (payload.pdf_storage_path) {
                    this.lastProposalPath = payload.pdf_storage_path;
                }
                this.disabledPanels = Array.isArray(payload.disabled_panels) ? [...payload.disabled_panels] : [];

                if (Array.isArray(payload.roof_polygon) && payload.roof_polygon.length >= 3) {
                    this.roofVertices = payload.roof_polygon.map((p) => ({ lat: Number(p.lat), lng: Number(p.lng) }));
                } else if (Array.isArray(payload.geojson?.coordinates?.[0]) && payload.geojson.coordinates[0].length >= 4) {
                    this.roofVertices = payload.geojson.coordinates[0].slice(0, -1).map(([lng, lat]) => ({ lat, lng }));
                }

                if (this.roofVertices.length >= 3) {
                    let targetLat = this.roofVertices[0].lat;
                    let targetLng = this.roofVertices[0].lng;
                    if (typeof turf !== 'undefined') {
                        try {
                            const [cLng, cLat] = turf.centerOfMass(turf.polygon([toTurfRing(this.roofVertices)])).geometry.coordinates;
                            targetLat = cLat;
                            targetLng = cLng;
                        } catch {
                            // Fallback to first vertex
                        }
                    }
                    this.activeCoords = formatCoords(targetLat, targetLng);
                    safeFlyTo(targetLat, targetLng, 19, { duration: 0.8 });
                }

                this.obstacles = Array.isArray(payload.obstacles)
                    ? payload.obstacles.map((o) => {
                        const vertices = Array.isArray(o.vertices)
                            ? o.vertices.map((p) => ({ lat: Number(p.lat), lng: Number(p.lng) }))
                            : (o.geojson?.coordinates?.[0] || []).slice(0, -1).map(([lng, lat]) => ({ lat, lng }));
                        return {
                            id: o.id || Date.now() + Math.random(),
                            vertices,
                            area: o.area || computePolygonArea(vertices)
                        };
                    })
                    : [];

                if (skipDraftSave) {
                    this.renderRoofAndObstacles();
                    this.renderPanels();
                } else {
                    this.rebuildLayout();
                }
            },

            exportLayout() {
                if (!this.hasRoof) {
                    window.showAlert('Draw a roof boundary before exporting layout', 'error');
                    return;
                }

                const payload = this.getProjectPayload();
                window.dispatchEvent(new CustomEvent('elite-vision:export', { detail: payload }));

                const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                const slug = this.roofName.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'solar-layout';
                a.href = url;
                a.download = `${slug}-${payload.system_kw}kw.json`;
                a.click();
                URL.revokeObjectURL(url);

                window.showAlert(`Exported ${payload.system_kw} kWp solar layout JSON`, 'success');
            },

            // ---------------------------------------------------------------
            // Supabase Edge Function — AI structural & yield audit
            // ---------------------------------------------------------------
            async runAiAudit() {
                if (!this.hasRoof || this.activePanelCount <= 0) {
                    window.showAlert('Draw a roof boundary with active panels before running the AI audit', 'error');
                    return;
                }

                this.aiAuditLoading = true;
                this.aiAuditError = null;
                this.drawerTab = 'engineering';

                const request = {
                    system_kw: Number(this.systemKw.toFixed(2)),
                    usable_area_m2: Number(this.usableRoofArea.toFixed(2)),
                    orientation: this.orientation,
                    tilt_angle: Number(this.tiltAngle),
                    panel_count: this.activePanelCount,
                    city: 'Peshawar',
                };

                let audit = null;
                let source = 'supabase-edge';

                try {
                    if (!supabase) {
                        throw new Error('Supabase client is not configured');
                    }
                    const { data, error } = await supabase.functions.invoke('solar-audit', { body: request });
                    if (error) throw error;
                    if (!data || typeof data !== 'object') throw new Error('Empty audit response');
                    audit = data;
                } catch (error) {
                    source = 'local-fallback';
                    this.aiAuditError = error?.message || 'Edge Function unavailable';
                    audit = localSolarAudit({
                        systemKw: request.system_kw,
                        usableAreaM2: request.usable_area_m2,
                        orientation: this.orientation,
                        tiltAngle: this.tiltAngle,
                        city: 'Peshawar',
                    });
                } finally {
                    this.aiAuditLoading = false;
                }

                this.aiAudit = {
                    ...audit,
                    engine: audit.engine || (source === 'supabase-edge' ? 'supabase-edge-deno' : 'local-fallback'),
                };
                this.aiAuditSource = source;

                const suffix = source === 'supabase-edge' ? 'Supabase Edge Function' : 'local model (Edge Function not deployed)';
                window.showAlert(
                    `${this.aiAudit.status || 'Approved'} • ${this.aiAudit.inverter_spec || 'Inverter sized'} via ${suffix}`,
                    source === 'supabase-edge' ? 'success' : 'info',
                    5200,
                );
            },

            // ---------------------------------------------------------------
            // Supabase Storage — private PDF + signed URL
            // ---------------------------------------------------------------
            async exportEngineeringPdf() {
                if (!this.hasRoof || this.activePanelCount <= 0) {
                    window.showAlert('Draw a roof boundary with active panels before exporting an engineering PDF', 'error');
                    return;
                }

                if (this.pdfLoading) return;
                this.pdfLoading = true;
                const preview = window.open('', '_blank');

                const disabledSet = new Set(this.disabledPanels);
                const activePanels = this.generatedPanels
                    .filter((panel) => !disabledSet.has(panel.id))
                    .map((panel) => panel.corners);

                const payload = {
                    ...this.getProjectPayload(),
                    active_panels: activePanels,
                    monthly_bars: this.monthlyYieldBars,
                    financial_25yr: this.financial25Year,
                    neighbors: this.nearbyNeighbors,
                    inverter_spec: this.aiAudit?.inverter_spec || this.auditRecommendation,
                    dc_ac_ratio: this.electricalDesign.dcAcRatio,
                };

                try {
                    const result = await exportProposalPdf(payload, { userId: this.currentUser?.id ?? null });
                    this.lastProposalPath = result.path;
                    this.lastProposalUrl = result.signedUrl;

                    if (this.activeProjectId && result.path) {
                        this.persistProposalPath(result.path);
                    }

                    if (result.signedUrl) {
                        if (preview) {
                            preview.location.href = result.signedUrl;
                        } else {
                            window.open(result.signedUrl, '_blank', 'noopener');
                        }
                        window.showAlert('Engineering PDF stored in Supabase Storage — signed URL opened', 'success', 5200);
                    } else {
                        preview?.close();
                        window.showAlert(
                            result.error
                                ? `Storage upload skipped (${result.error.message || 'unavailable'}) — PDF downloaded instead`
                                : 'Engineering PDF downloaded',
                            'info',
                            5200,
                        );
                    }
                } catch (error) {
                    preview?.close();
                    window.showAlert(error?.message || 'Could not export engineering PDF', 'error');
                } finally {
                    this.pdfLoading = false;
                }
            },

            async persistProposalPath(path) {
                try {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                    await fetch(`/api/projects/${this.activeProjectId}`, {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrf,
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ pdf_storage_path: path }),
                    });
                } catch {
                    // The signed URL still works even if the path cannot be persisted.
                }
            },

            // ---------------------------------------------------------------
            // Supabase Realtime — Presence + Broadcast co-design room
            // ---------------------------------------------------------------
            async shareLiveSession() {
                if (!supabase) {
                    window.showAlert('Configure VITE_SUPABASE_URL & VITE_SUPABASE_ANON_KEY to enable Realtime', 'error');
                    return;
                }
                if (!this.hasRoof) {
                    window.showAlert('Draw a roof boundary before sharing a live session', 'error');
                    return;
                }

                this.shareLoading = true;

                try {
                    if (!this.liveRoomCode) {
                        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                        const anchor = this.activeAnchorCoords;
                        const res = await fetch('/api/sessions', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': csrf,
                            },
                            credentials: 'same-origin',
                            body: JSON.stringify({
                                center_lat: anchor.lat,
                                center_lng: anchor.lng,
                                project_id: this.activeProjectId,
                            }),
                        });

                        if (!res.ok) {
                            throw new Error('Could not create a live design session');
                        }

                        const data = await res.json();
                        this.liveSessionId = data.session.id;
                        await this.joinLiveRoom(data.session.room_code);
                    }

                    this.shareUrl = `${window.location.origin}${window.location.pathname}?room=${this.liveRoomCode}`;
                    this.shareQr = await toQrDataUrl(this.shareUrl);
                    this.shareCopied = false;
                    this.shareOpen = true;
                } catch (error) {
                    window.showAlert(error?.message || 'Could not start live session', 'error');
                } finally {
                    this.shareLoading = false;
                }
            },

            async joinLiveRoom(roomCode) {
                if (!supabase || !roomCode) return;

                liveRoom?.leave();
                remoteCursorMarkers.forEach((marker) => marker.remove());
                remoteCursorMarkers = new Map();

                this.liveRoomCode = String(roomCode).toUpperCase();
                this.liveStatus = 'connecting';
                this.activePeers = [];
                this.peersCount = 0;

                liveRoom = new DesignRoom({
                    roomCode: this.liveRoomCode,
                    user: this.currentUser ? { id: this.currentUser.id, name: this.currentUser.name } : null,
                    onStatus: (status) => {
                        this.liveStatus = status === 'SUBSCRIBED' ? 'live' : String(status || '').toLowerCase();
                    },
                    onPresence: (peers) => {
                        this.activePeers = peers;
                        this.peersCount = peers.length;
                        this.syncRemoteCursorPeers();
                    },
                    onEvent: (payload) => this.handleRealtimeEvent(payload),
                    onSyncRequest: () => {
                        if (this.hasRoof) this.broadcastRoofState();
                    },
                });

                await liveRoom.join();

                if (this.hasRoof) {
                    this.broadcastRoofState();
                }
            },

            async joinRoomFromUrl() {
                const roomCode = new URLSearchParams(window.location.search).get('room');
                if (!roomCode) return;

                try {
                    const res = await fetch(`/api/sessions/${encodeURIComponent(roomCode)}`, {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    });
                    if (!res.ok) throw new Error('Live session not found');

                    const data = await res.json();
                    const session = data.session;
                    this.liveSessionId = session.id;

                    if (session.latest_project) {
                        this.loadProjectPayload(session.latest_project);
                    }

                    await this.joinLiveRoom(session.room_code);
                    this.shareUrl = window.location.href;
                    this.shareQr = await toQrDataUrl(this.shareUrl);

                    window.showAlert(`Joined live co-design room ${session.room_code}`, 'success');
                } catch (error) {
                    window.showAlert(error?.message || 'Live session link is invalid or expired', 'error');
                }
            },

            handleRealtimeEvent(payload) {
                if (!payload || typeof payload !== 'object') return;

                if (payload.action === 'cursor_move') {
                    this.upsertRemoteCursor(payload);
                    return;
                }

                this.applyingRemoteState = true;

                try {
                    if (Array.isArray(payload.disabled_panels)) {
                        this.disabledPanels = [...payload.disabled_panels];
                    }

                    if (payload.action === 'polygon_updated') {
                        if (Array.isArray(payload.roof_polygon) && payload.roof_polygon.length >= 3) {
                            this.roofVertices = payload.roof_polygon.map((point) => ({
                                lat: Number(point.lat),
                                lng: Number(point.lng),
                            }));
                        } else if (payload.roof_polygon) {
                            this.roofVertices = [];
                        }

                        if (Array.isArray(payload.obstacles)) {
                            this.obstacles = payload.obstacles.map((obstacle) => ({
                                id: obstacle.id || Date.now() + Math.random(),
                                area: Number(obstacle.area) || computePolygonArea(obstacle.vertices || []),
                                vertices: (obstacle.vertices || []).map((point) => ({
                                    lat: Number(point.lat),
                                    lng: Number(point.lng),
                                })),
                            }));
                        }

                        if (payload.roof_name) this.roofName = payload.roof_name;

                        this.rebuildLayout();
                        window.showAlert(`${payload.sender || 'Collaborator'} synced the roof layout`, 'info', 2200);
                    } else {
                        this.renderPanels();
                    }

                    this.persistGuestDraft();
                } finally {
                    this.applyingRemoteState = false;
                }
            },

            broadcastRoofState() {
                if (!this.liveRoomCode || this.applyingRemoteState || !liveRoom) return;

                liveRoom.broadcastRoof({
                    roof_polygon: this.roofVertices.map((point) => ({ lat: point.lat, lng: point.lng })),
                    obstacles: this.obstacles.map((obstacle) => ({
                        id: obstacle.id,
                        area: obstacle.area,
                        vertices: obstacle.vertices.map((point) => ({ lat: point.lat, lng: point.lng })),
                    })),
                    disabled_panels: [...this.disabledPanels],
                    roof_name: this.roofName,
                    system_kw: Number(this.systemKw.toFixed(2)),
                    sender: this.currentUser?.name || 'Guest Engineer',
                });
            },

            upsertRemoteCursor(payload) {
                if (!remoteCursorLayer || this.applyingRemoteState) return;

                const key = payload.user;
                const lat = Number(payload.lat);
                const lng = Number(payload.lng);
                if (!key || !Number.isFinite(lat) || !Number.isFinite(lng)) return;

                let marker = remoteCursorMarkers.get(key);
                if (!marker) {
                    const icon = L.divIcon({
                        className: 'peer-cursor-icon',
                        iconSize: [0, 0],
                        html: `<div class="peer-cursor"><span class="peer-cursor-dot"></span><span class="peer-cursor-label">${escapeHtml(payload.name || 'Peer')}</span></div>`,
                    });
                    marker = L.marker([lat, lng], { icon, interactive: false, keyboard: false, zIndexOffset: 1200 })
                        .addTo(remoteCursorLayer);
                    remoteCursorMarkers.set(key, marker);
                } else {
                    marker.setLatLng([lat, lng]);
                }
            },

            syncRemoteCursorPeers() {
                if (!remoteCursorMarkers.size) return;
                const liveKeys = new Set(this.activePeers.map((peer) => peer.key));
                remoteCursorMarkers.forEach((marker, key) => {
                    if (!liveKeys.has(key)) {
                        marker.remove();
                        remoteCursorMarkers.delete(key);
                    }
                });
            },

            async copyShareLink() {
                try {
                    await navigator.clipboard.writeText(this.shareUrl);
                    this.shareCopied = true;
                    setTimeout(() => { this.shareCopied = false; }, 1800);
                } catch {
                    window.showAlert('Copy failed — select the link and copy manually', 'error');
                }
            },

            closeShareModal() {
                this.shareOpen = false;
            },

            zoomIn() {
                if (!map) return;
                map.stop();
                map.zoomIn();
            },

            zoomOut() {
                if (!map) return;
                map.stop();
                map.zoomOut();
            },

            // Search & Geocoding
            get isSearching() {
                return this.searchQuery.trim().length > 0;
            },

            get activeSuggestions() {
                const q = this.searchQuery.trim();
                if (!q) {
                    return [...this.recentSearches, ...this.quickSites];
                }

                const lower = q.toLowerCase();
                const center = map?.getCenter();
                const seen = [];
                const results = [];

                const pushUnique = (item) => {
                    const lat = Number(item.lat);
                    const lng = Number(item.lng);
                    if (Number.isNaN(lat) || Number.isNaN(lng)) return;

                    const normTitle = item.title.toLowerCase().trim();
                    const duplicate = seen.some((existing) =>
                        existing.title === normTitle &&
                        Math.abs(existing.lat - lat) < 0.002 &&
                        Math.abs(existing.lng - lng) < 0.002
                    );
                    if (duplicate) return;

                    seen.push({ title: normTitle, lat, lng });
                    const distKm = center ? haversineKm(center.lat, center.lng, lat, lng) : NaN;
                    results.push({
                        ...item,
                        lat,
                        lng,
                        distanceLabel: item.distanceLabel || formatDistance(distKm)
                    });
                };

                const directHit = this.parseDirectLocation(q);
                if (directHit) pushUnique(directHit);

                [...this.recentSearches, ...this.quickSites].forEach((site) => {
                    if (
                        site.title.toLowerCase().includes(lower) ||
                        site.subtitle.toLowerCase().includes(lower) ||
                        (site.tag && site.tag.toLowerCase().includes(lower))
                    ) {
                        pushUnique(site);
                    }
                });

                this.remoteResults.forEach(pushUnique);
                return results.slice(0, 12);
            },

            parseDirectLocation(raw) {
                const gmapsAt = raw.match(/@(-?\d+\.\d+),(-?\d+\.\d+)/);
                const gmapsBang = raw.match(/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/);
                const gmapsQuery = raw.match(/[?&](?:q|query|ll)=(-?\d+\.\d+)[,%20+\s]+(-?\d+\.\d+)/i);
                const urlMatch = gmapsBang || gmapsAt || gmapsQuery;
                if (urlMatch) {
                    const lat = parseFloat(urlMatch[1]);
                    const lng = parseFloat(urlMatch[2]);
                    if (lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
                        const coords = formatCoords(lat, lng);
                        return {
                            title: coords,
                            subtitle: 'Extracted from Map Link',
                            coords,
                            lat,
                            lng,
                            zoom: 19,
                            tag: 'Map Link'
                        };
                    }
                }

                const dmsMatch = raw.match(
                    /(\d{1,3})°\s*(\d{1,2})['′]\s*(\d{1,2}(?:\.\d+)?)["″]?\s*([NSns])\s*[,\s]\s*(\d{1,3})°\s*(\d{1,2})['′]\s*(\d{1,2}(?:\.\d+)?)["″]?\s*([EWew])/
                );
                if (dmsMatch) {
                    let lat = Number(dmsMatch[1]) + Number(dmsMatch[2]) / 60 + Number(dmsMatch[3]) / 3600;
                    let lng = Number(dmsMatch[5]) + Number(dmsMatch[6]) / 60 + Number(dmsMatch[7]) / 3600;
                    if (dmsMatch[4].toUpperCase() === 'S') lat = -lat;
                    if (dmsMatch[8].toUpperCase() === 'W') lng = -lng;
                    if (lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
                        const coords = formatCoords(lat, lng);
                        return {
                            title: coords,
                            subtitle: 'DMS Geographic Coordinates',
                            coords,
                            lat,
                            lng,
                            zoom: 19,
                            tag: 'Coords'
                        };
                    }
                }

                const decMatch = raw.match(
                    /^(-?\d+(?:\.\d+)?)\s*°?\s*([NSns])?\s*[,\s]\s*(-?\d+(?:\.\d+)?)\s*°?\s*([EWew])?$/
                );
                if (decMatch) {
                    let lat = parseFloat(decMatch[1]);
                    let lng = parseFloat(decMatch[3]);
                    if (decMatch[2]?.toUpperCase() === 'S') lat = -Math.abs(lat);
                    if (decMatch[4]?.toUpperCase() === 'W') lng = -Math.abs(lng);
                    if (
                        !Number.isNaN(lat) && !Number.isNaN(lng) &&
                        lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180
                    ) {
                        const coords = formatCoords(lat, lng);
                        return {
                            title: coords,
                            subtitle: 'Direct Geographic Coordinates',
                            coords,
                            lat,
                            lng,
                            zoom: 19,
                            tag: 'Coords'
                        };
                    }
                }

                return null;
            },

            onSearchInput() {
                this.searchOpen = true;
                this.highlightedIndex = -1;
                clearTimeout(searchTimer);

                const q = this.searchQuery.trim();
                if (!q) {
                    searchAbort?.abort();
                    this.remoteResults = [];
                    this.searchLoading = false;
                    return;
                }

                if (this.parseDirectLocation(q)) {
                    searchAbort?.abort();
                    this.remoteResults = [];
                    this.searchLoading = false;
                    return;
                }

                this.searchLoading = true;
                searchTimer = setTimeout(() => {
                    this.fetchLocationSuggestions(q);
                }, 220);
            },

            async fetchLocationSuggestions(query) {
                searchAbort?.abort();
                const controller = new AbortController();
                searchAbort = controller;
                this.searchLoading = true;

                const center = map?.getCenter() || { lat: 33.9982, lng: 71.4799 };

                try {
                    const [arcgisRes, photonRes, nominatimRes] = await Promise.allSettled([
                        this.queryArcGIS(query, center, controller.signal),
                        this.queryPhoton(query, center, controller.signal),
                        this.queryNominatim(query, center, controller.signal)
                    ]);

                    if (controller.signal.aborted) return;

                    const arcgisItems = arcgisRes.status === 'fulfilled' ? arcgisRes.value : [];
                    const photonItems = photonRes.status === 'fulfilled' ? photonRes.value : [];
                    const nominatimItems = nominatimRes.status === 'fulfilled' ? nominatimRes.value : [];

                    const merged = [];
                    const maxLen = Math.max(arcgisItems.length, photonItems.length, nominatimItems.length);
                    for (let i = 0; i < maxLen; i++) {
                        if (arcgisItems[i]) merged.push(arcgisItems[i]);
                        if (photonItems[i]) merged.push(photonItems[i]);
                        if (nominatimItems[i]) merged.push(nominatimItems[i]);
                    }

                    this.remoteResults = merged;
                } catch (err) {
                    if (err.name !== 'AbortError') {
                        this.remoteResults = [];
                    }
                } finally {
                    if (searchAbort === controller) {
                        this.searchLoading = false;
                    }
                }
            },

            async queryArcGIS(query, center, signal) {
                const url =
                    `https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/findAddressCandidates` +
                    `?SingleLine=${encodeURIComponent(query)}` +
                    `&location=${center.lng},${center.lat}` +
                    `&maxLocations=8` +
                    `&outFields=PlaceName,Place_addr,Type,Addr_type,City,Region,Country` +
                    `&f=json`;

                const res = await fetch(url, { signal });
                if (!res.ok) return [];
                const data = await res.json();

                return (data.candidates || []).map((c) => {
                    const lat = Number(c.location?.y);
                    const lng = Number(c.location?.x);
                    const a = c.attributes || {};
                    const title = a.PlaceName || (c.address || '').split(',')[0] || query;
                    const subtitle = a.Place_addr || c.address || formatCoords(lat, lng);
                    const rawType = a.Type || a.Addr_type || 'Place';

                    return {
                        title,
                        subtitle,
                        coords: formatCoords(lat, lng),
                        lat,
                        lng,
                        zoom: resolveZoomForType(rawType),
                        tag: formatTag(rawType)
                    };
                });
            },

            async queryPhoton(query, center, signal) {
                const url =
                    `https://photon.komoot.io/api/?q=${encodeURIComponent(query)}` +
                    `&lat=${center.lat}&lon=${center.lng}&limit=8&lang=en`;

                const res = await fetch(url, { signal });
                if (!res.ok) return [];
                const data = await res.json();

                return (data.features || []).map((f) => {
                    const [lng, lat] = f.geometry.coordinates;
                    const p = f.properties || {};
                    const title = p.name || p.city || p.town || p.village || p.state || p.country || query;
                    const parts = [p.street, p.district || p.suburb, p.city || p.town || p.county, p.state, p.country]
                        .filter((part, idx, arr) => part && part !== title && arr.indexOf(part) === idx);
                    const coords = formatCoords(lat, lng);

                    return {
                        title,
                        subtitle: parts.length ? parts.join(', ') : coords,
                        coords,
                        lat,
                        lng,
                        zoom: resolveZoomForType(p.type),
                        tag: formatTag(p.osm_value || p.type)
                    };
                });
            },

            async queryNominatim(query, center, signal) {
                const d = 0.8;
                const viewbox = `${center.lng - d},${center.lat + d},${center.lng + d},${center.lat - d}`;
                const url =
                    `https://nominatim.openstreetmap.org/search?format=json` +
                    `&q=${encodeURIComponent(query)}` +
                    `&viewbox=${viewbox}&limit=6&accept-language=en`;

                const res = await fetch(url, { signal });
                if (!res.ok) return [];
                const items = await res.json();

                return (items || []).map((item) => {
                    const lat = parseFloat(item.lat);
                    const lng = parseFloat(item.lon);
                    const chunks = (item.display_name || '').split(',').map((s) => s.trim());
                    const title = chunks[0] || query;
                    const coords = formatCoords(lat, lng);

                    return {
                        title,
                        subtitle: chunks.slice(1, 5).join(', ') || coords,
                        coords,
                        lat,
                        lng,
                        zoom: resolveZoomForType(item.type),
                        tag: formatTag(item.type)
                    };
                });
            },

            moveHighlight(delta) {
                const len = this.activeSuggestions.length;
                if (!len) return;
                this.searchOpen = true;
                this.highlightedIndex = (this.highlightedIndex + delta + len) % len;
            },

            async submitSearch() {
                const list = this.activeSuggestions;
                if (this.highlightedIndex >= 0 && list[this.highlightedIndex]) {
                    this.selectSite(list[this.highlightedIndex]);
                    return;
                }

                const q = this.searchQuery.trim();
                if (!q) return;

                clearTimeout(searchTimer);
                if (list.length > 0 && !this.searchLoading) {
                    this.selectSite(list[0]);
                    return;
                }

                await this.fetchLocationSuggestions(q);
                if (this.activeSuggestions.length > 0) {
                    this.selectSite(this.activeSuggestions[0]);
                } else {
                    window.showAlert(`No location found for "${q}"`, 'error');
                }
            },

            clearSearchInput() {
                clearTimeout(searchTimer);
                searchAbort?.abort();
                this.searchQuery = '';
                this.remoteResults = [];
                this.searchLoading = false;
                this.highlightedIndex = -1;
                this.searchOpen = true;
                if (searchPin && map) {
                    map.removeLayer(searchPin);
                    searchPin = null;
                }
                this.$refs.searchInput?.focus();
            },

            loadRecentSearches() {
                try {
                    const raw = localStorage.getItem(RECENT_SEARCHES_KEY);
                    const parsed = raw ? JSON.parse(raw) : [];
                    if (Array.isArray(parsed)) {
                        this.recentSearches = parsed.filter(
                            (item) => item && typeof item.title === 'string' && typeof item.lat === 'number' && typeof item.lng === 'number'
                        );
                    }
                } catch {
                    this.recentSearches = [];
                }
            },

            saveRecentSearch(site) {
                const entry = {
                    title: site.title,
                    subtitle: site.subtitle || site.coords,
                    coords: site.coords || formatCoords(site.lat, site.lng),
                    lat: Number(site.lat),
                    lng: Number(site.lng),
                    zoom: site.zoom || 17,
                    tag: site.tag || 'Recent'
                };

                const filtered = this.recentSearches.filter((item) =>
                    item.title.toLowerCase() !== entry.title.toLowerCase() &&
                    !(Math.abs(item.lat - entry.lat) < 0.0005 && Math.abs(item.lng - entry.lng) < 0.0005)
                );

                this.recentSearches = [entry, ...filtered].slice(0, MAX_RECENT_SEARCHES);
                try {
                    localStorage.setItem(RECENT_SEARCHES_KEY, JSON.stringify(this.recentSearches));
                } catch {
                    // Ignore storage quota errors
                }
            },

            removeRecentSearch(index) {
                this.recentSearches.splice(index, 1);
                try {
                    localStorage.setItem(RECENT_SEARCHES_KEY, JSON.stringify(this.recentSearches));
                } catch {
                    // Ignore storage errors
                }
            },

            clearRecentSearches() {
                this.recentSearches = [];
                try {
                    localStorage.removeItem(RECENT_SEARCHES_KEY);
                } catch {
                    // Ignore storage errors
                }
            },

            dropSearchPin(site) {
                if (!map || typeof L === 'undefined') return;
                if (searchPin) {
                    map.removeLayer(searchPin);
                    searchPin = null;
                }

                const icon = L.divIcon({
                    className: '',
                    iconSize: [22, 22],
                    iconAnchor: [11, 11],
                    html: `
                        <div class="relative flex items-center justify-center w-5 h-5">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-(--accent) opacity-55"></span>
                            <span class="relative inline-flex rounded-full h-3 w-3 bg-(--accent) ring-2 ring-white"></span>
                        </div>
                    `
                });

                searchPin = L.marker([site.lat, site.lng], { icon })
                    .addTo(map)
                    .bindTooltip(site.title, {
                        direction: 'top',
                        offset: [0, -10],
                        className: 'text-[11px] font-medium'
                    });
            },

            selectSite(site) {
                this.searchQuery = site.title;
                this.activeCoords = site.coords || formatCoords(site.lat, site.lng);
                this.searchOpen = false;
                this.highlightedIndex = -1;
                this.saveRecentSearch(site);
                this.dropSearchPin(site);
                safeFlyTo(site.lat, site.lng, site.zoom || 19, { duration: 1.1 });
                window.showAlert(`Centered on ${site.title}`, 'info');
            },

            focusSearch() {
                if (this.modalOpen || this.projectsOpen) return;
                const input = this.$refs.searchInput ?? document.getElementById('search-input');
                if (input) {
                    this.searchOpen = true;
                    input.focus();
                    input.select();
                }
            },

            openModal() {
                if (!this.modalOpen) {
                    this.authLoading = false;
                    this.modalClosing = false;
                    this.modalOpen = true;
                }
            },

            closeModal() {
                if (this.modalOpen && !this.modalClosing) {
                    this.modalClosing = true;
                    setTimeout(() => {
                        this.modalOpen = false;
                        this.modalClosing = false;
                        this.authLoading = false;
                    }, 180);
                }
            }
        };
    });

    Alpine.data('profileDropdown', () => ({
        show: false,
        closing: false,

        toggleDropdown() {
            if (this.show && !this.closing) {
                this.closeDropdown();
            } else if (!this.show) {
                this.closing = false;
                this.show = true;
            }
        },

        closeDropdown() {
            if (this.show && !this.closing) {
                this.closing = true;
                setTimeout(() => {
                    this.show = false;
                    this.closing = false;
                }, 140);
            }
        }
    }));

    Alpine.data('alertCenter', () => ({
        alerts: [],
        nextId: 1,

        destroy() {
            this.alerts.forEach((alert) => this.pause(alert));
        },

        add({ type = 'success', message = '', duration = null, onConfirm = null, onDecline = null } = {}) {
            const id = this.nextId++;
            const resolvedDuration = duration ?? (type === 'confirm' ? 0 : 4000);
            const alert = {
                id,
                type,
                message,
                visible: false,
                duration: resolvedDuration,
                timer: null,
                onConfirm,
                onDecline
            };
            this.alerts.push(alert);

            this.$nextTick(() => {
                requestAnimationFrame(() => {
                    const target = this.alerts.find((item) => item.id === id);
                    if (target) {
                        target.visible = true;
                        this.resume(target);
                    }
                });
            });
        },

        confirm(alert) {
            alert.onConfirm?.();
            this.dismiss(alert.id);
        },

        decline(alert) {
            alert.onDecline?.();
            this.dismiss(alert.id);
        },

        pause(alert) {
            if (alert.timer) {
                clearTimeout(alert.timer);
                alert.timer = null;
            }
        },

        resume(alert) {
            if (alert.duration > 0 && alert.visible && !alert.timer) {
                alert.timer = setTimeout(() => this.dismiss(alert.id), alert.duration);
            }
        },

        dismiss(id) {
            const alert = this.alerts.find((item) => item.id === id);
            if (!alert || !alert.visible) return;

            this.pause(alert);
            alert.visible = false;

            setTimeout(() => {
                this.alerts = this.alerts.filter((item) => item.id !== id);
            }, 220);
        }
    }));
}

window.showAlert = (message, type = 'success', duration = 4000) => {
    window.dispatchEvent(new CustomEvent('elite-vision:alert', {
        detail: { message, type, duration }
    }));
};

window.showConfirm = (message) => new Promise((resolve) => {
    window.dispatchEvent(new CustomEvent('elite-vision:alert', {
        detail: {
            type: 'confirm',
            message,
            onConfirm: () => resolve(true),
            onDecline: () => resolve(false)
        }
    }));
});

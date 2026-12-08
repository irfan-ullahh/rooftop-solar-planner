import { supabase } from './supabase';

const TAB_ID = (() => {
    try {
        const existing = sessionStorage.getItem('elite-vision:tab_id');
        if (existing) return existing;
        const id = Math.random().toString(36).slice(2, 10);
        sessionStorage.setItem('elite-vision:tab_id', id);
        return id;
    } catch {
        return Math.random().toString(36).slice(2, 10);
    }
})();

/**
 * Thin, typed wrapper around one Supabase Realtime channel that carries both
 * Presence (who is online) and Broadcast (roof + cursor deltas).
 */
export class DesignRoom {
    constructor({ roomCode, user = null, onStatus, onPresence, onEvent, onSyncRequest }) {
        this.roomCode = roomCode;
        this.user = user;
        this.onStatus = onStatus ?? (() => {});
        this.onPresence = onPresence ?? (() => {});
        this.onEvent = onEvent ?? (() => {});
        this.onSyncRequest = onSyncRequest ?? (() => {});
        this.channel = null;
        this.peerKey = `${user?.id || 'guest'}:${TAB_ID}`;
        this.name = user?.name || 'Guest Engineer';
    }

    async join() {
        if (!supabase) {
            this.onStatus('unavailable');
            return null;
        }

        this.leave();

        this.channel = supabase.channel(`design-room:${this.roomCode}`, {
            config: {
                presence: { key: this.peerKey },
                broadcast: { self: false, ack: false },
            },
        });

        this.channel.on('presence', { event: 'sync' }, () => {
            const state = this.channel?.presenceState() ?? {};
            const peers = Object.entries(state)
                .flatMap(([key, entries]) => entries.map((entry) => ({ key, ...entry })))
                .filter((peer) => peer.key !== this.peerKey);

            this.onPresence(peers);
        });

        this.channel.on('broadcast', { event: 'roof_sync' }, ({ payload }) => {
            this.onEvent(payload);
        });

        this.channel.on('broadcast', { event: 'cursor' }, ({ payload }) => {
            this.onEvent({ action: 'cursor_move', ...payload });
        });

        this.channel.on('broadcast', { event: 'request_sync' }, () => {
            this.onSyncRequest();
        });

        await new Promise((resolve) => {
            this.channel.subscribe(async (status) => {
                this.onStatus(status);
                if (status === 'SUBSCRIBED') {
                    await this.track();
                    await this.send('request_sync', { from: this.peerKey });
                    resolve();
                } else if (status === 'CHANNEL_ERROR' || status === 'TIMED_OUT') {
                    resolve();
                }
            });
        });

        return this.channel;
    }

    async track() {
        await this.channel?.track({
            user: this.user?.id || 'guest',
            name: this.name,
            room: this.roomCode,
            online_at: new Date().toISOString(),
        });
    }

    async send(event, payload) {
        if (!this.channel) return;
        try {
            await this.channel.send({ type: 'broadcast', event, payload });
        } catch {
            // Realtime is best-effort; local state remains authoritative.
        }
    }

    broadcastRoof(state) {
        return this.send('roof_sync', { action: 'polygon_updated', ...state });
    }

    broadcastPanel(panelId, disabledPanels, systemKw) {
        return this.send('roof_sync', {
            action: 'toggle_panel',
            panel_id: panelId,
            disabled_panels: disabledPanels,
            system_kw: systemKw,
        });
    }

    broadcastCursor(latlng) {
        return this.send('cursor', {
            user: this.peerKey,
            name: this.name,
            lat: latlng.lat,
            lng: latlng.lng,
        });
    }

    leave() {
        if (!this.channel) return;
        try {
            this.channel.untrack();
            supabase.removeChannel(this.channel);
        } catch {
            // Ignore teardown errors.
        }
        this.channel = null;
    }
}

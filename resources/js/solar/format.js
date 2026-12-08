export const getThemeHex = (cssVar, fallback) => {
    const val = getComputedStyle(document.documentElement).getPropertyValue(cssVar).trim();
    return val || fallback;
};

export const formatCoords = (lat, lng) => {
    const fmtLat = `${Math.abs(lat).toFixed(4)}° ${lat >= 0 ? 'N' : 'S'}`;
    const fmtLng = `${Math.abs(lng).toFixed(4)}° ${lng >= 0 ? 'E' : 'W'}`;
    return `${fmtLat}, ${fmtLng}`;
};

export const resolveZoomForType = (type) => {
    const t = String(type || '').toLowerCase();
    if (['country', 'state', 'region', 'province'].includes(t)) return 10;
    if (['city', 'town', 'district', 'county', 'municipality', 'administrative'].includes(t)) return 14;
    if (['village', 'suburb', 'neighbourhood', 'locality', 'zone', 'sector'].includes(t)) return 16;
    return 19;
};

export const formatTag = (raw) => {
    if (!raw) return 'Place';
    const clean = String(raw).replace(/_/g, ' ').trim();
    return clean.charAt(0).toUpperCase() + clean.slice(1, 14);
};

export const formatDistance = (km) => {
    if (!Number.isFinite(km)) return '';
    if (km < 1) return `${Math.max(10, Math.round(km * 1000))} m`;
    if (km < 100) return `${km.toFixed(1)} km`;
    return `${Math.round(km)} km`;
};

export const bearingToCardinal = (deg) => {
    const dirs = ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'];
    const norm = ((deg % 360) + 360) % 360;
    return dirs[Math.round(norm / 22.5) % 16];
};

export const isPointInQuad = (lat, lng, corners) => {
    if (!corners || corners.length < 4) return false;
    let inside = false;
    for (let i = 0, j = corners.length - 1; i < corners.length; j = i++) {
        const xi = corners[i].lng;
        const yi = corners[i].lat;
        const xj = corners[j].lng;
        const yj = corners[j].lat;
        const intersect =
            yi > lat !== yj > lat &&
            lng < ((xj - xi) * (lat - yi)) / (yj - yi + 1e-15) + xi;
        if (intersect) inside = !inside;
    }
    return inside;
};

export const formatPKR = (amount) => {
    const val = Math.round(Number(amount) || 0);
    return val.toLocaleString('en-IN');
};

export const slugify = (value, fallback = 'solar-layout') => {
    const slug = String(value || '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-|-$/g, '');
    return slug || fallback;
};

export const escapeHtml = (value) =>
    String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;',
    }[char]));

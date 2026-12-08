// Peshawar solar engineering constants.
// Yield: 1,779 kWh/kWp/yr ≈ 148.25 kWh/kWp/month (NASA POWER / NEPRA).
export const BASE_MONTHLY_YIELD_PER_KW = 148.25;
export const ANNUAL_YIELD_PER_KWP = 1779;
export const CAPEX_PKR_PER_KW = 85000;
export const CO2_TONS_PER_KWH = 0.00053;

export const PANEL = Object.freeze({
    wattage: 585,
    widthM: 1.13,
    heightM: 2.28,
    footprintM2: 2.58,
    effectiveAreaM2: 4.12,
    setbackM: 0.1,
    rowGapM: 1.1,
});

export const PESHAWAR_CENTER = Object.freeze({ lat: 34.0151, lng: 71.5249 });

export const SEASONAL_MONTHS = Object.freeze([
    { label: 'J', full: 'January', weight: 0.72 },
    { label: 'F', full: 'February', weight: 0.81 },
    { label: 'M', full: 'March', weight: 0.96 },
    { label: 'A', full: 'April', weight: 1.08 },
    { label: 'M', full: 'May', weight: 1.19 },
    { label: 'J', full: 'June', weight: 1.15 },
    { label: 'J', full: 'July', weight: 1.06 },
    { label: 'A', full: 'August', weight: 1.02 },
    { label: 'S', full: 'September', weight: 0.99 },
    { label: 'O', full: 'October', weight: 0.90 },
    { label: 'N', full: 'November', weight: 0.77 },
    { label: 'D', full: 'December', weight: 0.68 },
]);

export const RECENT_SEARCHES_KEY = 'elite-vision:recent_searches';
export const GUEST_DRAFT_KEY = 'elite-vision:guest_draft';
export const PENDING_SAVE_KEY = 'elite-vision:pending_save';
export const MAX_RECENT_SEARCHES = 6;
export const MAX_UNDO_STEPS = 25;
export const MAX_RENDERED_PANELS = 5000;

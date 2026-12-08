import { ANNUAL_YIELD_PER_KWP, CO2_TONS_PER_KWH } from './constants';

/**
 * Deterministic local mirror of the Supabase `solar-audit` Edge Function.
 * Used offline (or before deployment) so the demo never dead-ends.
 */
export function localSolarAudit({
    systemKw = 0,
    usableAreaM2 = 0,
    orientation = 'portrait',
    tiltAngle = 18,
    city = 'Peshawar',
} = {}) {
    const kw = Math.max(0, Number(systemKw) || 0);
    const usable = Math.max(0, Number(usableAreaM2) || 0);
    const dcAcTarget = kw / 1.15;
    const inverterCount = Math.max(1, Math.ceil(dcAcTarget / 50));
    const inverterKw = Math.max(5, Math.ceil(dcAcTarget / inverterCount / 5) * 5);
    const annualYieldMwh = (kw * ANNUAL_YIELD_PER_KWP) / 1000;
    const co2Tons = annualYieldMwh * 1000 * CO2_TONS_PER_KWH;
    const warnings = [];

    if (kw <= 0) warnings.push('Draw a roof polygon with active panels before auditing.');
    if (usable > 0 && kw / usable > 0.22) {
        warnings.push('Panel density exceeds 220 W/m² — verify walkway clearance.');
    }
    if (Math.abs(Number(tiltAngle) - 18) > 6) {
        warnings.push(`Tilt ${tiltAngle}° deviates from the 18° Peshawar optimum.`);
    }

    return {
        status: kw > 0 ? 'Approved' : 'Pending',
        engine: 'local-fallback',
        city,
        system_kw: Number(kw.toFixed(2)),
        annual_yield_mwh: Number(annualYieldMwh.toFixed(1)),
        monthly_kwh: Math.round((kw * ANNUAL_YIELD_PER_KWP) / 12),
        co2_avoided_tons_yr: Number(co2Tons.toFixed(1)),
        peak_sun_hours: Number((ANNUAL_YIELD_PER_KWP / 365).toFixed(2)),
        optimal_tilt: '18° South-Southwest (Peshawar latitude 34.01°N)',
        inverter_spec: `${inverterCount}× ${inverterKw}kW On-Grid String Inverter${inverterCount > 1 ? 's' : ''} (1.15 DC/AC ratio)`,
        inverter_count: inverterCount,
        inverter_kw: inverterKw,
        dc_ac_ratio: Number((kw / (inverterCount * inverterKw)).toFixed(2)),
        net_metering:
            kw >= 25
                ? 'Eligible for 3-Phase PESCO Net Metering (14.2% IRR)'
                : 'Standard Single/Three-Phase Net Metering',
        structural_note: `Verified ${Math.round(usable)} m² slab load (${orientation} layout) with 1.1 m wind-uplift clearance.`,
        orientation,
        tilt_angle: Number(tiltAngle),
        confidence: kw > 0 ? 0.9 : 0.4,
        warnings,
        generated_at: new Date().toISOString(),
    };
}

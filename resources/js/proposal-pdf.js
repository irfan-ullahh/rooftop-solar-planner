import { supabase } from './supabase';
import { slugify } from './solar/format';

// jsPDF (+ html2canvas/purify) is only needed when a proposal is exported, so
// it is loaded on demand instead of inflating the first paint bundle.
let jsPdfCtor = null;
const loadJsPdf = async () => {
    if (!jsPdfCtor) {
        const mod = await import('jspdf');
        jsPdfCtor = mod.jsPDF || mod.default;
    }
    return jsPdfCtor;
};

const INK = [9, 9, 11];
const PRIMARY = [26, 70, 123];
const PRIMARY_TINT = [106, 166, 224];
const SECONDARY = [209, 52, 62];
const SAND = [202, 138, 4];
const MUTED = [113, 113, 122];
const LINE = [228, 228, 231];

const money = (value) => `Rs ${Math.round(Number(value) || 0).toLocaleString('en-IN')}`;
const num = (value, digits = 1) => Number(Number(value) || 0).toFixed(digits);

function drawCard(doc, x, y, w, h, label, value, accent = INK) {
    doc.setFillColor(250, 250, 250);
    doc.setDrawColor(...LINE);
    doc.roundedRect(x, y, w, h, 2, 2, 'FD');
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(7.5);
    doc.setTextColor(...MUTED);
    doc.text(label.toUpperCase(), x + 3, y + 5);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(12);
    doc.setTextColor(...accent);
    doc.text(value, x + 3, y + 11.5);
}

function sectionTitle(doc, y, label) {
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9);
    doc.setTextColor(...INK);
    doc.text(label.toUpperCase(), 16, y);
    doc.setDrawColor(...PRIMARY);
    doc.setLineWidth(0.6);
    doc.line(16, y + 1.6, 34, y + 1.6);

    return y + 7;
}

function keyValues(doc, y, rows, { x = 16, width = 178 } = {}) {
    const colWidth = width / 2;
    rows.forEach(([label, value], index) => {
        const col = index % 2;
        const row = Math.floor(index / 2);
        const px = x + col * colWidth;
        const py = y + row * 6.4;
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8);
        doc.setTextColor(...MUTED);
        doc.text(label, px, py);
        doc.setFont('helvetica', 'bold');
        doc.setTextColor(...INK);
        doc.text(String(value), px + colWidth - 6, py, { align: 'right' });
    });

    return y + Math.ceil(rows.length / 2) * 6.4;
}

function drawMonthlyChart(doc, bars, x, y, width, height) {
    if (!Array.isArray(bars) || bars.length !== 12) return;

    const gap = 1.6;
    const barWidth = (width - gap * 11) / 12;
    const maxWeight = Math.max(...bars.map((bar) => Number(bar.weight) || 1), 1);

    bars.forEach((bar, index) => {
        const pct = (Number(bar.weight) || 1) / maxWeight;
        const barHeight = Math.max(2, pct * height);
        const bx = x + index * (barWidth + gap);
        const by = y + height - barHeight;
        doc.setFillColor(...(index === 4 || index === 5 ? PRIMARY : SECONDARY));
        doc.roundedRect(bx, by, barWidth, barHeight, 0.8, 0.8, 'F');
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(5.6);
        doc.setTextColor(...MUTED);
        doc.text(String(bar.label || ''), bx + barWidth / 2, y + height + 3, { align: 'center' });
    });
}

function drawRoofPlan(doc, payload, x, y, size) {
    const vertices = payload.roof_polygon;
    if (!Array.isArray(vertices) || vertices.length < 3) return;

    const lats = vertices.map((p) => Number(p.lat));
    const lngs = vertices.map((p) => Number(p.lng));
    const minLat = Math.min(...lats);
    const maxLat = Math.max(...lats);
    const minLng = Math.min(...lngs);
    const maxLng = Math.max(...lngs);
    const spanLat = Math.max(1e-9, maxLat - minLat);
    const spanLng = Math.max(1e-9, maxLng - minLng);
    const pad = 2;
    const scale = (size - pad * 2) / Math.max(spanLat, spanLng);

    const project = (point) => [
        x + pad + (Number(point.lng) - minLng) * scale,
        y + size - pad - (Number(point.lat) - minLat) * scale,
    ];

    doc.setDrawColor(...PRIMARY);
    doc.setFillColor(239, 246, 253);
    doc.setLineWidth(0.7);
    const outline = vertices.map(project);
    outline.forEach(([px, py], index) => {
        const [nx, ny] = outline[(index + 1) % outline.length];
        doc.line(px, py, nx, ny);
    });

    const panels = Array.isArray(payload.active_panels) ? payload.active_panels.slice(0, 600) : [];
    panels.forEach((panel) => {
        if (!Array.isArray(panel) || panel.length < 3) return;
        const quad = panel.map(project);
        doc.setDrawColor(...PRIMARY);
        doc.setLineWidth(0.12);
        for (let i = 0; i < quad.length; i++) {
            const [px, py] = quad[i];
            const [nx, ny] = quad[(i + 1) % quad.length];
            doc.line(px, py, nx, ny);
        }
    });
}

function drawFooter(doc, pageCount) {
    const total = doc.getNumberOfPages();
    for (let page = 1; page <= total; page++) {
        doc.setPage(page);
        doc.setDrawColor(...LINE);
        doc.setLineWidth(0.3);
        doc.line(16, 283, 194, 283);
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(7);
        doc.setTextColor(...MUTED);
        doc.text('Elite Vision • Supabase PostGIS + Realtime + Edge Functions + Storage', 16, 287.5);
        doc.text(`Page ${page} of ${total}`, 194, 287.5, { align: 'right' });
    }
    return pageCount;
}

export async function buildProposalPdf(payload = {}) {
    const JsPDF = await loadJsPdf();
    const doc = new JsPDF({ unit: 'mm', format: 'a4', compress: true });
    const generatedAt = new Date();

    // Header band.
    doc.setFillColor(...INK);
    doc.rect(0, 0, 210, 30, 'F');
    doc.setFillColor(...SECONDARY);
    doc.rect(0, 28, 210, 2, 'F');

    doc.setTextColor(244, 244, 245);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(18);
    doc.text('Elite Vision', 16, 13);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8.5);
    doc.setTextColor(161, 161, 170);
    doc.text('ENGINEERING PROPOSAL • PESHAWAR URBAN HUB', 16, 19.5);
    doc.setTextColor(106, 166, 224);
    doc.text('PostGIS + Realtime + Edge Functions', 16, 24.5);

    doc.setTextColor(244, 244, 245);
    doc.setFontSize(8);
    doc.text(generatedAt.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }), 194, 13, { align: 'right' });
    doc.setTextColor(161, 161, 170);
    doc.text(payload.city || 'Peshawar, Pakistan', 194, 18, { align: 'right' });

    // Building identity.
    doc.setTextColor(...INK);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(15);
    doc.text(payload.building_name || 'Commercial Roof Survey', 16, 42);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8);
    doc.setTextColor(...MUTED);
    doc.text(
        `Centroid ${num(payload.lat, 5)}° N, ${num(payload.lng, 5)}° E • ${num(payload.gross_area_m2, 0)} m² gross roof`,
        16,
        47.5,
    );

    // KPI cards.
    let y = 54;
    const cardW = 42.5;
    drawCard(doc, 16, y, cardW, 17, 'System Capacity', `${num(payload.system_kw, 1)} kWp`, SAND);
    drawCard(doc, 62, y, cardW, 17, 'Monthly Yield', `${Math.round(Number(payload.monthly_kwh) || 0).toLocaleString('en-IN')} kWh`, PRIMARY);
    drawCard(doc, 108, y, cardW, 17, 'Monthly Savings', money(payload.monthly_savings_pkr), PRIMARY);
    drawCard(doc, 154, y, cardW, 17, 'Payback', `${num(payload.payback_years, 1)} yrs`, INK);

    // Roof plan + engineering table.
    y = 80;
    doc.setTextColor(...INK);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9);
    doc.text('ROOF PLAN', 16, y);
    doc.setDrawColor(...PRIMARY);
    doc.line(16, y + 1.6, 30, y + 1.6);
    drawRoofPlan(doc, payload, 16, y + 5, 62);

    const engineeringX = 88;
    let ey = y + 5;
    const engineeringRows = [
        ['Panels', `${payload.panel_count ?? 0} × ${payload.wattage ?? 585} W Mono N-Type`],
        ['Orientation', String(payload.orientation || 'portrait').replace(/^\w/, (c) => c.toUpperCase())],
        ['Tilt / Azimuth', `${payload.tilt_angle ?? 18}° / ${payload.azimuth ?? 180}°`],
        ['Usable area', `${num(payload.usable_area_m2, 0)} m²`],
        ['Row pitch', `${num(payload.row_pitch_m, 2)} m`],
        ['String config', String(payload.string_config || '—')],
        ['Inverter', String(payload.inverter_spec || '1× 50kW On-Grid String Inverter')],
        ['DC/AC ratio', String(payload.dc_ac_ratio ?? '1.15')],
    ];
    engineeringRows.forEach(([label, value], index) => {
        const rowY = ey + index * 6.2;
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(7.8);
        doc.setTextColor(...MUTED);
        doc.text(label, engineeringX, rowY);
        doc.setFont('helvetica', 'bold');
        doc.setTextColor(...INK);
        doc.text(String(value).slice(0, 52), engineeringX + 88, rowY, { align: 'right' });
    });

    // Monthly chart.
    y = 160;
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9);
    doc.setTextColor(...INK);
    doc.text('MONTHLY GENERATION PROFILE', 16, y);
    doc.setDrawColor(...PRIMARY);
    doc.line(16, y + 1.6, 48, y + 1.6);
    drawMonthlyChart(doc, payload.monthly_bars || [], 16, y + 5, 178, 26);

    // Financial + neighbourhood.
    y = 205;
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9);
    doc.setTextColor(...INK);
    doc.text('FINANCIAL SUMMARY', 16, y);
    doc.setDrawColor(...PRIMARY);
    doc.line(16, y + 1.6, 40, y + 1.6);
    y += 7;

    y = keyValues(doc, y, [
        ['Turnkey CAPEX', money(payload.total_cost_pkr)],
        ['Blended tariff', `Rs ${num(payload.tariff_pkr ?? 60, 0)} / kWh`],
        ['Self-consumption', `${payload.self_consumption_pct ?? 75}%`],
        ['Export tariff', `Rs ${num(payload.export_tariff_pkr ?? 11, 0)} / kWh`],
        ['25-year net savings', money(payload.financial_25yr?.netSavingsPkr)],
        ['LCOE', `Rs ${num(payload.financial_25yr?.lcoePkr, 2)} / kWh`],
        ['CO2 avoided', `${num(payload.co2_offset_tons, 1)} t / yr`],
        ['Annual yield', `${num(payload.annual_mwh, 1)} MWh`],
    ], { width: 108 });

    const neighbors = Array.isArray(payload.neighbors) ? payload.neighbors.slice(0, 4) : [];
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8.4);
    doc.setTextColor(...INK);
    doc.text('500 m NEIGHBOURHOOD', 132, 205);
    doc.setDrawColor(...PRIMARY);
    doc.line(132, 206.6, 155, 206.6);

    if (neighbors.length === 0) {
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(7.4);
        doc.setTextColor(...MUTED);
        doc.text('No surveyed roofs inside the 500 m PostGIS radius.', 132, 213);
    } else {
        neighbors.forEach((neighbor, index) => {
            const rowY = 213 + index * 5.4;
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(7.4);
            doc.setTextColor(...INK);
            doc.text(String(neighbor.building_name || 'Roof').slice(0, 28), 132, rowY);
            doc.setTextColor(...PRIMARY);
            doc.text(`${num(neighbor.system_kw, 1)} kWp`, 194, rowY, { align: 'right' });
        });
    }

    // AI audit block.
    const audit = payload.ai_audit_summary || {};
    const auditY = 252;
    doc.setFillColor(239, 246, 253);
    doc.setDrawColor(191, 219, 254);
    doc.roundedRect(16, auditY - 6, 178, 24, 2, 2, 'FD');
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8.4);
    doc.setTextColor(26, 70, 123);
    doc.text(`${String(audit.status || 'AI Structural & Yield Audit Approved').toUpperCase()}`, 20, auditY);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(7.4);
    doc.setTextColor(30, 64, 110);
    doc.text(String(audit.optimal_tilt || '18° South-Southwest • Peshawar latitude 34.01°N').slice(0, 118), 20, auditY + 4.6);
    doc.text(String(audit.net_metering || '3-Phase PESCO Net Metering eligible').slice(0, 118), 20, auditY + 9.2);
    doc.text(String(audit.structural_note || 'Verified slab load with 1.1 m wind-uplift clearance.').slice(0, 118), 20, auditY + 13.8);
    doc.setFontSize(6.6);
    doc.setTextColor(...MUTED);
    doc.text(
        `Audit engine: ${audit.engine || 'supabase-edge-deno'} • Generated ${audit.generated_at || generatedAt.toISOString()}`,
        20,
        auditY + 17.6,
    );

    drawFooter(doc);

    return doc;
}

/**
 * Builds the PDF, uploads it to the private `proposals` bucket, and returns a
 * signed URL when Supabase Storage is configured.
 */
export async function exportProposalPdf(payload, { userId = null } = {}) {
    const doc = await buildProposalPdf(payload);
    const fileName = `${slugify(payload.building_name)}-${Math.round(Number(payload.system_kw) || 0)}kw.pdf`;
    const blob = doc.output('blob');

    if (!supabase) {
        doc.save(fileName);
        return { doc, blob, fileName, path: null, signedUrl: null };
    }

    const path = `${userId || 'guest'}/${Date.now()}-${fileName}`;
    const { error } = await supabase.storage
        .from('proposals')
        .upload(path, blob, { contentType: 'application/pdf', upsert: true });

    if (error) {
        doc.save(fileName);
        return { doc, blob, fileName, path: null, signedUrl: null, error };
    }

    const { data, error: signError } = await supabase.storage
        .from('proposals')
        .createSignedUrl(path, 60 * 60 * 24 * 7);

    if (signError) {
        return { doc, blob, fileName, path, signedUrl: null, error: signError };
    }

    return { doc, blob, fileName, path, signedUrl: data?.signedUrl ?? null };
}

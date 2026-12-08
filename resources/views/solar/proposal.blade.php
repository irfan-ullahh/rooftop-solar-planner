<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Solar Engineering Proposal — {{ $survey['building_name'] ?? 'Roof Survey' }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm 14mm;
        }
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, sans-serif;
            color: #0f172a;
            background: #f1f5f9;
            font-size: 11px;
            line-height: 1.45;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .sheet {
            max-width: 210mm;
            margin: 16px auto;
            background: #ffffff;
            padding: 24px 28px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
            border-radius: 6px;
        }
        .print-bar {
            max-width: 210mm;
            margin: 14px auto 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #0f172a;
            color: #f8fafc;
            padding: 10px 16px;
            border-radius: 8px;
        }
        .print-btn {
            background: #0284c7;
            color: #fff;
            border: none;
            padding: 7px 14px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 12px;
            cursor: pointer;
        }
        .print-btn:hover { background: #0369a1; }
        @media print {
            body { background: #ffffff; }
            .print-bar { display: none !important; }
            .sheet {
                margin: 0;
                padding: 0;
                box-shadow: none;
                border-radius: 0;
                max-width: 100%;
            }
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }
        .brand {
            font-size: 18px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #0f172a;
        }
        .brand span { color: #0284c7; }
        .sub-brand {
            font-size: 10px;
            color: #475569;
            margin-top: 2px;
        }
        .meta {
            text-align: right;
            font-size: 10px;
            color: #475569;
        }
        .meta strong { color: #0f172a; }
        .site-banner {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 4px solid #0284c7;
            border-radius: 6px;
            padding: 10px 14px;
            margin-bottom: 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .site-title {
            font-size: 14px;
            font-weight: 700;
            color: #0f172a;
        }
        .site-coords {
            font-size: 10px;
            color: #64748b;
            margin-top: 2px;
        }
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-bottom: 16px;
        }
        .kpi {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 9px 11px;
            background: #ffffff;
        }
        .kpi-label {
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            font-weight: 600;
        }
        .kpi-val {
            font-size: 16px;
            font-weight: 800;
            color: #0f172a;
            margin-top: 2px;
        }
        .kpi-val.accent { color: #0284c7; }
        .kpi-val.green { color: #059669; }
        .kpi-sub {
            font-size: 9.5px;
            color: #64748b;
            margin-top: 1px;
        }
        .section-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #0f172a;
            margin: 14px 0 8px;
            padding-bottom: 4px;
            border-bottom: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
        }
        .two-col {
            display: grid;
            grid-template-columns: 1.35fr 1fr;
            gap: 14px;
            margin-bottom: 14px;
        }
        .cad-box {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #f8fafc;
            padding: 8px;
            text-align: center;
        }
        .cad-legend {
            display: flex;
            justify-content: center;
            gap: 14px;
            font-size: 9.5px;
            color: #475569;
            margin-top: 6px;
        }
        .dot {
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 2px;
            margin-right: 4px;
            vertical-align: middle;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10px;
        }
        th, td {
            padding: 6px 8px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }
        th {
            background: #f1f5f9;
            font-weight: 700;
            color: #334155;
            font-size: 9.5px;
            text-transform: uppercase;
        }
        td.num, th.num { text-align: right; }
        .spec-table td:first-child {
            color: #475569;
            width: 48%;
        }
        .spec-table td:last-child {
            font-weight: 600;
            color: #0f172a;
            text-align: right;
        }
        .audit-note {
            margin-top: 8px;
            padding: 8px 10px;
            background: #f0f9ff;
            border: 1px solid #bae6fd;
            border-radius: 5px;
            font-size: 10px;
            color: #0c4a6e;
        }
        .month-strip {
            display: grid;
            grid-template-columns: repeat(12, 1fr);
            gap: 4px;
            margin-top: 6px;
        }
        .m-cell {
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            padding: 5px 2px;
            text-align: center;
            background: #f8fafc;
        }
        .m-cell strong {
            display: block;
            font-size: 9.5px;
            color: #0284c7;
        }
        .m-cell span {
            display: block;
            font-size: 9px;
            color: #334155;
            margin-top: 2px;
        }
        .footer {
            margin-top: 18px;
            padding-top: 10px;
            border-top: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
            font-size: 9.5px;
            color: #64748b;
        }
    </style>
</head>
<body>
@php
    $systemKw = (float) ($survey['system_kw'] ?? 0);
    $panelCount = (int) ($survey['panel_count'] ?? 0);
    $wattage = (int) ($survey['wattage'] ?? 585);
    $tiltAngle = (int) ($survey['tilt_angle'] ?? 18);
    $azimuth = (int) ($survey['azimuth'] ?? 180);
    $rowPitch = (float) ($survey['row_pitch_m'] ?? 0);
    $stringConfig = $survey['string_config'] ?? '—';
    $electrical = $survey['electrical'] ?? [];
    $vocCold = (int) ($electrical['vocColdV'] ?? 0);
    $dcAcRatio = $electrical['dcAcRatio'] ?? '1.15';
    $stringsCount = max(1, (int) ($electrical['strings'] ?? 1));

    // Inverter sizing matching CAD engine
    $targetAcKw = $systemKw / 1.15;
    if ($targetAcKw <= 15) {
        $invQty = 1;
        $invSpec = max(5, (int) (ceil($targetAcKw / 5) * 5)) . ' kW IP65 Hybrid / On-Grid Smart Inverter';
    } elseif ($targetAcKw <= 35) {
        $invQty = 1;
        $invSpec = ((int) (ceil($targetAcKw / 5) * 5)) . ' kW 3-Phase Multi-MPPT String Inverter';
    } else {
        $invQty = max(1, (int) ceil($targetAcKw / 50));
        $invSpec = '50 kW 3-Phase On-Grid Multi-MPPT String Inverter';
    }

    $dcCableMeters = (int) (ceil(($stringsCount * 45) / 10) * 10);

    // Project roof polygon, obstacles & active panels into SVG coordinates
    $roofPts = $survey['roof_polygon'] ?? [];
    $obstacles = $survey['obstacles'] ?? [];
    $activePanels = $survey['active_panels'] ?? [];

    $lats = array_column($roofPts, 'lat');
    $lngs = array_column($roofPts, 'lng');
    $minLat = min($lats);
    $maxLat = max($lats);
    $minLng = min($lngs);
    $maxLng = max($lngs);
    $midLat = ($minLat + $maxLat) / 2;
    $cosLat = max(0.1, cos(deg2rad($midLat)));

    $spanX = max(1e-7, ($maxLng - $minLng) * $cosLat);
    $spanY = max(1e-7, $maxLat - $minLat);

    $svgW = 540;
    $svgH = 260;
    $pad = 22;
    $scale = min(($svgW - 2 * $pad) / $spanX, ($svgH - 2 * $pad) / $spanY);
    $drawW = $spanX * $scale;
    $drawH = $spanY * $scale;
    $offX = ($svgW - $drawW) / 2;
    $offY = ($svgH - $drawH) / 2;

    $toSvgPoints = function (array $pts) use ($minLng, $maxLat, $cosLat, $scale, $offX, $offY): string {
        $pairs = [];
        foreach ($pts as $p) {
            $x = $offX + (((float) $p['lng'] - $minLng) * $cosLat) * $scale;
            $y = $offY + ($maxLat - (float) $p['lat']) * $scale;
            $pairs[] = round($x, 1) . ',' . round($y, 1);
        }
        return implode(' ', $pairs);
    };
@endphp

<div class="print-bar">
    <div>
        <strong>SolarVision Engineering Proposal</strong>
        <span style="opacity: 0.75; margin-left: 8px; font-size: 11px;">Ready for A4 Print or Save as PDF</span>
    </div>
    <button type="button" class="print-btn" onclick="window.print()">Print / Save as PDF</button>
</div>

<div class="sheet">
    <div class="header">
        <div>
            <div class="brand">Solar<span>Vision</span></div>
            <div class="sub-brand">Engineered by Elite Vision • PV CAD &amp; Yield Audit Report</div>
        </div>
        <div class="meta">
            <div>Ref: <strong>{{ $referenceNo }}</strong></div>
            <div>Generated: <strong>{{ $generatedAt }}</strong></div>
            <div>Grid Interconnect: <strong>{{ $systemKw >= 25 ? '3-Phase PESCO Net Metering' : 'Standard Net Metering' }}</strong></div>
        </div>
    </div>

    <div class="site-banner">
        <div>
            <div class="site-title">{{ $survey['building_name'] ?? 'Roof Solar Survey' }}</div>
            <div class="site-coords">
                Coordinates: {{ number_format((float) ($survey['lat'] ?? 0), 5) }}° N, {{ number_format((float) ($survey['lng'] ?? 0), 5) }}° E
                &bull; Gross Roof: {{ number_format((float) ($survey['gross_area_m2'] ?? 0), 0) }} m²
                &bull; Usable Area: {{ number_format((float) ($survey['usable_area_m2'] ?? 0), 0) }} m²
            </div>
        </div>
        <div style="text-align: right;">
            <div style="font-size: 9px; text-transform: uppercase; color: #64748b; font-weight: 700;">Irradiance Source</div>
            <div style="font-size: 12px; font-weight: 700; color: #0284c7;">{{ $survey['ghi'] ?? '5.23' }} kWh/m²/day</div>
            <div style="font-size: 9px; color: #64748b;">NASA POWER Climatology</div>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi">
            <div class="kpi-label">System Capacity</div>
            <div class="kpi-val accent">{{ number_format($systemKw, 1) }} kWp</div>
            <div class="kpi-sub">{{ $panelCount }} × {{ $wattage }}W Mono N-Type</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">Annual Generation</div>
            <div class="kpi-val">{{ number_format((float) ($survey['annual_mwh'] ?? 0), 1) }} MWh</div>
            <div class="kpi-sub">{{ number_format((float) ($survey['co2_offset_tons'] ?? 0), 1) }} t CO₂ offset / yr</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">Est. Monthly Savings</div>
            <div class="kpi-val green">Rs {{ number_format((int) ($survey['monthly_savings_pkr'] ?? 0)) }}</div>
            <div class="kpi-sub">At Rs {{ $survey['tariff_pkr'] ?? 60 }}/kWh tariff</div>
        </div>
        <div class="kpi">
            <div class="kpi-label">Turnkey CAPEX &amp; ROI</div>
            <div class="kpi-val">{{ number_format((float) ($survey['payback_years'] ?? 0), 1) }} Yrs</div>
            <div class="kpi-sub">Est. Rs {{ number_format((int) ($survey['total_cost_pkr'] ?? 0)) }}</div>
        </div>
    </div>

    <div class="two-col">
        <div>
            <div class="section-title" style="margin-top: 0;">
                <span>PV Array CAD Layout Blueprint</span>
                <span style="font-weight: 500; color: #64748b;">{{ ucfirst($survey['orientation'] ?? 'portrait') }} &bull; {{ $tiltAngle }}° Tilt</span>
            </div>
            <div class="cad-box">
                <svg viewBox="0 0 {{ $svgW }} {{ $svgH }}" width="100%" height="auto" xmlns="http://www.w3.org/2000/svg">
                    <polygon points="{{ $toSvgPoints($roofPts) }}" fill="#e0f2fe" stroke="#0284c7" stroke-width="2" />
                    @foreach ($obstacles as $obs)
                        @if (!empty($obs['vertices']))
                            <polygon points="{{ $toSvgPoints($obs['vertices']) }}" fill="#fee2e2" stroke="#dc2626" stroke-width="1.4" stroke-dasharray="4 3" />
                        @endif
                    @endforeach
                    @foreach ($activePanels as $corners)
                        @if (is_array($corners) && count($corners) >= 4)
                            <polygon points="{{ $toSvgPoints($corners) }}" fill="#1e3a8a" stroke="#7dd3fc" stroke-width="0.6" />
                        @endif
                    @endforeach
                    <g transform="translate({{ $svgW - 28 }}, 24)">
                        <circle cx="0" cy="0" r="12" fill="#ffffff" stroke="#94a3b8" stroke-width="1" />
                        <polygon points="0,-8 3,2 0,0 -3,2" fill="#dc2626" />
                        <text x="0" y="9" font-size="6" font-weight="700" text-anchor="middle" fill="#0f172a">N</text>
                    </g>
                </svg>
                <div class="cad-legend">
                    <span><i class="dot" style="background:#e0f2fe;border:1px solid #0284c7;"></i>Roof Boundary</span>
                    <span><i class="dot" style="background:#1e3a8a;"></i>Active PV Modules ({{ $panelCount }})</span>
                    <span><i class="dot" style="background:#fee2e2;border:1px solid #dc2626;"></i>Obstacle Cutout</span>
                </div>
            </div>
        </div>

        <div>
            <div class="section-title" style="margin-top: 0;">
                <span>Engineering &amp; MPPT Audit</span>
            </div>
            <table class="spec-table">
                <tr>
                    <td>Primary Roof Azimuth</td>
                    <td>{{ $azimuth }}°</td>
                </tr>
                <tr>
                    <td>Array Tilt &amp; Setback</td>
                    <td>{{ $tiltAngle }}° / {{ $survey['setback_pct'] ?? 14 }}%</td>
                </tr>
                <tr>
                    <td>Winter Shading Row Pitch</td>
                    <td>{{ number_format($rowPitch, 2) }} m</td>
                </tr>
                <tr>
                    <td>MPPT String Topology</td>
                    <td>{{ $stringConfig }}</td>
                </tr>
                <tr>
                    <td>Max Cold String Voc (0°C)</td>
                    <td>{{ $vocCold }} V DC</td>
                </tr>
                <tr>
                    <td>Design DC / AC Ratio</td>
                    <td>{{ $dcAcRatio }}</td>
                </tr>
            </table>
            <div class="audit-note">
                <strong>Engineering Note:</strong> {{ $survey['audit_summary'] ?? 'Array geometry verified for winter solstice noon self-shading clearance and IEC 62548 cold-temperature string voltage limits.' }}
            </div>
        </div>
    </div>

    <div class="section-title">
        <span>Indicative Bill of Materials (BOM)</span>
        <span style="font-weight: 500; color: #64748b;">Tier-1 Commercial Specification</span>
    </div>
    <table>
        <thead>
            <tr>
                <th style="width: 6%;">#</th>
                <th style="width: 30%;">Component</th>
                <th style="width: 48%;">Technical Specification</th>
                <th class="num" style="width: 16%;">Quantity</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>1</td>
                <td><strong>Solar PV Modules</strong></td>
                <td>Tier-1 Monocrystalline N-Type TOPCon Bifacial Module ({{ $wattage }} Wp)</td>
                <td class="num"><strong>{{ $panelCount }} Nos.</strong></td>
            </tr>
            <tr>
                <td>2</td>
                <td><strong>Solar Inverter</strong></td>
                <td>{{ $invSpec }} (IP65, Wi-Fi Monitoring)</td>
                <td class="num"><strong>{{ $invQty }} No{{ $invQty > 1 ? 's' : '' }}.</strong></td>
            </tr>
            <tr>
                <td>3</td>
                <td><strong>PV Mounting Structure</strong></td>
                <td>Hot-Dip Galvanized / Anodized Aluminum {{ $tiltAngle }}° Tilt Racking (140 km/h Wind Rated)</td>
                <td class="num"><strong>{{ $panelCount }} Sets</strong></td>
            </tr>
            <tr>
                <td>4</td>
                <td><strong>DC Solar Cabling</strong></td>
                <td>6 mm² TUV-Certified XLPO UV-Resistant PV1-F Copper Cable + MC4 Connectors</td>
                <td class="num"><strong>{{ $dcCableMeters }} m</strong></td>
            </tr>
            <tr>
                <td>5</td>
                <td><strong>AC/DC Protection &amp; Earthing</strong></td>
                <td>IP65 DB with Type-II SPD, DC Isolators, AC Breaker &amp; 3× Copper Earthing Pits (&lt;2 Ω)</td>
                <td class="num"><strong>1 Lot</strong></td>
            </tr>
            <tr>
                <td>6</td>
                <td><strong>Net Metering &amp; Commissioning</strong></td>
                <td>Bi-Directional Green Meter Documentation, Testing &amp; Grid Synchronization</td>
                <td class="num"><strong>1 Job</strong></td>
            </tr>
        </tbody>
    </table>

    @if (!empty($survey['monthly_bars']) && is_array($survey['monthly_bars']))
        <div class="section-title">
            <span>12-Month Expected Energy Yield (kWh)</span>
            <span style="font-weight: 500; color: #64748b;">Seasonal Climatology Profile</span>
        </div>
        <div class="month-strip">
            @foreach ($survey['monthly_bars'] as $bar)
                <div class="m-cell">
                    <strong>{{ substr($bar['fullMonth'] ?? '', 0, 3) }}</strong>
                    <span>{{ number_format((int) ($bar['kwh'] ?? 0)) }}</span>
                </div>
            @endforeach
        </div>
    @endif

    <div class="footer">
        <span>Prepared via SolarVision CAD &bull; Elite Vision Software &amp; Energy Engineering</span>
        <span>Indicative engineering &amp; financial estimate subject to site structural &amp; feeder inspection.</span>
    </div>
</div>
</body>
</html>

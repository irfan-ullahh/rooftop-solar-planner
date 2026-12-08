import {
    area,
    bbox,
    bearing,
    booleanIntersects,
    booleanWithin,
    buffer,
    centerOfMass,
    distance,
    point,
    polygon,
    transformRotate,
} from './turf';
import { MAX_RENDERED_PANELS } from './constants';

export const toTurfRing = (points) => {
    const ring = points.map((p) => [p.lng, p.lat]);
    if (ring.length > 0) {
        const first = ring[0];
        const last = ring[ring.length - 1];
        if (first[0] !== last[0] || first[1] !== last[1]) {
            ring.push([...first]);
        }
    }
    return ring;
};

export const computePolygonArea = (points) => {
    if (!points || points.length < 3) return 0;
    try {
        return area(polygon([toTurfRing(points)]));
    } catch {
        return 0;
    }
};

export const computePrimaryAzimuth = (points) => {
    if (!points || points.length < 3) return 180;
    let maxLen = -1;
    let edgeBearing = 90;

    for (let i = 0; i < points.length; i++) {
        const a = points[i];
        const b = points[(i + 1) % points.length];
        const from = point([a.lng, a.lat]);
        const to = point([b.lng, b.lat]);
        const len = distance(from, to, { units: 'meters' });
        if (len > maxLen) {
            maxLen = len;
            edgeBearing = bearing(from, to);
        }
    }

    const n1 = ((edgeBearing + 90) % 360 + 360) % 360;
    const n2 = ((edgeBearing - 90) % 360 + 360) % 360;
    const distSouth1 = Math.abs(((n1 - 180 + 540) % 360) - 180);
    const distSouth2 = Math.abs(((n2 - 180 + 540) % 360) - 180);
    return Math.round(distSouth1 <= distSouth2 ? n1 : n2);
};

/**
 * Packs 585 W panel rectangles inside a roof polygon, honouring the edge
 * setback, orientation and winter-solstice row pitch from the README.
 */
export const generatePanelLayout = (roofVertices, obstacles, setbackPct, orientation, azimuthDeg, tiltAngle = 18) => {
    if (!roofVertices || roofVertices.length < 3) {
        return { panels: [], setbackRing: [], rowPitchM: 0, clearGapM: 0 };
    }

    try {
        const roofPoly = polygon([toTurfRing(roofVertices)]);
        const center = centerOfMass(roofPoly);
        const pivot = center.geometry.coordinates;

        const setbackMeters = 0.2 + (Number(setbackPct) / 35) * 1.4;
        let usablePoly = buffer(roofPoly, -setbackMeters, { units: 'meters' });
        if (!usablePoly || !usablePoly.geometry) {
            usablePoly = roofPoly;
        }

        let setbackRing = [];
        if (usablePoly.geometry.type === 'Polygon') {
            setbackRing = usablePoly.geometry.coordinates[0].map(([lng, lat]) => ({ lat, lng }));
        } else if (usablePoly.geometry.type === 'MultiPolygon') {
            setbackRing = usablePoly.geometry.coordinates[0][0].map(([lng, lat]) => ({ lat, lng }));
        }

        const rotationAngle = -(azimuthDeg - 180);
        const rotatedUsable = transformRotate(usablePoly, rotationAngle, { pivot });
        const rotatedObstacles = obstacles
            .filter((o) => o.vertices && o.vertices.length >= 3)
            .map((o) => transformRotate(polygon([toTurfRing(o.vertices)]), rotationAngle, { pivot }));

        const [minLng, minLat, maxLng, maxLat] = bbox(rotatedUsable);
        const metersPerDegLat = 111320;
        const metersPerDegLng = 111320 * Math.cos((pivot[1] * Math.PI) / 180);

        const modW = orientation === 'portrait' ? 1.13 : 2.28;
        const modH = orientation === 'portrait' ? 2.28 : 1.13;

        // Winter solstice solar-noon elevation & self-shading pitch.
        const siteLat = pivot[1];
        const winterNoonDeg = Math.max(15, 90 - Math.abs(siteLat + 23.44));
        const sunElevRad = (winterNoonDeg * Math.PI) / 180;
        const tiltRad = ((Number(tiltAngle) || 18) * Math.PI) / 180;

        const projectedDepth = modH * Math.cos(tiltRad);
        const shadowPitch = projectedDepth + (modH * Math.sin(tiltRad)) / Math.tan(sunElevRad);
        const rowStepM = Math.max(projectedDepth + 0.35, shadowPitch);
        const colStepM = modW + 0.04;

        const dLngMod = modW / metersPerDegLng;
        const dLatMod = projectedDepth / metersPerDegLat;
        const dLngStep = colStepM / metersPerDegLng;
        const dLatStep = rowStepM / metersPerDegLat;

        const panels = [];
        let rowIdx = 0;

        for (let lat = minLat; lat + dLatMod <= maxLat; lat += dLatStep) {
            let colIdx = 0;
            for (let lng = minLng; lng + dLngMod <= maxLng; lng += dLngStep) {
                if (panels.length >= MAX_RENDERED_PANELS) break;

                const cellPoly = polygon([[
                    [lng, lat],
                    [lng + dLngMod, lat],
                    [lng + dLngMod, lat + dLatMod],
                    [lng, lat + dLatMod],
                    [lng, lat],
                ]]);

                if (!booleanWithin(cellPoly, rotatedUsable)) {
                    colIdx++;
                    continue;
                }

                const hitsObstacle = rotatedObstacles.some((obsPoly) =>
                    booleanIntersects(cellPoly, obsPoly)
                );
                if (hitsObstacle) {
                    colIdx++;
                    continue;
                }

                const unrotatedCell = transformRotate(cellPoly, -rotationAngle, { pivot });
                const corners = unrotatedCell.geometry.coordinates[0]
                    .slice(0, 4)
                    .map(([pLng, pLat]) => ({ lat: pLat, lng: pLng }));

                let minP_Lat = Infinity;
                let maxP_Lat = -Infinity;
                let minP_Lng = Infinity;
                let maxP_Lng = -Infinity;
                for (const c of corners) {
                    if (c.lat < minP_Lat) minP_Lat = c.lat;
                    if (c.lat > maxP_Lat) maxP_Lat = c.lat;
                    if (c.lng < minP_Lng) minP_Lng = c.lng;
                    if (c.lng > maxP_Lng) maxP_Lng = c.lng;
                }

                panels.push({
                    id: `p-${rowIdx}-${colIdx}`,
                    corners,
                    bbox: { minLat: minP_Lat, maxLat: maxP_Lat, minLng: minP_Lng, maxLng: maxP_Lng },
                });
                colIdx++;
            }
            rowIdx++;
            if (panels.length >= MAX_RENDERED_PANELS) break;
        }

        return {
            panels,
            setbackRing,
            rowPitchM: Number(rowStepM.toFixed(2)),
            clearGapM: Number((rowStepM - projectedDepth).toFixed(2)),
        };
    } catch {
        return { panels: [], setbackRing: [], rowPitchM: 0, clearGapM: 0 };
    }
};

export const haversineKm = (lat1, lon1, lat2, lon2) => {
    const toRad = (deg) => (deg * Math.PI) / 180;
    const dLat = toRad(lat2 - lat1);
    const dLon = toRad(lon2 - lon1);
    const a =
        Math.sin(dLat / 2) ** 2 +
        Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;
    return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
};

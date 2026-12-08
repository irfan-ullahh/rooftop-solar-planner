# Elite Vision — Peshawar Rooftop Solar & Microgrid Planner

> **Supabase Builder Day · Peshawar · December 2026**
> Draw a roof on satellite imagery → pack 585 W panels with real shading math → audit it with an Edge Function → share the design live → export a signed engineering PDF.

Elite Vision is a full-bleed satellite roof planner for Pakistan's 60 Rs/kWh tariff reality. Every roof is stored as a real PostGIS `geography(Polygon, 4326)`, every neighbourhood is a `ST_DWithin` radius query, every co-design room runs on Supabase Realtime, and every proposal PDF lives in a **private** Supabase Storage bucket behind signed URLs.

---

## Why it wins

| Judging criterion | What this build demonstrates |
| --- | --- |
| **Real PostGIS usage** | `geography(Polygon, 4326)` boundary + GIST index + `ST_DWithin` nearest-roof RPC (not client-side distance loops) |
| **All Supabase primitives** | Postgres, Auth, Realtime (Presence **and** Broadcast), Storage, Edge Functions, RLS — used together, not as isolated demos |
| **Peshawar-specific engineering** | 1,779 kWh/kWp/yr yield, Rs 60/kWh tariff, Rs 85,000/kW capex, 585 W N-type modules, winter-solstice row pitch |
| **Production hygiene** | Form Requests, API Resources, ownership checks, typed services, cached irradiance, lazy-loaded PDF/QR chunks |
| **Stage-ready UX** | 56 px command bar, glass drawer with Overview / Engineering / Grid tabs, live peer cursors, QR sharing, one-click PDF |

---

## Supabase feature map

### 1. PostGIS spatial engine

- Migration: `database/migrations/2026_12_08_000000_upgrade_solar_projects_for_supabase_native.php`
- `solar_projects.boundary geography(Polygon, 4326)` is derived from the editable `roof_polygon` JSON by a database trigger, so Laravel, Realtime and raw SQL writes can never drift apart.
- A second trigger keeps the legacy `location geography(Point, 4326)` centroid in sync.
- GIST indexes: `solar_projects_boundary_gix` and `solar_projects_location_gix`.
- RPC: `get_nearby_solar_roofs(lng, lat, radius_meters, exclude_id)` returns ranked neighbours, boundary GeoJSON, centroid and true geodesic distance via `ST_DWithin` / `ST_Distance`.
- Laravel wrapper: `app/Services/Solar/NearbyRoofQuery.php` → `GET /api/projects/nearby`.
- UI: the **Grid** drawer tab and emerald microgrid layer around the 500 m radius.

### 2. Supabase Auth

- Browser OAuth via `@supabase/supabase-js` (`Google`, `GitHub`, `Azure`).
- `POST /api/auth/supabase` validates the Supabase JWT and mirrors the user into the Laravel session (`SupabaseAuthController`).
- Saved surveys are scoped per user through `SolarProject::ownedBy()` and protected with `auth:sanctum`.

### 3. Supabase Realtime — Presence + Broadcast

- `resources/js/realtime.js` wraps one channel per room: `design-room:{ROOM_CODE}`.
- **Presence** tracks who is online (name, user id, join time). The top-bar pill and share modal show the live peer count.
- **Broadcast** streams `roof_sync` events (polygon, obstacle cutouts, muted panels, capacity) and throttled `cursor` events (≈90 ms).
- Late joiners send `request_sync`; the first peer answers with the current roof state.
- Rooms are created with `POST /api/sessions` (`DesignSessionController`), giving a 6-character room code and a `?room=CODE` link. `GET /api/sessions/{code}` restores the latest saved project for that room.
- Both `solar_projects` and `design_sessions` are added to the `supabase_realtime` publication.

### 4. Supabase Storage — private proposals

- Private bucket `proposals` (`public = false`, 10 MB limit, `application/pdf` only).
- The client builds a multi-page engineering PDF with **jsPDF** (`resources/js/proposal-pdf.js`), uploads it to `proposals/{user-or-guest}/{timestamp}-{slug}.pdf`, then requests a 7-day signed URL.
- The signed URL opens in a new tab; the storage path is persisted back to `solar_projects.pdf_storage_path` through `PATCH /api/projects/{id}`.
- Storage policies allow anon + authenticated insert/update/select on this bucket so the demo works before sign-in; swap the insert policy for `auth.uid()`-scoped checks in production.

### 5. Supabase Edge Function — AI solar audit

- Source: `supabase/functions/solar-audit/index.ts` (Deno).
- Input: `system_kw`, `usable_area_m2`, `orientation`, `tilt_angle`, `panel_count`, `city`.
- Output: approval status, inverter sizing (1.15 DC/AC ratio, 50 kW blocks), DC/AC ratio, PESCO net-metering eligibility, structural note, optimal tilt, CO₂ avoided, confidence and warnings.
- The UI calls `supabase.functions.invoke('solar-audit')` and automatically falls back to the identical deterministic model in `resources/js/solar/audit.js` if the function is not deployed — the demo never dead-ends.
- The result is stored in `solar_projects.ai_audit_summary` (jsonb) and printed in the PDF.

Deploy:

```bash
supabase link --project-ref YOUR_PROJECT_REF
supabase functions deploy solar-audit
```

`supabase/config.toml` already marks `solar-audit` as public (`verify_jwt = false`), so no extra flags are needed.

### 6. Postgres schema, RLS & seed data

- `solar_projects` is the evolved production table (the blueprint's `roof_designs` concept) with session linkage, engineering fields, `ai_audit_summary`, `pdf_storage_path`, `boundary`, `location` and GeoJSON.
- `design_sessions` holds co-design rooms.
- RLS is enabled on both tables: public read (neighbourhood layer + room links), authenticated insert/update/delete restricted to the owner via `auth.uid()`.
- `SolarProjectSeeder` inserts three realistic Peshawar demo roofs near University Town / UET so the 500 m grid is populated on first load.

---

## Engineering model

| Constant | Value |
| --- | --- |
| Module | 585 W N-type mono, 2.28 m × 1.13 m (2.58 m²) |
| Layout footprint | 0.1 m edge setback + 1.1 m row gap → 4.12 m² / panel |
| Peshawar yield | 1,779 kWh/kWp/yr (148.25 kWh/kWp/month) |
| Tariff | Rs 60/kWh import (NEPRA split-tariff supports an export rate too) |
| Capex | Rs 85,000/kW turnkey |
| CO₂ factor | 0.00053 t/kWh |

Panel packing (`resources/js/solar/geometry.js`) rotates the roof into the array frame, buffers the setback, computes the winter-solstice shadow pitch from the site latitude, then packs modules with `booleanWithin` / `booleanIntersects` so obstacles (water tanks, AC units) and edge clearances are respected. Rendering is culled to the viewport and capped at 5,000 panels.

Financials include 0.55%/yr degradation, 1% annual O&M, a year-13 inverter reserve, 25-year net savings and LCOE.

---

## Design system

Soft Obsidian `#09090b` canvas, smoked-glass cards, **brand navy** `#1A467B` for primary actions and savings, **brand red** `#D1343E` for collaboration and live accents, and warm sand `#fde68a` for capacity/yield. Solid fills use the exact logo colors; lighter tints of the same hues keep text, icons and map lines readable on the dark canvas. Tokens live in `resources/css/app.css` and include the full Builder Day blueprint aliases.

UI:

- 56 px top command bar: brand, Peshawar badge, `⌘K` search, PostGIS pill, live co-design pill, **Run AI Audit**.
- Floating left tool dock: select, pan, draw, edit vertices, erase/obstacle, undo, delete, measure.
- Full-bleed satellite / Esri / dark-grid / irradiance canvas with cyan roof and emerald 500 m neighbours.
- 400 px glass drawer with **Overview / Engineering / Grid** tabs.
- Bottom actions: **Export Engineering PDF** and **Share Live Session** (QR + copy link + peer list).
- Live collaborator cursors rendered as pulsing cyan markers with names.

---

## Stack

- Laravel 13 · PHP 8.3 · Vite 8 · Tailwind CSS 4
- Alpine.js 3 · Leaflet 1.9 · Turf.js 7 (only the modules used)
- `@supabase/supabase-js` 2 · jsPDF 4 (lazy-loaded) · `qrcode` (lazy-loaded)
- Supabase Postgres + PostGIS, Auth, Realtime, Storage, Edge Functions

## Local setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Configure `.env` with your Supabase project:

```dotenv
SUPABASE_URL=https://YOUR_PROJECT_REF.supabase.co
SUPABASE_ANON_KEY=...
VITE_SUPABASE_URL="${SUPABASE_URL}"
VITE_SUPABASE_ANON_KEY="${SUPABASE_ANON_KEY}"

# Supabase pooler Postgres
DB_CONNECTION=pgsql
DB_HOST=aws-1-ap-northeast-2.pooler.supabase.com
DB_PORT=6543
DB_DATABASE=postgres
DB_USERNAME=postgres.YOUR_PROJECT_REF
DB_PASSWORD=...
```

Then:

```bash
php artisan migrate --seed
npm run build
php artisan serve
```

Open `http://127.0.0.1:8000`, press **D**, and click roof corners on the satellite map.

## API surface

| Method | Route | Purpose |
| --- | --- | --- |
| `GET` | `/api/projects` | Paginated saved surveys |
| `POST` | `/api/projects` | Create survey (Sanctum) |
| `PATCH` | `/api/projects/{id}` | Partial update, incl. PDF path / AI audit (Sanctum) |
| `DELETE` | `/api/projects/{id}` | Owner-only delete |
| `GET` | `/api/projects/nearby` | PostGIS 500 m neighbours |
| `POST` | `/api/sessions` | Create a Realtime co-design room |
| `GET` | `/api/sessions/{code}` | Restore a room + latest project |
| `GET` | `/api/irradiance` | NASA POWER GHI, 30-day server cache |
| `POST` | `/api/auth/supabase` | Validate Supabase JWT → Laravel session |

## Demo script (90 seconds)

1. Search **University Town, Peshawar** and drop into satellite view.
2. Press **D**, outline a commercial roof — panels pack instantly with visible row pitch.
3. Toggle **Landscape** and watch capacity, savings, payback and the 12-month chart recompute.
4. Click **Grid**: the PostGIS 500 m neighbourhood and community kWp pool appear.
5. Click **Run AI Audit** → Edge Function returns inverter sizing and PESCO net-metering status.
6. Click **Export Engineering PDF** → private Storage upload → signed URL opens.
7. Click **Share Live Session** → scan the QR in a second tab → move the mouse and toggle panels: presence, cursors and roof edits sync live.

## Repository notes

- `supabase/functions/solar-audit/index.ts` is the deployable Edge Function; the browser fallback mirrors it exactly.
- The blueprint's `roof_designs` table is implemented as the existing `solar_projects` table so saved surveys, auth and the neighbourhood layer share one source of truth.
- Temporary debug scripts are not committed; generated build assets live in `public/build` (git-ignored).

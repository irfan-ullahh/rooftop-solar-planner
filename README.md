<div align="center">

<img src="public/images/elite-vision.webp" width="88" alt="Elite Vision logo" />

# Elite Vision — Rooftop Solar Planner

**Draw a roof on satellite imagery. Pack it with 585 W panels. Audit it with Supabase. Share the design live.**

[![CI](https://github.com/irfan-ullahh/rooftop-solar-planner/actions/workflows/ci.yml/badge.svg)](https://github.com/irfan-ullahh/rooftop-solar-planner/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/github/license/irfan-ullahh/rooftop-solar-planner?style=flat-square&color=1A467B)](LICENSE)
[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white&style=flat-square)](https://www.php.net)
[![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white&style=flat-square)](https://laravel.com)
[![Supabase](https://img.shields.io/badge/Supabase-Postgres%20%2B%20PostGIS-3ECF8E?logo=supabase&logoColor=white&style=flat-square)](https://supabase.com)
[![Tailwind CSS 4](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white&style=flat-square)](https://tailwindcss.com)
[![PRs welcome](https://img.shields.io/badge/PRs-welcome-D1343E?style=flat-square)](CONTRIBUTING.md)

[Overview](#overview) · [Features](#feature-tour) · [Architecture](#architecture) · [Quickstart](#quickstart) · [API](#api-reference) · [Demo](#90-second-demo)

</div>

![Elite Vision running a 648-panel layout on a commercial roof in University Town, Peshawar](docs/screenshots/overview.webp)

<p align="center"><sub>A real survey: 648 panels · 379.1 kWp · PostGIS neighbours · AI audit · signed PDF — all from one satellite canvas.</sub></p>

---

## Overview

Rooftop solar in Pakistan is sold on a napkin sketch and an optimistic WhatsApp quote. **Elite Vision turns that into a bankable, geospatial engineering survey** — in the browser, in minutes.

Outline a roof on satellite imagery and the planner:

- computes true geodesic area and usable setback with **PostGIS**,
- rotates the roof into the array frame and packs **585 W N-type modules** with real row pitch,
- applies Peshawar-specific yield, tariff, capex and CO₂ factors,
- runs a deterministic engineering audit through a **Supabase Edge Function**,
- saves the survey as a real `geography(Polygon, 4326)` with **RLS**,
- finds every neighbouring roof within 500 m using `ST_DWithin`,
- opens a **Realtime** co-design room with presence, peer cursors and live roof sync,
- exports a multi-page engineering proposal to **private Supabase Storage** behind a 7-day signed URL.

Built for **Supabase Builder Day · Peshawar · December 2026**, and designed to keep working on a venue Wi-Fi connection: every network call has a local fallback.

---

## Feature tour

### Satellite survey canvas
Full-bleed Leaflet map with Google, Esri, dark-grid and irradiance basemaps. Draw, edit vertices, cut out obstacles (water tanks, AC units), mute individual panels, undo/redo and measure. The layout is culled to the viewport and capped at 5,000 panels for 60 fps interaction.

### Engineering that survives review
The array frame, setback buffer, winter-solstice row pitch, string configuration, cold-temperature Voc, DC/AC ratio, 25-year degradation, O&M and LCOE are computed in `resources/js/solar/` — not hidden inside a chart library.

### PostGIS neighbourhood microgrid
Every saved roof is a polygon, not a point. The **Grid** tab calls a Postgres RPC that returns the 500 m neighbours, their true distance, boundary GeoJSON and the aggregated community kWp pool.

### AI solar audit
`supabase/functions/solar-audit` (Deno) returns approval status, inverter sizing, PESCO net-metering eligibility, structural notes, optimal tilt, CO₂ avoided, confidence and warnings. If the function is not deployed, the identical deterministic model runs in the browser so the demo never dead-ends.

### Co-design in real time
One Realtime channel per room (`design-room:{CODE}`). Presence tracks who is online; Broadcast streams roof edits and throttled cursor positions; late joiners request the current state and the first peer answers. A QR code opens the same room on a phone.

### Signed engineering PDF
**jsPDF** builds a branded proposal, uploads it to the private `proposals` bucket, then returns a 7-day signed URL. Nothing is public, and the path is persisted back to the survey record.

---

## Architecture

```mermaid
flowchart LR
    subgraph Browser["Browser · Alpine.js"]
        UI["Satellite canvas<br/>Leaflet + Turf"]
        GEO["Geometry &<br/>engineering model"]
        PDF["Proposal builder<br/>jsPDF (lazy)"]
        RT["Realtime client<br/>Presence + Broadcast"]
    end

    subgraph Laravel["Laravel API"]
        API["REST controllers<br/>Form Requests + Resources"]
        IRR["NASA POWER proxy<br/>30-day cache"]
        AUTH["Supabase JWT →<br/>Laravel session"]
    end

    subgraph Supabase["Supabase"]
        PG[("Postgres + PostGIS<br/>boundary triggers · GIST · RPC")]
        REALTIME["Realtime<br/>design-room:{CODE}"]
        STORAGE[("Private Storage<br/>proposals/*.pdf")]
        EDGE["Edge Function<br/>solar-audit (Deno)"]
    end

    UI --> API
    GEO --> UI
    API --> PG
    API --> IRR
    UI --> AUTH
    RT --> REALTIME
    PDF --> STORAGE
    UI --> EDGE
    PG -. "RLS policies" .- API
```

**Request flow**

1. The browser talks to Laravel for surveys, irradiance and Supabase session sync.
2. Laravel reads and writes `solar_projects` directly in Supabase Postgres.
3. Postgres triggers derive `boundary geography(Polygon, 4326)` and `location geography(Point, 4326)` from the editable `roof_polygon` JSON, so Laravel, Realtime and raw SQL can never disagree.
4. Realtime, Storage and Edge Functions are called directly from the browser with the public anon key — protected by RLS and private buckets, never by a service-role key.

---

## Supabase feature map

| Primitive | Where | What it does |
| --- | --- | --- |
| **Postgres** | `solar_projects`, `design_sessions` | One source of truth for surveys, rooms, audits and PDF paths. |
| **PostGIS** | `2026_12_08_000000_upgrade_solar_projects_for_supabase_native.php` | `geography(Polygon, 4326)` boundary, GIST indexes, JSON→geometry triggers, `ST_DWithin` RPC. |
| **Row Level Security** | Same migration | Public read for the neighbourhood layer; authenticated writes restricted to the owner via `auth.uid()`. |
| **Auth** | `SupabaseAuthController` + `resources/js/supabase.js` | Google, GitHub and Microsoft OAuth; the Supabase JWT is validated server-side and mirrored into a Laravel session. |
| **Realtime Presence** | `resources/js/realtime.js` | Online peers, names and join times for each room; drives the live pill and share modal. |
| **Realtime Broadcast** | `resources/js/realtime.js` | `roof_sync`, `cursor` and `request_sync` events with ~90 ms cursor throttling. |
| **Storage** | `proposal-pdf.js` | Private `proposals` bucket (10 MB, `application/pdf` only) with 7-day signed URLs. |
| **Edge Functions** | `supabase/functions/solar-audit/index.ts` | Deno audit engine, deployed with `verify_jwt = false` via `supabase/config.toml`. |

### How the spatial layer works

1. The user draws `roof_polygon` as a JSON array of `{lat, lng}` vertices.
2. A `BEFORE INSERT OR UPDATE` trigger builds a closed PostGIS ring and writes `boundary`.
3. A second trigger keeps the legacy `location` centroid in sync.
4. `get_nearby_solar_roofs(lng, lat, radius, exclude_id)` filters with `ST_DWithin`, orders by `ST_Distance`, and returns the boundary GeoJSON plus centroid.
5. Laravel wraps the RPC in `App\Services\Solar\NearbyRoofQuery` and exposes `GET /api/projects/nearby`.

---

## Engineering model

| Constant | Value |
| --- | --- |
| Module | 585 W N-type mono · 2.28 m × 1.13 m (2.58 m²) |
| Effective layout footprint | 0.1 m edge setback + 1.1 m row gap → **4.12 m² / panel** |
| Peshawar yield | **1,779 kWh/kWp/yr** (148.25 kWh/kWp/month) |
| Import tariff | **Rs 60/kWh** (NEPRA split-tariff supports an editable export rate) |
| Turnkey capex | **Rs 85,000/kW** |
| Grid CO₂ factor | **0.00053 t/kWh** |
| Financial model | 0.55 %/yr degradation · 1 % O&M · year-13 inverter reserve · 25-year net savings · LCOE |

The winter-solstice row pitch is derived from the site latitude and panel tilt, so the layout reflects the worst shading day rather than a fixed spacing guess. All constants live in `resources/js/solar/constants.js`.

> These are planning estimates. A stamped structural and electrical review is still required before installation.

---

## Tech stack

| Layer | Choice |
| --- | --- |
| Application | Laravel 13 · PHP 8.3 |
| Front end | Alpine.js 3 · Leaflet 1.9 · Turf.js 7 (curated modules only) |
| Styling | Tailwind CSS 4 · custom design tokens |
| Build | Vite 8 · Node 24 |
| Data & platform | Supabase Postgres + PostGIS · Auth · Realtime · Storage · Edge Functions |
| Documents | jsPDF 4 (lazy-loaded) · `qrcode` (lazy-loaded) |
| External data | NASA POWER climatology GHI (server-cached for 30 days) |

---

## Quickstart

### Prerequisites

- PHP **8.3+** with `pdo_pgsql`, `mbstring` and `openssl`
- Composer **2.x**
- Node.js **22.12+** (Node 24 recommended)
- A Supabase project with PostGIS enabled (enabled by the migration)
- Optional: Supabase CLI for deploying the audit function

### 1. Clone and install

```bash
git clone https://github.com/irfan-ullahh/rooftop-solar-planner.git
cd rooftop-solar-planner

composer install
npm install

cp .env.example .env
php artisan key:generate
```

On Windows PowerShell, use `Copy-Item .env.example .env` instead of `cp`.

### 2. Connect Supabase

Create a project at [supabase.com/dashboard](https://supabase.com/dashboard), then add the URL and anon key to `.env`:

```dotenv
SUPABASE_URL=https://YOUR_PROJECT_REF.supabase.co
SUPABASE_ANON_KEY=YOUR_SUPABASE_ANON_KEY
VITE_SUPABASE_URL="${SUPABASE_URL}"
VITE_SUPABASE_ANON_KEY="${SUPABASE_ANON_KEY}"
```

Point Laravel at the Supabase Postgres connection (use the **session pooler** for migrations):

```dotenv
DB_CONNECTION=pgsql
DB_HOST=aws-1-ap-northeast-2.pooler.supabase.com
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=postgres.YOUR_PROJECT_REF
DB_PASSWORD=YOUR_DATABASE_PASSWORD
```

### 3. Run the schema and seed demo roofs

```bash
php artisan migrate --seed
```

The migration enables PostGIS, creates `design_sessions`, extends `solar_projects`, installs the triggers, RLS policies, realtime publication and the private `proposals` bucket. The seeder adds three realistic Peshawar roofs so the 500 m microgrid is populated immediately.

### 4. Deploy the audit Edge Function (optional but recommended)

```bash
npm install -g supabase
supabase login
supabase link --project-ref YOUR_PROJECT_REF
supabase functions deploy solar-audit
```

`supabase/config.toml` already sets `verify_jwt = false` for this function. Without a deployment, the app automatically falls back to the identical browser audit engine.

### 5. Build and run

```bash
npm run build
php artisan serve
```

Open **http://127.0.0.1:8000**, press **D** and click the roof corners on the satellite map.

For development with hot reload:

```bash
composer dev
```

---

## Environment variables

| Variable | Required | Purpose |
| --- | --- | --- |
| `APP_KEY` | Yes | Laravel encryption key (`php artisan key:generate`). |
| `APP_URL` | Yes | Base URL used by Laravel. |
| `SUPABASE_URL` | Yes | Supabase project URL (server side). |
| `SUPABASE_ANON_KEY` | Yes | Public anon key used to validate Supabase sessions server side. |
| `VITE_SUPABASE_URL` | Yes | Supabase URL exposed to the browser. |
| `VITE_SUPABASE_ANON_KEY` | Yes | Public anon key exposed to the browser (safe by design; RLS enforces access). |
| `DB_CONNECTION` | Yes | `pgsql` for Supabase. |
| `DB_HOST` / `DB_PORT` | Yes | Supabase pooler host and port. |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | Yes | Postgres credentials. |

> Never commit `.env`, and never ship a Supabase **service-role** key to the browser. This project only uses the anon key.

---

## API reference

| Method | Route | Auth | Purpose |
| --- | --- | --- | --- |
| `GET` | `/api/projects` | Public | Paginated saved surveys. |
| `GET` | `/api/projects/nearby` | Public | PostGIS neighbours within a radius. |
| `POST` | `/api/projects` | Sanctum | Create a survey. |
| `PATCH` | `/api/projects/{id}` | Sanctum | Update a survey, audit summary or PDF path. |
| `DELETE` | `/api/projects/{id}` | Sanctum | Owner-only delete. |
| `POST` | `/api/sessions` | Public (throttled) | Create a Realtime co-design room. |
| `GET` | `/api/sessions/{code}` | Public | Restore a room and its latest survey. |
| `GET` | `/api/irradiance` | Public | NASA POWER GHI, cached for 30 days. |
| `POST` | `/api/auth/supabase` | Public | Validate a Supabase JWT and start a Laravel session. |
| `GET` | `/api/auth/me` | Session | Current user. |
| `POST` | `/api/auth/logout` | Session | End the session. |
| `POST` | `/proposal/print` | Public | Server-rendered printable proposal. |

Validation lives in `app/Http/Requests`, serialization in `app/Http/Resources`, and spatial queries in `app/Services/Solar/NearbyRoofQuery.php`.

### Realtime protocol

| Event | Direction | Payload |
| --- | --- | --- |
| `presence` | Presence | `{ name, userId, joinedAt }` |
| `roof_sync` | Broadcast | `{ roof_polygon, obstacles, disabled_panels, system_kw, panel_count }` |
| `cursor` | Broadcast | `{ lat, lng, name }` (throttled ≈90 ms) |
| `request_sync` | Broadcast | Empty ping from a late joiner; first peer replies with `roof_sync`. |

---

## Project structure

```text
app/
├── Http/Controllers/Api/        # Projects, sessions, irradiance, Supabase auth
├── Http/Requests/               # Typed validation
├── Http/Resources/              # API serialization
├── Models/                      # SolarProject, DesignSession, User
└── Services/Solar/              # PostGIS RPC wrapper

database/
├── migrations/                  # PostGIS schema, triggers, RLS, realtime, storage
└── seeders/                     # Three Peshawar demo roofs

resources/
├── css/app.css                  # Design tokens, glass UI, Leaflet overrides
├── js/
│   ├── elite-vision.js          # Alpine planner component
│   ├── realtime.js              # Presence + Broadcast wrapper
│   ├── proposal-pdf.js          # jsPDF proposal + signed upload
│   └── solar/                   # Constants, geometry, audit, formatting, Turf
└── views/solar/                 # Planner, proposal, print view

supabase/
├── config.toml                  # Deploy configuration
└── functions/solar-audit/       # Deno audit engine

docs/screenshots/                # README imagery
```

---

## Quality gates

```bash
php vendor/bin/pint --test      # PHP style
php artisan test                # PHPUnit
npm run build                   # Production assets
```

GitHub Actions runs the same three checks on every push and pull request. The suite uses SQLite in memory, so tests never touch a real Supabase project.

---

## Design system

Soft Obsidian canvas with the Elite Vision logo palette:

| Token | Hex | Use |
| --- | --- | --- |
| Canvas | `#09090b` | Full-bleed map background and glass surfaces |
| Primary | `#1A467B` | Primary actions, panels, chart bars |
| Primary tint | `#6AA6E0` | Text, icon strokes and map lines on dark |
| Secondary | `#D1343E` | Live collaboration, PostGIS and sharing accents |
| Secondary tint | `#F06A72` | Readable red text and peer cursors |
| Warm sand | `#fde68a` | Capacity and yield highlights |

Solid fills use the exact logo colours; lighter tints of the same hue keep small text WCAG-readable on the dark canvas. All tokens live in `resources/css/app.css`.

---

## 90-second demo

1. Search **University Town, Peshawar** and switch to satellite.
2. Press **D**, outline a commercial roof — panels pack instantly with visible row pitch.
3. Toggle **Landscape** and watch capacity, savings, payback and the 12-month yield chart recompute.
4. Open **Grid**: the PostGIS 500 m neighbourhood, neighbour list and community kWp pool appear.
5. Click **Run AI Audit** → the Edge Function returns inverter sizing and PESCO net-metering status.
6. Click **Export Engineering PDF** → private Storage upload → signed URL opens.
7. Click **Share Live Session** → scan the QR in another tab → move the mouse: presence, cursors and roof edits sync live.

---

## Roadmap

- [x] PostGIS boundaries, RPC and RLS
- [x] Realtime co-design with presence and cursors
- [x] Supabase Edge Function audit with local fallback
- [x] Private Storage proposals with signed URLs
- [ ] Utility-bill OCR to prefill tariff and consumption
- [ ] 3D roof models and LiDAR shading
- [ ] Yield profiles for Lahore, Karachi and Islamabad
- [ ] Proposal e-signature and CRM handoff
- [ ] Offline-first PWA survey mode

---

## Contributing

Contributions are welcome. Read [CONTRIBUTING.md](CONTRIBUTING.md) for the setup, branch naming, Conventional Commits and the pull-request checklist. For security issues, follow [SECURITY.md](SECURITY.md) instead of opening a public issue.

## License

Released under the [MIT License](LICENSE). © 2026 Irfan Ullah · Elite Vision.

## Acknowledgements

- [Supabase](https://supabase.com) — Postgres, PostGIS, Auth, Realtime, Storage and Edge Functions
- [NASA POWER](https://power.larc.nasa.gov) — climatology GHI data
- [Leaflet](https://leafletjs.com), [Turf.js](https://turfjs.org), [Alpine.js](https://alpinejs.dev), [Tailwind CSS](https://tailwindcss.com)
- Esri, Google and CARTO for basemap tiles
- Supabase Builder Day Peshawar, December 2026

<div align="center"><sub>Built in Peshawar for the people who keep the lights on.</sub></div>

# AGENTS.md

Guidance for AI coding agents working in this repository.

## What this project is

**Elite Vision — Rooftop Solar Planner** is a Laravel 13 application for surveying
rooftop solar systems on satellite imagery. The browser is an Alpine.js/Leaflet app;
the backend is a typed Laravel REST API; Supabase provides Postgres + PostGIS, Auth,
Realtime, private Storage and one Edge Function.

Read [README.md](README.md) for the product tour and architecture diagram.

## Commands

```bash
composer install
npm install
cp .env.example .env          # Copy-Item on Windows
php artisan key:generate
php artisan migrate --seed
npm run build                 # or: npm run dev
composer dev                  # Laravel + Vite together
php vendor/bin/pint --test    # PHP style
php artisan test              # PHPUnit (SQLite in memory)
```

On Windows use `npm.cmd` and `php vendor/bin/pint` if PowerShell blocks `npm.ps1`.

## Architecture contracts

- `solar_projects.boundary`, `location` and `geojson` are **trigger-owned**. Never write
  them from PHP or raw SQL; write `roof_polygon` and let Postgres derive the rest.
- PostGIS work belongs in SQL/RPC (`get_nearby_solar_roofs`), not PHP distance loops.
- RLS is enabled: public reads for the neighbourhood layer, owner-scoped writes via
  `auth.uid()`. Do not weaken policies to make a demo work.
- The browser only gets the Supabase **anon** key. Never expose a service-role key.
- `supabase/functions/solar-audit/index.ts` and `resources/js/solar/audit.js` must stay
  behaviourally identical; the latter is the offline fallback.
- Keep `resources/js/solar/turf.js` curated. Do not import the `@turf/turf` meta-package
  (~100 extra modules and a much larger bundle).
- Engineering constants live in `resources/js/solar/constants.js`. Do not scatter magic
  numbers through Blade or Alpine code.
- `jsPDF` and `qrcode` are intentionally dynamic imports; keep them out of first paint.

## Database

- Never edit an applied migration; add a new one.
- The migration chain enables PostGIS, creates `design_sessions`, extends
  `solar_projects`, installs triggers/RLS/realtime and creates the private `proposals`
  bucket.
- Tests use in-memory SQLite via `phpunit.xml` and must not touch a real Supabase project.

## Front-end

- Theme tokens are in `resources/css/app.css`; brand navy `#1A467B`, brand red `#D1343E`.
  Use the readable tints for text and map lines on the dark canvas.
- Use the existing CSS custom properties instead of hard-coded hex values.
- Respect the `elite-vision:` localStorage/sessionStorage key prefix.
- Accessibility: keep labels, `aria-label`s and focus styles when editing markup.

## Definition of done

1. `php vendor/bin/pint --test`
2. `php artisan test`
3. `npm run build`
4. Browser smoke test with zero console errors for UI changes.
5. Update README/CHANGELOG when behaviour or setup changes.

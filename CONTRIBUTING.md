# Contributing to Elite Vision

Thanks for helping improve the rooftop solar planner. This guide covers local setup,
conventions and the pull-request process.

## Before you start

- **Bugs and features:** open an issue using the provided forms.
- **Security issues:** do **not** open a public issue. Follow [SECURITY.md](SECURITY.md).
- **Large changes:** open a short design issue first so we can agree on the approach.

## Local setup

```bash
git clone https://github.com/irfan-ullahh/rooftop-solar-planner.git
cd rooftop-solar-planner
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm run dev
php artisan serve
```

You need a Supabase project for the full experience (PostGIS, Auth, Realtime, Storage,
Edge Functions). The planner still runs with the browser audit fallback if the Edge
Function is not deployed.

## Branch naming

Use a short, descriptive branch:

```text
feat/roof-obstacle-cutouts
fix/pdf-signed-url-expiry
docs/supabase-setup
chore/bump-leaflet
```

## Commit messages

This repository follows [Conventional Commits](https://www.conventionalcommits.org/):

```text
feat(planner): add panel muting with live recalculation
fix(api): scope nearby RPC by excluded project id
docs(readme): document Edge Function deployment
test(solar): cover row-pitch calculation
chore(deps): bump @supabase/supabase-js
```

Keep the subject imperative, under 72 characters, and explain the **why** in the body.

## Code style

- **PHP:** Laravel Pint (`php vendor/bin/pint`). CI runs `pint --test`.
- **JavaScript/CSS:** match the existing ES modules, 4-space indent and token names.
- **Blade:** keep Alpine attributes readable; extract long logic into `resources/js/solar/`.
- **Database:** never edit an applied migration. Add a new migration.
- **Comments:** explain intent, not syntax. Avoid commented-out code.

### Architecture contracts

- `boundary`, `location` and `geojson` are **trigger-owned**. Never write them from PHP or SQL.
- Writes must stay owner-scoped (`auth.uid()`); public reads are intentional for the
  neighbourhood layer.
- Never use a Supabase **service-role** key in the browser.
- `supabase/functions/solar-audit/index.ts` and `resources/js/solar/audit.js` must stay
  behaviourally identical.
- Keep `resources/js/solar/turf.js` curated. Do not import the `@turf/turf` meta-package.

## Testing

```bash
php vendor/bin/pint --test
php artisan test
npm run build
```

Tests use SQLite in memory and never touch a real Supabase project. If you add a feature
that needs PostGIS, add a focused unit test for the pure geometry/engineering function
instead of hitting the network.

## Pull requests

1. Fork the repository and create a branch from `main`.
2. Keep the change focused; separate refactors from behaviour changes.
3. Update the README or CHANGELOG when behaviour, setup or APIs change.
4. Include a screenshot or short recording for UI changes.
5. Confirm the three quality gates pass.
6. Open the PR and fill in the template.

All contributions are reviewed for correctness, accessibility, performance and security.
By contributing you agree that your work is released under the repository's MIT license.

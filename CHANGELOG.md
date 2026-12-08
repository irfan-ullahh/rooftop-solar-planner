# Changelog

All notable changes to **Elite Vision — Rooftop Solar Planner** are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- Feature tests now render Blade views without built Vite assets, so the PHP CI job
  passes on a clean checkout.
- Dependabot no longer proposes PHPUnit 13, which requires PHP 8.4 while this project
  targets PHP 8.3.
- CI uses the current major versions of `actions/checkout`, `actions/cache` and
  `actions/setup-node`, removing the Node 20 deprecation warnings.

### Planned

- Utility-bill OCR to prefill tariff and consumption.
- 3D roof models and LiDAR shading.
- Yield profiles for Lahore, Karachi and Islamabad.
- Offline-first PWA survey mode.

## [1.0.0] — 2026-12-08

Initial public release for Supabase Builder Day, Peshawar.

### Added

- Full-bleed satellite survey canvas with draw, vertex editing, obstacle cut-outs,
  panel muting, undo/redo and measurement tools.
- 585 W N-type panel packing with geodesic area, setback buffering, winter-solstice
  row pitch and string/electrical design.
- Peshawar engineering model: 1,779 kWh/kWp/yr yield, Rs 60/kWh tariff,
  Rs 85,000/kW capex, 0.00053 t/kWh CO₂ factor, 25-year LCOE.
- Supabase PostGIS schema with `geography(Polygon, 4326)` boundaries, GIST indexes,
  JSON→geometry triggers and the `get_nearby_solar_roofs` RPC.
- 500 m neighbourhood microgrid with true geodesic distance.
- Supabase Auth (Google, GitHub, Microsoft) mirrored into a Laravel session.
- Realtime co-design rooms with Presence, Broadcast, peer cursors and QR sharing.
- `solar-audit` Supabase Edge Function with an identical browser fallback.
- Private `proposals` Storage bucket with 7-day signed URLs and branded jsPDF exports.
- Laravel REST API with Form Requests, API Resources and Sanctum-protected writes.
- NASA POWER irradiance proxy with a 30-day server cache.
- Brand design system (navy `#1A467B`, red `#D1343E`) with full dark-canvas tokens.
- GitHub Actions CI, Dependabot, issue forms and pull-request template.
- MIT license, contribution guide and security policy.

[Unreleased]: https://github.com/irfan-ullahh/rooftop-solar-planner/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/irfan-ullahh/rooftop-solar-planner/releases/tag/v1.0.0

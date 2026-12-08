# Security Policy

## Supported versions

| Version | Supported |
| --- | --- |
| `1.x` | ✅ |
| `< 1.0` | ❌ |

## Reporting a vulnerability

Please **do not** open a public issue for security problems.

Email **irfanullah6395@gmail.com** with:

- a short description and impact,
- reproduction steps or a proof of concept,
- the affected route, component or migration,
- any suggested fix.

You can expect an acknowledgement within **72 hours** and a status update within
**7 days**. Please give us a reasonable window to ship a fix before public disclosure.

## Security model

- The browser only ever receives the Supabase **anon** key. Row Level Security and
  private Storage buckets enforce access.
- `solar_projects` and `design_sessions` use RLS: public read for the neighbourhood
  layer, owner-scoped writes via `auth.uid()`.
- The `proposals` bucket is private; PDFs are served through short-lived signed URLs.
- `solar-audit` is intentionally public (`verify_jwt = false`) because it only performs
  deterministic engineering math and stores nothing.
- Laravel validates Supabase JWTs server-side before creating a local session.
- Secrets (`.env`, database passwords, service-role keys) must never be committed.

## Hardening checklist for deployments

- Rotate the database password if it has ever been shared in plain text.
- Restrict the Supabase project's allowed redirect URLs to your real domains.
- Replace the demo Storage insert policy with stricter `auth.uid()`-scoped checks.
- Enable Supabase database backups and spend caps.
- Serve the application over HTTPS and set `APP_DEBUG=false`.
- Review RLS policies after any schema change.

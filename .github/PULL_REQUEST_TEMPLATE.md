# Pull request

## Summary

<!-- What changed and why? Link the issue with "Closes #123" when applicable. -->

## Type of change

- [ ] Bug fix
- [ ] New feature
- [ ] Refactor
- [ ] Documentation
- [ ] CI / tooling
- [ ] Database migration

## Verification

<!-- Paste commands, results or screenshots. -->

- [ ] `php vendor/bin/pint --test`
- [ ] `php artisan test`
- [ ] `npm run build`
- [ ] Manually verified in the browser (UI changes)
- [ ] Added/updated tests where it makes sense

## Screenshots / recordings

<!-- Required for UI changes. Drag images here. -->

## Checklist

- [ ] The change is focused and follows the existing architecture.
- [ ] No secrets, `.env` files or service-role keys are included.
- [ ] Documentation/CHANGELOG updated when behaviour or setup changed.
- [ ] Database changes are additive migrations (no edits to applied migrations).
- [ ] Edge Function and browser audit fallback remain in sync.

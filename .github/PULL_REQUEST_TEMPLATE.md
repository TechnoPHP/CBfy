## Phase / scope
Phase: <!-- e.g. 01 --> · Brief: `docs/claude-spec/phases/PHASE_XX_*.md`

## Summary


## Checklist
- [ ] Only this phase's scope (no later-phase modules)
- [ ] Migrations reversible, run + rolled back locally
- [ ] Server-side validation and authorization (not just hidden UI)
- [ ] Tenant isolation considered (no cross-tenant data, no browser-supplied tenant ids)
- [ ] No secrets, credentials or personal data in code, logs or responses
- [ ] Tests added; `composer check` and `npm run lint && npm run typecheck && npm test && npm run build` pass
- [ ] Docs and `docs/IMPLEMENTATION/PHASE_TRACKER.md` updated

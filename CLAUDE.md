## Agent skills

### Issue tracker

GitHub Issues in `Estimaj/js-crm`, via the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Domain docs

Single-context: `GLOSSARY.md` and `docs/adr/` at the repo root. See `docs/agents/domain.md`.

## Environments

Worktrees and cloud sandboxes start without `.env`, `vendor/` or `node_modules/`. Run `scripts/bootstrap.sh` first. Docker is not needed for tests. See `docs/agents/environments.md`.

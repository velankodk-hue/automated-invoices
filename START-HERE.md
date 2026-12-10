# Automated Invoices: starter pack

Unzip this into the root of the Laravel project (~/Herd/automated-invoices). It adds:

| Path | What it is |
|---|---|
| `CLAUDE.md` | Rules Claude Code reads every session |
| `.claude/` | Pint hook, code-reviewer agent, `/check` command |
| `pint.json`, `phpstan.neon`, `rector.php`, `tests/Arch/` | Quality tools config |
| `docs/` | Decisions, schema v3, spec, ingestion design, CDS findings, build prompts |
| `docs/design/` | Put the e-conomic screenshots here |
| `tests/Fixtures/cds/` | Real (anonymised) CDS samples |
| `SETUP.md` | Quality-kit details (packages are installed by the phase 0 prompt) |

Then:
1. `chmod +x .claude/hooks/pint-file.sh` and `brew install jq` (if needed)
2. Add the screenshots to `docs/design/`
3. `git add -A && git commit -m "Add starter pack"`
4. `claude` → Shift+Tab (plan mode) → paste Phase 0 from `docs/build-prompts.md`

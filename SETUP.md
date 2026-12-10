# Setup: Claude Code quality kit

Copy everything in this folder into the root of your Laravel project, then:

```bash
composer require --dev laravel/pint larastan/larastan rector/rector driftingly/rector-laravel pestphp/pest pestphp/pest-plugin-laravel
chmod +x .claude/hooks/pint-file.sh
# The hook needs jq:  macOS: brew install jq   Ubuntu: sudo apt install jq
```

Check that each tool runs once by hand:
```bash
vendor/bin/pint --test
vendor/bin/phpstan analyse
vendor/bin/rector process --dry-run
php artisan test
```

## What each file does
| File | Purpose |
|---|---|
| `CLAUDE.md` | Standards and workflow that Claude Code reads every session |
| `.claude/settings.json` + `.claude/hooks/pint-file.sh` | Auto-formats every PHP file Claude Code edits |
| `.claude/agents/code-reviewer.md` | Independent reviewer subagent ("use the code-reviewer agent") |
| `.claude/commands/check.md` | `/check` runs the full quality gate and fixes the failures |
| `pint.json` | Laravel preset (PSR-12 based) + strict types, final classes, strict comparisons |
| `phpstan.neon` | Larastan at level 8 |
| `rector.php` | Modern PHP + Laravel upgrades, dead code, type declarations |
| `tests/Arch/ArchTest.php` | Pest architecture tests that enforce the structure rules |

Commit `.claude/`, `CLAUDE.md` and the config files, so every developer gets the same rules.

## Notes
- Starting a fresh project at level 8 is easy. On existing code, start at level 5 and raise it.
- If `final_class` causes trouble with a package that mocks or extends your classes, remove that rule from `pint.json`.
- Add the same four commands to GitHub Actions so nothing merges without passing them.

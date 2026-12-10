Run the full quality gate and fix every problem it reports:

1. `vendor/bin/pint`
2. `vendor/bin/rector process`, then re-run Pint
3. `vendor/bin/phpstan analyse --memory-limit=1G`
4. `php artisan test --parallel`

Repeat until all four pass. Don't add baseline entries or ignore comments to silence errors. Report what you fixed.

#!/bin/bash
# Formats each PHP file Claude Code edits with Laravel Pint.
# Requires: jq, and Pint installed (composer require laravel/pint --dev).

FILE=$(jq -r '.tool_input.file_path // empty')

case "$FILE" in
  *.php)
    cd "$CLAUDE_PROJECT_DIR" || exit 0
    if [ -x vendor/bin/pint ]; then
      vendor/bin/pint "$FILE" >/dev/null 2>&1
    fi
    ;;
esac

exit 0

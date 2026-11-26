#!/usr/bin/env bash
# PostToolUse-Hook (Agent developer): korrigiert PSR-12 nach jedem Write/Edit einer PHP-Datei
# und meldet verbleibende Verstöße an den Agent zurück.
set -uo pipefail

file=$(jq -r '.tool_input.file_path // empty')
[[ "$file" == *.php ]] || exit 0

root="${CLAUDE_PROJECT_DIR:-$(git rev-parse --show-toplevel)}"
rel="${file#"$root"/}"
case "$rel" in
    src/*|tests/*|config/*|bin/*|public/*) ;;
    *) exit 0 ;;
esac

cd "$root" || exit 0
docker compose exec -T php vendor/bin/phpcbf -q "$rel" >/dev/null 2>&1
remaining=$(docker compose exec -T php vendor/bin/phpcs -q --report=emacs "$rel" 2>&1)
if [[ -n "$remaining" ]]; then
    echo "phpcs: Verstöße nach Auto-Fix in $rel:" >&2
    echo "$remaining" >&2
    exit 2
fi
exit 0

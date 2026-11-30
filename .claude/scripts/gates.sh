#!/usr/bin/env bash
# Quality-Gates genau einmal ausführen und mit Diff-Hash festhalten.
#   .claude/scripts/gates.sh          → Gates ausführen, Ergebnis nach var/qa/gates.txt
#   .claude/scripts/gates.sh --check  → prüfen, ob var/qa/gates.txt zum aktuellen Code passt
# Reviewer lesen nur var/qa/gates.txt und führen die Gates nicht selbst aus
# (parallele Läufe teilen var/cache und app_test → Flake-Risiko).
# composer test enthält Codeception-Acceptance: Dev-Dienst selenium muss laufen (docker compose up -d).
set -uo pipefail

cd "$(git rev-parse --show-toplevel)" || exit 1
OUT=var/qa/gates.txt

# BACKLOG/ ausgenommen: Statuswechsel dürfen den Hash nicht ungültig machen.
diff_hash() {
    {
        git diff HEAD --binary -- . ':!BACKLOG' ':!var'
        git ls-files --others --exclude-standard -z -- . ':!BACKLOG' ':!var' | xargs -0 shasum 2>/dev/null
    } | shasum | cut -d' ' -f1
}

if [[ "${1:-}" == "--check" ]]; then
    [[ -f "$OUT" ]] || { echo "FEHLT: $OUT"; exit 1; }
    recorded=$(sed -n 's/^HASH: //p' "$OUT")
    current=$(diff_hash)
    if [[ "$recorded" == "$current" ]]; then
        echo "AKTUELL: $recorded"
        exit 0
    fi
    echo "VERALTET: gates.txt=$recorded, Code=$current"
    exit 1
fi

mkdir -p var/qa
run() {
    local name=$1; shift
    local log
    log=$(docker compose exec -T php "$@" 2>&1)
    local code=$?
    if [[ $code -eq 0 ]]; then
        echo "$name: ok"
    else
        echo "$name: rot"
        FAILED=1
    fi
    printf '\n----- %s -----\n%s\n' "$name" "$(tail -n 40 <<<"$log")" >>"$OUT.log"
}

FAILED=0
: >"$OUT.log"
{
    echo "HASH: $(diff_hash)"
    echo "DATUM: $(date '+%Y-%m-%d %H:%M:%S')"
    run test composer test
    run stan composer stan
    run cs composer cs
    run audit composer audit
    run schema php bin/console doctrine:schema:validate
} >"$OUT"
cat "$OUT.log" >>"$OUT"
rm -f "$OUT.log"

cat "$OUT"
exit $FAILED

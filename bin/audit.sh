#!/usr/bin/env bash
#
# WooMonogram static audit script.
#
# Runs the same checks reviewers run by hand on every refactor PR:
#   - PHP lint on every PHP file
#   - Hook and function count parity (catches accidental hook moves)
#   - File-structure invariants (ABSPATH guards, __FILE__ usage)
#   - Location invariants (activation hooks, bootstrap)
#   - Drift checks (text domain, WCML/ACF collision key)
#   - Root file line budget (keeps the entry point readable)
#
# Usage:
#   ./bin/audit.sh
#
# Exit code: 0 on success, 1 if any check fails.
#
# When a phase legitimately changes the surface area, bump the EXPECTED_*
# constants below in the SAME commit that changes the surface. The friction
# is intentional — it forces a conscious "yes, I meant to add a hook" moment.

set -u

# ── Expected invariants (bump intentionally per phase) ─────────────────
EXPECTED_HOOKS=36
EXPECTED_FUNCTIONS=59
MAX_ROOT_LINES=150

# ── Output helpers ─────────────────────────────────────────────────────
if [ -t 1 ]; then
    C_GREEN=$'\033[32m'; C_RED=$'\033[31m'; C_DIM=$'\033[2m'; C_OFF=$'\033[0m'
else
    C_GREEN=''; C_RED=''; C_DIM=''; C_OFF=''
fi

FAILED=0
PASSED=0

pass()    { printf "  %sPASS%s  %s\n" "$C_GREEN" "$C_OFF" "$1"; PASSED=$((PASSED + 1)); }
fail()    { printf "  %sFAIL%s  %s\n" "$C_RED"   "$C_OFF" "$1"; FAILED=$((FAILED + 1)); }
section() { printf "\n%s→ %s%s\n" "$C_DIM" "$1" "$C_OFF"; }

# ── 1. Plugin root structure ───────────────────────────────────────────
section "Plugin root structure"
for entry in woomonogram.php includes assets languages wpml-config.xml; do
    if [ -e "$entry" ]; then
        pass "exists: $entry"
    else
        fail "missing: $entry (run from plugin root)"
    fi
done

# Bail early if we are not in the right place — later checks would be noise.
if [ ! -f woomonogram.php ] || [ ! -d includes ]; then
    echo
    echo "Aborting: run this script from the woomonogram/ plugin directory."
    exit 1
fi

# ── 2. PHP syntax ──────────────────────────────────────────────────────
section "PHP syntax"
for f in woomonogram.php includes/*.php; do
    if php -l "$f" > /dev/null 2>&1; then
        pass "php -l $f"
    else
        fail "php -l $f"
        php -l "$f" 2>&1 | sed 's/^/        /'
    fi
done

# ── 3. Hook count ──────────────────────────────────────────────────────
section "Hook registration count"
HOOK_COUNT=$(grep -hE '(add_action|add_filter|register_activation_hook)\(' \
    woomonogram.php includes/*.php | wc -l | tr -d ' ')
if [ "$HOOK_COUNT" = "$EXPECTED_HOOKS" ]; then
    pass "$HOOK_COUNT hooks (expected $EXPECTED_HOOKS)"
else
    fail "found $HOOK_COUNT hooks, expected $EXPECTED_HOOKS"
    echo "        If this change intentionally adds/removes hooks, bump EXPECTED_HOOKS in bin/audit.sh."
fi

# ── 4. Function count ──────────────────────────────────────────────────
section "Top-level function count"
FN_COUNT=$(grep -hE '^function ' woomonogram.php includes/*.php | wc -l | tr -d ' ')
if [ "$FN_COUNT" = "$EXPECTED_FUNCTIONS" ]; then
    pass "$FN_COUNT functions (expected $EXPECTED_FUNCTIONS)"
else
    fail "found $FN_COUNT functions, expected $EXPECTED_FUNCTIONS"
    echo "        If this change intentionally adds/removes functions, bump EXPECTED_FUNCTIONS in bin/audit.sh."
fi

# ── 5. ABSPATH guards ──────────────────────────────────────────────────
section "ABSPATH guards in includes"
for f in includes/*.php; do
    if grep -q "defined( 'ABSPATH' )" "$f"; then
        pass "guard: $f"
    else
        fail "missing ABSPATH guard: $f"
    fi
done

# ── 6. No __FILE__ inside includes ─────────────────────────────────────
section "No __FILE__ inside includes (use WOOMONOGRAM_FILE)"
FILE_HITS=$(grep -RHn '__FILE__' includes/ 2>/dev/null || true)
if [ -z "$FILE_HITS" ]; then
    pass "no __FILE__ inside includes/"
else
    fail "__FILE__ found inside includes/ — paths would resolve to the include file, not the plugin entry"
    echo "$FILE_HITS" | sed 's/^/        /'
fi

# ── 7. register_activation_hook location ───────────────────────────────
section "register_activation_hook location"
ACT_HITS=$(grep -RHn 'register_activation_hook' includes/ 2>/dev/null || true)
if [ -z "$ACT_HITS" ]; then
    pass "register_activation_hook only in woomonogram.php"
else
    fail "register_activation_hook found in includes/ (must stay in root so __FILE__ resolves correctly)"
    echo "$ACT_HITS" | sed 's/^/        /'
fi

# ── 8. woomonogram_bootstrap location ──────────────────────────────────
section "woomonogram_bootstrap location"
BS_DEFS=$(grep -lE '^function woomonogram_bootstrap\b' woomonogram.php includes/*.php 2>/dev/null | tr '\n' ' ' | sed 's/ $//')
if [ "$BS_DEFS" = "woomonogram.php" ]; then
    pass "woomonogram_bootstrap defined only in woomonogram.php"
else
    fail "woomonogram_bootstrap must be defined only in woomonogram.php; found in: $BS_DEFS"
fi

# ── 9. Text domain drift ───────────────────────────────────────────────
# Heuristic: any single-line i18n call (with closing paren on the same line)
# must mention 'woomonogram'. Multi-line calls are not checked here.
section "Text domain consistency"
DRIFT_LINES=$(grep -hnE "(esc_attr|esc_html)?(__|_e|_n|_x|_nx)\(" \
        woomonogram.php includes/*.php \
    | grep -F ')' \
    | grep -vE ':[[:space:]]*(\*|//|#)' \
    | grep -v "'woomonogram'" \
    || true)
if [ -z "$DRIFT_LINES" ]; then
    pass "all single-line i18n calls reference 'woomonogram'"
else
    fail "i18n calls without 'woomonogram' text domain:"
    echo "$DRIFT_LINES" | sed 's/^/        /'
fi

# ── 10. Root file line budget ──────────────────────────────────────────
section "Root file line budget"
ROOT_LINES=$(wc -l < woomonogram.php | tr -d ' ')
if [ "$ROOT_LINES" -le "$MAX_ROOT_LINES" ]; then
    pass "$ROOT_LINES lines (max $MAX_ROOT_LINES)"
else
    fail "woomonogram.php has $ROOT_LINES lines; max is $MAX_ROOT_LINES"
    echo "        Move logic into includes/ instead of growing the root file."
fi

# ── 11. WCML/ACF collision key (_woomonogram_price_) ───────────────────
# The unsuffixed _woomonogram_price is reserved by ACF as its field-key
# reference row. Per-currency surcharges must use _woomonogram_surcharge_*.
# Only migration code may mention the legacy collision key.
section "WCML/ACF collision key"
PRICE_HITS=$(grep -RHn '_woomonogram_price_' woomonogram.php includes/ 2>/dev/null \
    | grep -v '^includes/migrations.php:' \
    || true)
if [ -z "$PRICE_HITS" ]; then
    pass "no '_woomonogram_price_' outside includes/migrations.php"
else
    fail "'_woomonogram_price_' collides with the ACF field-key row; only migration code may reference it:"
    echo "$PRICE_HITS" | sed 's/^/        /'
fi

# ── Summary ────────────────────────────────────────────────────────────
echo
if [ "$FAILED" -eq 0 ]; then
    printf "%s✓ All %d checks passed.%s\n" "$C_GREEN" "$PASSED" "$C_OFF"
    exit 0
else
    printf "%s✗ %d check(s) failed (%d passed).%s\n" "$C_RED" "$FAILED" "$PASSED" "$C_OFF"
    exit 1
fi

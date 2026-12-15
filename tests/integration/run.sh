#!/usr/bin/env bash
# End-to-end checks on a real WordPress + MariaDB, then the concurrent booking measurement.
# Writes eval/reports/booking.json. Requires Docker. Usage: bash tests/integration/run.sh
set -euo pipefail
cd "$(dirname "$0")"
PHP="${PHP:-php}"
BASE="http://127.0.0.1:8089"
dc() { docker compose -p rmo-it "$@"; }
wp() { dc run --rm -T cli "$@"; }
fail() { echo "FAIL: $*" >&2; exit 1; }
[ -n "${KEEP:-}" ] || trap 'dc down -v >/dev/null 2>&1 || true' EXIT

dc up -d db wordpress
for _ in $(seq 1 60); do curl -fs -o /dev/null "$BASE/wp-login.php" 2>/dev/null && break || sleep 2; done
for _ in $(seq 1 30); do wp core is-installed 2>/dev/null && break; wp core install --url="$BASE" --title=Trattoria --admin_user=admin --admin_password=admin --admin_email=admin@example.test --skip-email >/dev/null 2>&1 && break || sleep 2; done
wp rewrite structure '/%postname%/' --hard >/dev/null
wp plugin activate restaurant-menu-orders >/dev/null
WPV=$(wp core version)

wp option update rmo_settings --format=json '{"name":"Trattoria","timezone":"America/New_York","hours":"mon: 00:00-23:59\ntue: 00:00-23:59\nwed: 00:00-23:59\nthu: 00:00-23:59\nfri: 00:00-23:59\nsat: 00:00-23:59\nsun: 00:00-23:59","capacity":5,"slot_minutes":15,"lead_minutes":0,"ordering_enabled":true,"currency":"USD","symbol":"$","tax_rate":0}' >/dev/null
SECTION=$(wp term create rmo_section Pizza --porcelain)
ITEM=$(wp post create --post_type=rmo_item --post_status=publish --post_title=Margherita --post_excerpt="Tomato, mozzarella, basil" --porcelain)
wp post meta update "$ITEM" rmo_price_cents 1250 >/dev/null
wp post term set "$ITEM" rmo_section "$SECTION" --by=id >/dev/null
wp post term set "$ITEM" rmo_diet vegetarian >/dev/null
PAGE=$(wp post create --post_type=page --post_status=publish --post_title=Menu --post_name=menu --post_content='<!-- wp:restaurant-menu/menu /--><!-- wp:restaurant-menu/order /-->' --porcelain)

echo "checks:"
grep -q '"Margherita"' <<<"$(curl -fs "$BASE/wp-json/restaurant-menu/v1/menu")" || fail "menu endpoint"
echo " - menu endpoint lists the item"
HTML=$(curl -fs "$BASE/menu/")
grep -q 'application/ld+json' <<<"$HTML" || fail "JSON-LD missing"
grep -q '"@type":"MenuItem"' <<<"$HTML" || fail "MenuItem schema missing"
grep -q 'rmo-filter' <<<"$HTML" || fail "dietary filter missing"
grep -q 'class="rmo-status' <<<"$HTML" || fail "status badge missing"
echo " - page renders the menu, filters, status and Restaurant/Menu JSON-LD"
NONCE=$(wp eval 'echo wp_create_nonce("wp_rest");')
SLOT=$(curl -fs "$BASE/wp-json/restaurant-menu/v1/slots" | "$PHP" -r '$s=json_decode(stream_get_contents(STDIN),true); echo $s[2]["start"] ?? "";')
[ -n "$SLOT" ] || fail "no slots offered"
CODE=$(curl -s -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -d "{\"items\":[{\"id\":$ITEM,\"qty\":1}],\"slot\":\"$SLOT\",\"name\":\"A\",\"phone\":\"5550100\"}" "$BASE/wp-json/restaurant-menu/v1/orders")
[ "$CODE" = "403" ] || fail "order without nonce returned $CODE"
echo " - an order without a nonce is refused (403)"
curl -s -o /dev/null -H 'Content-Type: application/json' -H "X-WP-Nonce: $NONCE" -d "{\"items\":[{\"id\":$ITEM,\"qty\":1}],\"slot\":\"$SLOT\",\"name\":\"Bot\",\"phone\":\"5550100\",\"website\":\"spam.example\"}" "$BASE/wp-json/restaurant-menu/v1/orders"
[ "$(wp db query 'SELECT COUNT(*) FROM wp_rmo_orders' --skip-column-names)" = "0" ] || fail "honeypot order was stored"
echo " - a honeypot order is not stored"
TAMPER=$(curl -s -H 'Content-Type: application/json' -H "X-WP-Nonce: $NONCE" -d "{\"items\":[{\"id\":$ITEM,\"qty\":2,\"price\":1}],\"slot\":\"$SLOT\",\"name\":\"T\",\"phone\":\"5550100\"}" "$BASE/wp-json/restaurant-menu/v1/orders")
grep -q '"total":2500' <<<"$TAMPER" || fail "tampered price accepted: $TAMPER"
echo " - a client-side price is ignored (charged \$25.00, not \$0.02)"

N=60
declare -A RESULT
for MODE in atomic naive; do
  wp db query 'TRUNCATE wp_rmo_slots; TRUNCATE wp_rmo_orders;' >/dev/null
  wp option update rmo_booking_mode "$MODE" >/dev/null
  OUT=$("$PHP" concurrent.php "$BASE" "$NONCE" "$SLOT" "$ITEM" "$N")
  STORED=$(wp db query 'SELECT COUNT(*) FROM wp_rmo_orders' --skip-column-names)
  echo " - $MODE: $OUT, orders stored: $STORED"
  RESULT[$MODE]="{\"accepted\":$STORED,\"responses\":$OUT}"
done
mkdir -p ../../eval/reports
printf '{"wp":"%s","requests":%d,"capacity":5,"modes":{"atomic":%s,"naive":%s}}\n' "$WPV" "$N" "${RESULT[atomic]}" "${RESULT[naive]}" > ../../eval/reports/booking.json
[ "$(echo "${RESULT[atomic]}" | "$PHP" -r 'echo json_decode(stream_get_contents(STDIN),true)["accepted"];')" -le 5 ] || fail "atomic booking overbooked"
echo "integration: all checks passed"

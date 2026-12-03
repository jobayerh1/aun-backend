#!/usr/bin/env bash
# End-to-end checks for breo-bd-store 2.19.0 checkout changes, against the bench (http://127.0.0.1:8080).
# Places real COD orders through the Store API exactly like the block checkout does, then cleans up.
# Usage: bash Breo/test-breo-checkout.sh
BASE="http://127.0.0.1:8080"
PID=4859
HERE="$(cd "$(dirname "$0")" && pwd)"
WPL=~/wp-local
WP() { php -c "$WPL/php.ini" "$WPL/wp-cli.phar" --path="$WPL/site" eval-file "$HERE/test-breo-checkout.php" "$@" 2>/dev/null | grep -v '^Deprecated\|^Notice\|^Warning'; }
MU="$WPL/site/wp-content/mu-plugins/zz-breo-test-mail-log.php"
LOG="$WPL/site/wp-content/breo-test-mail.log"
P=0; F=0
pass() { echo "PASS  $1"; P=$((P+1)); }
fail() { echo "FAIL  $1"; F=$((F+1)); }
js() { php -r '$j=json_decode(stream_get_contents(STDIN),true); $k=explode(".",$argv[1]); foreach($k as $x){ if(!is_array($j)||!array_key_exists($x,$j)){echo "";exit;} $j=$j[$x]; } echo is_array($j)?json_encode($j):$j;' "$1"; }

if [ "$1" = "teardown" ]; then
	WP teardown; rm -f "$MU" "$LOG"; echo "removed mail logger"; exit 0
fi

# Log every wp_mail() call (before our filter) and whether it was actually let through.
mkdir -p "$(dirname "$MU")"
cat > "$MU" <<'PHP'
<?php
add_filter( 'wp_mail', function ( $a ) { file_put_contents( WP_CONTENT_DIR . '/breo-test-mail.log', 'CALL ' . ( is_array( $a['to'] ) ? implode( ',', $a['to'] ) : $a['to'] ) . ' | ' . $a['subject'] . "\n", FILE_APPEND ); return $a; }, 1 );
add_filter( 'pre_wp_mail', function ( $r, $a ) { file_put_contents( WP_CONTENT_DIR . '/breo-test-mail.log', ( false === $r ? 'STOP ' : 'SEND ' ) . ( is_array( $a['to'] ) ? implode( ',', $a['to'] ) : $a['to'] ) . "\n", FILE_APPEND ); return null === $r ? false : $r; }, 999, 2 ); // never really send from the bench
PHP
rm -f "$LOG"

UID_=$(WP setup | tail -1)
echo "test user: $UID_"

# A fresh guest session with one product in the cart; sets $JAR and $NONCE.
new_session() {
	JAR="$(mktemp)"
	[ -n "$1" ] && printf '127.0.0.1\tFALSE\t/\tFALSE\t0\t%s\t%s\n' "${1%%=*}" "${1#*=}" > "$JAR"
	curl -s -o /dev/null -c "$JAR" -b "$JAR" "$BASE/?breo-buy=$PID"
	NONCE=$(curl -s -D - -o /dev/null -c "$JAR" -b "$JAR" "$BASE/wp-json/wc/store/v1/cart" | tr -d '\r' | awk -F': ' 'tolower($1)=="nonce"{print $2}')
}
# checkout <email> <phone> -> sets $RESP and $CODE
checkout() {
	local body
	body=$(printf '{"billing_address":{"first_name":"Rahim","last_name":"Test","address_1":"House 1, Road 2","city":"Mirpur","state":"BD-13","country":"BD","postcode":"","phone":"%s","email":"%s"},"shipping_address":{"first_name":"Rahim","last_name":"Test","address_1":"House 1, Road 2","city":"Mirpur","state":"BD-13","country":"BD","postcode":"","phone":"%s"},"payment_method":"cod"}' "$2" "$1" "$2")
	RESP=$(curl -s -w '\n%{http_code}' -c "$JAR" -b "$JAR" -H "Content-Type: application/json" -H "Nonce: $NONCE" -X POST --data "$body" "$BASE/wp-json/wc/store/v1/checkout")
	CODE=$(tail -1 <<<"$RESP"); RESP=$(sed '$d' <<<"$RESP")
}

echo "== checkout page"
new_session
PAGE=$(curl -s -c "$JAR" -b "$JAR" "$BASE/checkout/"); PAGE0="$PAGE"
grep -q 'f.email.required=false' <<<"$PAGE" && pass "page makes email optional" || fail "email script missing"
grep -o '<script[^>]*id="wc-settings-js-after"[^>]*>' <<<"$PAGE" | grep -q 'data-no-optimize="1"' && pass "script carries WP Rocket guards" || fail "script guards missing"
grep -q 'address-form__country{display:none' <<<"$PAGE" && fail "country hidden while the store sells to all countries" || pass "country NOT hidden when selling to all countries"
grep -q 'id="breo-co-chat"' <<<"$PAGE" && pass "chat box printed" || fail "chat box missing"
grep -q 'wa.me/8801700000000?text=Hi%20Breo%20Bangladesh%2C%20I%20want%20to%20order%3A%20' <<<"$PAGE" && pass "WhatsApp text lists the cart" || fail "WhatsApp text"
grep -q 'm.me/breobd?ref=checkout' <<<"$PAGE" && pass "Messenger link tagged ref=checkout" || fail "Messenger link"
POS_S=$(grep -bo 'var wcSettings = ' <<<"$PAGE" | head -1 | cut -d: -f1); POS_B=$(grep -bo 'breo-co-fields' <<<"$PAGE" | head -1 | cut -d: -f1); POS_C=$(grep -bo 'blocks/checkout-frontend.js\|checkout-frontend.js' <<<"$PAGE" | head -1 | cut -d: -f1)
[ -n "$POS_S" ] && [ -n "$POS_B" ] && [ -n "$POS_C" ] && [ "$POS_S" -lt "$POS_B" ] && [ "$POS_B" -lt "$POS_C" ] && pass "order: wcSettings < our script < checkout JS ($POS_S < $POS_B < $POS_C)" || fail "script order ($POS_S / $POS_B / $POS_C)"
OR=$(curl -s "$BASE/")
grep -q 'breo-co-chat\|breo-co-fields' <<<"$OR" && fail "checkout bits leak onto the homepage" || pass "nothing printed on other pages"

echo "== country hidden only when selling to one country"
WP set countries one >/dev/null
PAGE=$(curl -s -c "$JAR" -b "$JAR" "$BASE/checkout/")
grep -q 'address-form__country{display:none' <<<"$PAGE" && pass "country hidden for a one-country store" || fail "country not hidden"
WP set checkout_hide_country no >/dev/null
PAGE=$(curl -s -c "$JAR" -b "$JAR" "$BASE/checkout/")
grep -q 'address-form__country{display:none' <<<"$PAGE" && fail "setting off but country still hidden" || pass "setting off: country shown"
WP set checkout_hide_country yes >/dev/null
# A brand-new shopper gets BD without touching the form.
new_session
C=$(curl -s -c "$JAR" -b "$JAR" "$BASE/wp-json/wc/store/v1/cart" | js billing_address.country)
[ "$C" = "BD" ] && pass "new shopper's country is BD" || fail "new shopper's country = '$C'"

echo "== guest order WITHOUT email"
: > "$LOG"
checkout "" "01711111111"
OID=$(js order_id <<<"$RESP")
[ "$CODE" = "200" ] && [ -n "$OID" ] && pass "order placed without email (#$OID, HTTP $CODE)" || fail "no-email order: HTTP $CODE $(head -c 300 <<<"$RESP")"
if [ -n "$OID" ]; then
	O=$(WP order "$OID")
	[ "$(js email <<<"$O")" = "" ] && pass "saved order has NO email (stand-in removed)" || fail "order email = $(js email <<<"$O")"
	[ "$(js meta <<<"$O")" = "yes" ] && pass "order marked _breo_no_email" || fail "marker missing"
	[ "$(js status <<<"$O")" = "processing" ] && pass "COD order is Processing" || fail "status $(js status <<<"$O")"
	[ "$(js country <<<"$O")" = "BD" ] && pass "country saved as BD" || fail "country $(js country <<<"$O")"
	grep -q 'no-email.invalid' "$LOG" && fail "an email was attempted to the stand-in: $(grep no-email "$LOG")" || pass "no email attempted to a stand-in"
	grep -q '^CALL ' "$LOG" && pass "shop's own new-order email still goes out ($(grep '^CALL' "$LOG" | head -1 | cut -c6-60))" || echo "INFO  no admin email on bench"
	REC=$(curl -s -c "$JAR" -b "$JAR" "$BASE/checkout/order-received/$OID/?key=$(js order_key <<<"$RESP")")
	grep -q 'verify-email' <<<"$REC" && fail "order-received asks for email" || { grep -q 'wc-block-order-confirmation-summary' <<<"$REC" && pass "order-received page shows the order" || fail "order-received: no order summary"; }
	grep -q 'no-email.invalid' <<<"$REC" && fail "stand-in visible on order-received" || pass "no stand-in shown to the customer"
fi

echo "== guest order WITH email"
new_session
checkout "rahim.real@example.com" "01722222222"
OID=$(js order_id <<<"$RESP")
[ "$CODE" = "200" ] && pass "order with email placed (#$OID)" || fail "with-email order HTTP $CODE"
[ -n "$OID" ] && O=$(WP order "$OID") && { [ "$(js email <<<"$O")" = "rahim.real@example.com" ] && [ "$(js meta <<<"$O")" = "" ] && pass "real email kept, no marker" || fail "with-email order: $O"; }

echo "== invalid email still refused"
new_session
checkout "not-an-email" "01722222222"
[ "$CODE" = "400" ] && pass "invalid email refused (HTTP 400)" || fail "invalid email HTTP $CODE"

echo "== setting OFF = WooCommerce default (email required)"
WP set checkout_email_optional no >/dev/null
new_session
PAGE=$(curl -s -c "$JAR" -b "$JAR" "$BASE/checkout/")
grep -q 'f.email.required' <<<"$PAGE" && fail "email script still printed when off" || pass "no email script when off"
checkout "" "01722222222"
[ "$CODE" = "400" ] && grep -q 'missing_email' <<<"$RESP" && pass "empty email refused when off" || fail "off: HTTP $CODE $(head -c 200 <<<"$RESP")"
WP set checkout_email_optional yes >/dev/null

echo "== signed-in customer WITHOUT any email (phone/OTP account) leaves email empty"
CK=$(WP cookie | tail -1)
new_session "$CK"
checkout "" "01733333333"
OID=$(js order_id <<<"$RESP")
[ "$CODE" = "200" ] && pass "signed-in order without email placed (#$OID)" || fail "signed-in HTTP $CODE $(head -c 300 <<<"$RESP")"
if [ -n "$OID" ]; then
	O=$(WP order "$OID")
	[ "$(js customer <<<"$O")" = "$UID_" ] && pass "order belongs to the customer" || fail "customer id $(js customer <<<"$O")"
	[ "$(js email <<<"$O")" = "" ] && pass "order saved with no email" || fail "order email $(js email <<<"$O")"
fi
U=$(WP user | tail -1)
[ "$U" = "" ] && pass "customer profile still has no email (no stand-in saved)" || fail "customer billing email became '$U'"

echo "== district name"
grep -qE 'Chapai Nawabganj|Chapai%20Nawabganj' <<<"$PAGE0" && pass "BD-45 shows as Chapai Nawabganj" || fail "district label"

echo "== chat off"
WP set checkout_chat no >/dev/null
new_session
PAGE=$(curl -s -c "$JAR" -b "$JAR" "$BASE/checkout/")
grep -q 'id="breo-co-chat"' <<<"$PAGE" && fail "chat box shown while off" || pass "chat box hidden when off"
WP set checkout_chat yes >/dev/null

echo
echo "$P passed, $F failed"
echo "(left in place for the browser check; run: bash Breo/test-breo-checkout.sh teardown)"

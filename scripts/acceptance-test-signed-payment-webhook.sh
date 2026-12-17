#!/usr/bin/env bash
set -euo pipefail

# Only the automatically provisioned GitHub Actions checkout, never a site or artifact used for a release.
test "${GITHUB_ACTIONS:-}" = true
test "$(pwd -P)" = "${GITHUB_WORKSPACE:?}"
fixture="$(mktemp -d)"
cert=''
restore_certificate() {
    if [[ -f "$fixture/original.pem" ]]; then
        mv -f -- "$fixture/original.pem" "$cert"
    fi
}
cleanup() {
    restore_certificate
    rm -rf -- "$fixture"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
transaction="ACCEPTANCEWEBHOOK$(openssl rand -hex 8 | tr '[:lower:]' '[:upper:]')"
entrance="ACCEPTANCEHOOK1"

wpcli() {
    docker compose run --rm -T wpcli --allow-root "$@"
}
test "$(wpcli option get home)" = 'http://localhost:8000'
orders="$(wpcli eval-file /opt/bluem-scripts/acceptance-payment-webhook-orders.php prepare "$transaction" "$entrance")"
readarray -t ids <<< "$orders"
[[ "${#ids[@]}" = 2 && "${ids[0]}" =~ ^[1-9][0-9]*$ && "${ids[1]}" =~ ^[1-9][0-9]*$ && "${ids[0]}" != "${ids[1]}" ]]
cert_name="$(php scripts/acceptance-sign-payment-webhook.php "$fixture" "$transaction" "$entrance")"
[[ "$cert_name" =~ ^webhook_bluem_nl_[0-9-]+\.pem$ ]]
cert="docker/plugins/bluem/vendor/bluem-development/bluem-php/keys/$cert_name"
test -f "$cert"
# The temporary trust root is only installed in the disposable Compose plugin copy.
cp -- "$cert" "$fixture/original.pem"
cp -- "$fixture/certificate.pem" "$cert"
status="$(curl --silent --show-error --max-time 15 --noproxy '*' \
    --output "$fixture/response" --write-out '%{http_code}' \
    --header 'Content-Type: text/xml; charset=UTF-8' \
    --header 'X-Forwarded-Proto: https' \
    --data-binary "@$fixture/webhook.xml" \
    'http://localhost:8000/?wc-api=bluem_payments_ideal_webhook')"
restore_certificate
if [[ "$status" != 200 || "$(cat "$fixture/response")" != OK ]]; then
    printf 'Signed acceptance webhook did not return HTTP 200 OK (HTTP %s).\n' "$status" >&2
    exit 1
fi

wpcli eval-file /opt/bluem-scripts/acceptance-payment-webhook-orders.php \
    verify "$transaction" "$entrance" "${ids[0]}" "${ids[1]}"

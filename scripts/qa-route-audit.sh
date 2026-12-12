#!/usr/bin/env bash
# QA route smoke test - checks HTTP status for authenticated index routes
set -euo pipefail

BASE="http://demo.localhost"
COOKIE_JAR=$(mktemp)
trap 'rm -f "$COOKIE_JAR"' EXIT

# Login
CSRF=$(curl -s -c "$COOKIE_JAR" "$BASE/login" | grep -oP 'name="csrf-token" content="\K[^"]+' || true)
if [[ -z "$CSRF" ]]; then
  echo "FAIL: Could not get CSRF token"
  exit 1
fi

curl -s -b "$COOKIE_JAR" -c "$COOKIE_JAR" \
  -X POST "$BASE/login" \
  -H "Content-Type: application/x-www-form-urlencoded" \
  -H "X-CSRF-TOKEN: $CSRF" \
  -d "email=admin@gestaohub.test&password=password" \
  -o /dev/null -w "Login: %{http_code}\n"

ROUTES=(
  "/cockpit"
  "/partners/leads"
  "/partners/clients"
  "/partners/suppliers"
  "/partners/carriers"
  "/partners/employees"
  "/partners/representatives"
  "/products"
  "/services"
  "/branches"
  "/settings/warehouses"
  "/fiscal/tax-groups"
  "/fiscal/ncms"
  "/fiscal/operation-natures"
  "/fiscal/interstate-rates"
  "/fiscal/contract-templates"
  "/fiscal/documents"
  "/fiscal/billing"
  "/fiscal/contracts"
  "/fiscal/reports/withholdings"
  "/fiscal/simulator"
  "/settings/chart-of-accounts"
  "/settings/payment-methods"
  "/settings/financial-accounts"
  "/settings/contact-types"
  "/settings/address-types"
  "/settings/partner-origins"
  "/settings/partner-classifications"
  "/settings/sales-channels"
  "/settings/pdv-registers"
  "/settings/pdv-scales"
  "/settings/pdv-settings"
  "/settings/custom-fields"
  "/settings/form-required-fields"
  "/settings/statuses"
  "/settings/product-units"
  "/settings/product-labels"
  "/settings/print-layouts"
  "/settings/general"
  "/settings/users"
  "/settings/sla-policies"
  "/commercial/quotations"
  "/commercial/rentals"
  "/commercial/price-tables"
  "/availability"
  "/availability/calendar"
  "/operation/sales"
  "/operation/returns"
  "/operation/shipments"
  "/operation/rental-returns"
  "/operation/inspections"
  "/operation/service-orders"
  "/operation/purchase-quotes"
  "/operation/purchases"
  "/operation/tickets"
  "/stock"
  "/stock/movements"
  "/stock/transfers"
  "/financial/titles/receivable"
  "/financial/titles/payable"
  "/financial/settlements"
  "/financial/cash-flow"
  "/financial/reports"
  "/financial/reports/dre"
  "/financial/boletos"
  "/platform/bank-reconciliation"
  "/platform/report-hub"
  "/platform/webhooks"
  "/platform/import-export"
  "/platform/pdv"
  "/ai/chat"
  "/construtor"
  "/construtor/connections"
)

echo ""
echo "=== Route audit ==="
FAILS=0
for route in "${ROUTES[@]}"; do
  CODE=$(curl -s -b "$COOKIE_JAR" -o /dev/null -w "%{http_code}" "$BASE$route")
  if [[ "$CODE" != "200" ]]; then
    echo "FAIL $CODE $route"
    ((FAILS++)) || true
  else
    echo "OK   $CODE $route"
  fi
done

echo ""
echo "Total failures: $FAILS / ${#ROUTES[@]}"
exit $FAILS

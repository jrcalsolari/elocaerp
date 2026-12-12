#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
export ANDROID_HOME="${ANDROID_HOME:-$HOME/Android/Sdk}"
export ANDROID_SDK_ROOT="${ANDROID_SDK_ROOT:-$ANDROID_HOME}"
export PATH="$ANDROID_HOME/platform-tools:$ANDROID_HOME/emulator:$PATH"

API_URL="${EXPO_PUBLIC_API_URL:-http://127.0.0.1/api/v1}"
TENANT_HOST="${EXPO_PUBLIC_TENANT_HOST:-demo.localhost}"

echo "==> API token (tenant Host: $TENANT_HOST)"
curl -sf -H "Host: $TENANT_HOST" -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"operador@gestaohub.test","password":"password","device_name":"smoke"}' \
  "$API_URL/auth/token" | head -c 120
echo ""

if command -v adb >/dev/null 2>&1; then
  echo "==> adb devices"
  adb devices
  echo "==> Rede: use 10.0.2.2 (padrão Android → host). Não use adb reverse na porta 80 (Permission denied)."
  echo "    Opcional: adb reverse tcp:8888 tcp:80 e EXPO_PUBLIC_API_URL=http://127.0.0.1:8888/api/v1"
  adb reverse tcp:8888 tcp:80 2>/dev/null || true
fi

APP_DIR="$ROOT/apps/field-technician"
echo "==> App técnico em $APP_DIR"
cd "$APP_DIR"
npm install

export EXPO_PUBLIC_API_URL="${EXPO_PUBLIC_API_URL:-http://10.0.2.2/api/v1}"
export EXPO_PUBLIC_TENANT_HOST="$TENANT_HOST"
echo "    EXPO_PUBLIC_API_URL=$EXPO_PUBLIC_API_URL EXPO_PUBLIC_TENANT_HOST=$EXPO_PUBLIC_TENANT_HOST"

# Sempre rodar a partir de apps/field-technician (expo não existe na raiz do monorepo).
exec npx expo run:android

# App colaborador (React Native)

Cliente mobile nativo para execução de visitas (`field_visits`), autenticação Sanctum em `/api/v1/field/visits`.

Visual alinhado ao tenant (logo/cores em `tenant_settings`), situações via catálogo `field_visit` do ERP.

Onda F7: login Sanctum (`POST /api/v1/auth/token`), listagem de visitas e registro de dispositivo via API Field.

Configure `EXPO_PUBLIC_API_URL` apontando ao tenant (ex.: `http://demo.localhost/api/v1`).

**Aparelho físico (mesma Wi-Fi):** `npm run android:demo` usa `http://192.168.0.191/api/v1` + `EXPO_PUBLIC_TENANT_HOST=demo.localhost`. O app envia `X-LocERP-Tenant-Host` para o tenant reconhecer o IP.

**Fora da rede local (apresentação):** `scripts/ngrok-api.sh` publica a API. Com a URL https no ar, `NGROK_URL=https://….ngrok-free.app npm run start:ngrok`. O app continua identificando o tenant `demo.localhost`. Se o celular não estiver no mesmo Wi-Fi do Metro, acrescente `--tunnel` ao `expo start`.

**Emulador Android:** `npm run android:emulator` (`http://10.0.2.2/api/v1`). Rode `adb reverse tcp:80 tcp:80` se usar `127.0.0.1`. Demo técnico: `operador@gestaohub.test` / `password` (colaborador vinculado no seed).

Script: `scripts/field-app-android-smoke.sh`.

**Erros comuns**

| Sintoma | Causa | Solução |
|---------|--------|---------|
| `expo: not found` | Comando na raiz do repo | `cd apps/field-technician && npm install && npm run android:demo` |
| `adb reverse … port 80 … Permission denied` | Porta 80 privilegiada | Use `10.0.2.2` (padrão) ou `adb reverse tcp:8888 tcp:80` + URL `http://127.0.0.1:8888/api/v1` |
| Login falha no emulador | Tenancy | Defina `EXPO_PUBLIC_TENANT_HOST=demo.localhost` junto com `10.0.2.2` |
| `Compose Compiler … Kotlin 1.9.25` vs `1.9.24` | Plugin Kotlin sem versão | Já corrigido em `android/build.gradle` + `android.kotlinVersion=1.9.25` |
| `expo-modules-core` / `Unresolved reference` | `node_modules` incompleto | `rm -rf node_modules/expo-modules-core expo-notifications && npm install` |
| `expo-asset cannot be found` (Metro após build) | Dependência transitiva não instalada | `npx expo install expo-asset` |

Com sessão ativa, o app envia GPS automaticamente a cada `EXPO_PUBLIC_GPS_INTERVAL` segundos (padrão 60). Em build nativo, com permissão **background**, o Task Manager acumula pontos e sincroniza via `/field/gps/batch`.

Push: configure `EXPO_PUBLIC_DEVICE_PUSH_TOKEN` ou use `expo-notifications` (token registrado em `/field/devices/register`).

Foreground: `expo-location`; web: `navigator.geolocation`.

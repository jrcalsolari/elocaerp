# App gestor (React Native)

Mesma API Field Sanctum; permissões de usuário painel. Visual consistente com o Gestão Hub web.

Onda F7: login Sanctum + listagem de todas as visitas (`GET /field/visits`) para perfis com permissão de despacho.

Configure `EXPO_PUBLIC_API_URL` (ex.: `http://demo.localhost/api/v1`) e, no emulador, `EXPO_PUBLIC_TENANT_HOST=demo.localhost`.

**Fora da rede local (apresentação):** `scripts/ngrok-api.sh` publica a API. Depois: `NGROK_URL=https://….ngrok-free.app npm run start:ngrok`.

Login demo despacho: `admin@gestaohub.test` / `password`. Sessão persiste via AsyncStorage.

**Emulador Android:** use `npm run android:demo` (já define `10.0.2.2` + Host `demo.localhost`). Com Sail na porta 80, rode `adb reverse tcp:80 tcp:80`. Se a tela ficar preta, confira Metro no terminal e recarregue (`r`); o overlay de splash nativo é removido ao iniciar o JS (ver `field-shared/FieldAppRoot.tsx`).

Inclui busca, filtro por status, pull-to-refresh, detalhe da visita e transições de situação (perfil com `field.visits.update`).

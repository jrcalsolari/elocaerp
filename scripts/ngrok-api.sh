#!/usr/bin/env bash
# Publica a API do Sail (porta 80) num túnel ngrok e vincula o host ao tenant demo.
# O painel local continua em http://demo.localhost. Feche o túnel ao terminar.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

PORT="${APP_PORT:-80}"
NGROK_URL="${NGROK_URL:-https://teisha-calligraphic-adelia.ngrok-free.dev}"

if ! command -v ngrok >/dev/null 2>&1; then
    echo "ngrok não está instalado."
    echo "https://ngrok.com/download  e depois: ngrok config add-authtoken SEU_TOKEN"
    exit 1
fi

if ! curl -sf -o /dev/null --max-time 3 "http://127.0.0.1:${PORT}/up"; then
    echo "A API não respondeu em http://127.0.0.1:${PORT}/up"
    echo "Suba o ambiente antes: ./vendor/bin/sail up -d"
    exit 1
fi

if curl -sf -o /dev/null --max-time 2 http://127.0.0.1:4040/api/tunnels; then
    echo "Já existe um ngrok neste computador (http://127.0.0.1:4040)."
    echo "Encerre aquele terminal antes de abrir outro túnel."
    exit 1
fi

LOG="$(mktemp)"
ngrok http "$PORT" --url "$NGROK_URL" --log=stdout --log-format=logfmt >"$LOG" 2>&1 &
NGROK_PID=$!

cleanup() {
    kill "$NGROK_PID" 2>/dev/null || true
    rm -f "$LOG"
}
trap cleanup EXIT INT TERM

PUBLIC_URL=""
for _ in $(seq 1 40); do
    if ! kill -0 "$NGROK_PID" 2>/dev/null; then
        echo "O ngrok encerrou antes de publicar a URL. Log:"
        cat "$LOG"
        exit 1
    fi

    PUBLIC_URL="$(
        curl -sf http://127.0.0.1:4040/api/tunnels 2>/dev/null | php -r '
            $data = json_decode(stream_get_contents(STDIN), true);
            foreach (($data["tunnels"] ?? []) as $tunnel) {
                $url = (string) ($tunnel["public_url"] ?? "");
                if (str_starts_with($url, "https://")) {
                    echo rtrim($url, "/");
                    exit(0);
                }
            }
        ' || true
    )"

    if [[ -n "$PUBLIC_URL" ]]; then
        break
    fi

    sleep 0.5
done

if [[ -z "$PUBLIC_URL" ]]; then
    echo "O ngrok não publicou a URL. Confira o authtoken (ngrok config add-authtoken). Log:"
    cat "$LOG"
    exit 1
fi

HOST="${PUBLIC_URL#https://}"

./vendor/bin/sail artisan tinker --execute="\$tenant = App\Models\Tenant::query()->findOrFail('demo'); \$tenant->domains()->firstOrCreate(['domain' => '${HOST}']); echo 'dominio-ok';"

echo ""
echo "API pública: ${PUBLIC_URL}"
echo "Tenant demo vinculado a: ${HOST}"
echo ""
echo "Apps em release já apontam para ${PUBLIC_URL}/api/v1."
echo "No celular, abra Gestão Hub Campo ou Despacho. Não precisa de Metro."
echo ""
echo "Login demo: operador@gestaohub.test / password (técnico) ou admin@gestaohub.test / password"
echo "Deixe este terminal aberto. Ctrl+C encerra o túnel."
echo "O painel web da apresentação continua em http://demo.localhost"
echo ""

wait "$NGROK_PID"

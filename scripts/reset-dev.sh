#!/usr/bin/env bash
# Zera banco central, remove bancos tenant* e roda seeders (demo + admin master).
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

SAIL="${ROOT}/vendor/bin/sail"

if [[ ! -x "$SAIL" ]]; then
    echo "Erro: Sail não encontrado em vendor/bin/sail"
    echo "Rode: composer install && ./vendor/bin/sail up -d"
    exit 1
fi

if [[ ! -f .env ]]; then
    echo "Erro: arquivo .env não encontrado"
    exit 1
fi

DB_PASSWORD="$(grep -E '^DB_PASSWORD=' .env | head -1 | cut -d= -f2- | tr -d '"' | tr -d "'")"
DB_PASSWORD="${DB_PASSWORD:-password}"

echo "==> Concedendo CREATE/DROP em bancos tenant* (usuário Sail)..."
if "$SAIL" ps mysql --status running &>/dev/null; then
    "${ROOT}/scripts/grant-tenant-mysql.sh"
else
    echo "    MySQL não está rodando — pulando GRANT"
fi

echo "==> Removendo bancos tenant* (MySQL)..."
if "$SAIL" ps mysql --status running &>/dev/null; then
    mapfile -t TENANT_DBS < <(
        "$SAIL" exec mysql mysql -uroot -p"${DB_PASSWORD}" -N -e "SHOW DATABASES LIKE 'tenant%';" 2>/dev/null || true
    )

    if ((${#TENANT_DBS[@]})); then
        for db in "${TENANT_DBS[@]}"; do
            [[ -z "$db" ]] && continue
            echo "    DROP DATABASE \`$db\`"
            "$SAIL" exec mysql mysql -uroot -p"${DB_PASSWORD}" -e "DROP DATABASE IF EXISTS \`${db}\`;" 2>/dev/null
        done
    else
        echo "    (nenhum banco tenant* encontrado)"
    fi
else
    echo "    MySQL não está rodando — pulando drop de tenant* (migrate:fresh ainda recria o demo)"
fi

echo "==> migrate:fresh --seed (central + demo)..."
"$SAIL" artisan migrate:fresh --seed --force

echo ""
echo "✓ Ambiente resetado."
echo "  Login: admin@gestaohub.test / password"
echo "  URL:   http://demo.localhost"

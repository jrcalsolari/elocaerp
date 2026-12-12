#!/usr/bin/env bash
# Concede CREATE/DROP e ALL em tenant%.* ao usuário da aplicação (Sail).
# Necessário porque docker-entrypoint-initdb.d só roda com volume MySQL vazio.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

SAIL="${ROOT}/vendor/bin/sail"

if [[ ! -x "$SAIL" ]]; then
    echo "Erro: Sail não encontrado em vendor/bin/sail"
    exit 1
fi

DB_PASSWORD="$(grep -E '^DB_PASSWORD=' .env | head -1 | cut -d= -f2- | tr -d '"' | tr -d "'")"
DB_PASSWORD="${DB_PASSWORD:-password}"
DB_USERNAME="$(grep -E '^DB_USERNAME=' .env | head -1 | cut -d= -f2- | tr -d '"' | tr -d "'")"
DB_USERNAME="${DB_USERNAME:-sail}"

if ! "$SAIL" ps mysql --status running &>/dev/null; then
    echo "Erro: MySQL do Sail não está rodando"
    exit 1
fi

"$SAIL" exec mysql mysql -uroot -p"${DB_PASSWORD}" -e "
GRANT CREATE, DROP ON *.* TO '${DB_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`tenant%\`.* TO '${DB_USERNAME}'@'%';
FLUSH PRIVILEGES;
" 2>/dev/null

echo "✓ Privilégios MySQL concedidos a '${DB_USERNAME}' (CREATE/DROP + tenant%.*)"

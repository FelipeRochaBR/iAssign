#!/usr/bin/env sh
# iFrações — inicia o Neo4j instalado por install.sh (Linux/macOS) e sincroniza o grafo.
#   sh tools/neo4j/start.sh
set -eu
NEO4J_DIR="${NEO4J_DIR:-$HOME/.ifracoes/neo4j}"
SCRIPT_DIR=$(cd "$(dirname "$0")" && pwd)
PROJECT_DIR=$(cd "$SCRIPT_DIR/../.." && pwd)
[ -f "$NEO4J_DIR/env.sh" ] || { echo "Neo4j não instalado. Rode: sh tools/neo4j/install.sh" >&2; exit 1; }
. "$NEO4J_DIR/env.sh"

if neo4j status >/dev/null 2>&1; then
    echo "Neo4j já está em execução."
else
    neo4j start
fi

printf 'Aguardando o Neo4j responder'
i=0
until curl -fs http://127.0.0.1:7474 >/dev/null 2>&1; do
    i=$((i + 1)); [ $i -gt 60 ] && { echo; echo "Neo4j não respondeu em 120 s — veja $NEO4J_HOME/logs/neo4j.log" >&2; exit 1; }
    printf '.'; sleep 2
done
echo " ok — http://127.0.0.1:7474"

# Projeta no Neo4j os conceitos, pré-requisitos e domínios do MySQL (idempotente).
if command -v php >/dev/null 2>&1; then
    (cd "$PROJECT_DIR/app" && php index.php cli/neo4j sync) || echo "Aviso: sincronização falhou — rode depois: php app/index.php cli/neo4j sync"
else
    echo "PHP CLI não encontrado — sincronize depois com: php app/index.php cli/neo4j sync"
fi

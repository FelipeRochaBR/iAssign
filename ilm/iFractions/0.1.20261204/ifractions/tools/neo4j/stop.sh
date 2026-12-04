#!/usr/bin/env sh
# iFrações — para o Neo4j instalado por install.sh (Linux/macOS).
set -eu
NEO4J_DIR="${NEO4J_DIR:-$HOME/.ifracoes/neo4j}"
[ -f "$NEO4J_DIR/env.sh" ] || { echo "Neo4j não instalado." >&2; exit 1; }
. "$NEO4J_DIR/env.sh"
neo4j stop

#!/usr/bin/env sh
# =============================================================================
# iFrações — instala o Neo4j Community (LTS) para Linux e macOS, sem sudo.
#
#   sh tools/neo4j/install.sh            instala e inicia
#   sh tools/neo4j/install.sh --no-start só instala
#
# Variáveis opcionais:
#   NEO4J_VERSION   versão do Neo4j            (padrão 5.26.12, LTS)
#   NEO4J_DIR       pasta de instalação         (padrão ~/.ifracoes/neo4j)
#   NEO4J_PASSWORD  senha do usuário "neo4j"    (padrão: a de app/application/config/neo4j.php)
#
# Usa o Java do sistema se for 17 ou 21; senão baixa um OpenJDK 21 portátil
# (Microsoft Build of OpenJDK) só para o Neo4j. Todos os downloads são
# conferidos pelo SHA-256 publicado pelo fornecedor.
# =============================================================================
set -eu

NEO4J_VERSION="${NEO4J_VERSION:-5.26.12}"
NEO4J_DIR="${NEO4J_DIR:-$HOME/.ifracoes/neo4j}"
SCRIPT_DIR=$(cd "$(dirname "$0")" && pwd)
PROJECT_DIR=$(cd "$SCRIPT_DIR/../.." && pwd)
CONFIG="$PROJECT_DIR/app/application/config/neo4j.php"
START=1
[ "${1:-}" = "--no-start" ] && START=0

say()  { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
fail() { printf '\033[1;31mErro:\033[0m %s\n' "$*" >&2; exit 1; }

command -v curl >/dev/null 2>&1 || fail "curl não encontrado. Instale o curl e rode de novo."
command -v tar  >/dev/null 2>&1 || fail "tar não encontrado."

sha256() {
    if command -v sha256sum >/dev/null 2>&1; then sha256sum "$1" | cut -d' ' -f1
    elif command -v shasum >/dev/null 2>&1; then shasum -a 256 "$1" | cut -d' ' -f1
    else fail "sha256sum/shasum não encontrado."; fi
}

download_checked() { # url destino url_do_checksum
    say "Baixando $(basename "$2")…"
    curl -fL --retry 3 -o "$2" "$1"
    expected=$(curl -fsSL "$3" | tr -s ' \t' ' ' | cut -d' ' -f1 | tr 'A-F' 'a-f')
    actual=$(sha256 "$2")
    [ -n "$expected" ] && [ "$expected" = "$actual" ] || fail "Checksum de $(basename "$2") não confere (esperado $expected, obtido $actual)."
    say "Checksum SHA-256 conferido."
}

# ── Senha ────────────────────────────────────────────────────────────────────
if [ -z "${NEO4J_PASSWORD:-}" ] && [ -f "$CONFIG" ]; then
    NEO4J_PASSWORD=$(sed -n "s/.*neo4j_password'\][^?]*?:[[:space:]]*'\([^']*\)'.*/\1/p" "$CONFIG" | head -n1)
fi
[ -n "${NEO4J_PASSWORD:-}" ] || fail "Defina NEO4J_PASSWORD (mín. 8 caracteres) ou configure app/application/config/neo4j.php."
[ ${#NEO4J_PASSWORD} -ge 8 ] || fail "A senha do Neo4j precisa de pelo menos 8 caracteres."

# ── Plataforma ───────────────────────────────────────────────────────────────
case "$(uname -s)" in
    Linux)  OS=linux ;;
    Darwin) OS=macos ;;
    *) fail "Sistema $(uname -s) não suportado por este script — use Docker (tools/neo4j/docker-compose.yml)." ;;
esac
case "$(uname -m)" in
    x86_64|amd64)  ARCH=x64 ;;
    arm64|aarch64) ARCH=aarch64 ;;
    *) fail "Arquitetura $(uname -m) não suportada — use Docker." ;;
esac

mkdir -p "$NEO4J_DIR/downloads"
cd "$NEO4J_DIR"

# ── Java 17 ou 21 ────────────────────────────────────────────────────────────
JAVA_HOME_SEL=""
if command -v java >/dev/null 2>&1; then
    major=$(java -version 2>&1 | sed -n 's/.*version "\([0-9]*\).*/\1/p' | head -n1)
    if [ "$major" = "17" ] || [ "$major" = "21" ]; then
        JAVA_BIN=$(command -v java)
        JAVA_HOME_SEL=$(cd "$(dirname "$(readlink -f "$JAVA_BIN" 2>/dev/null || echo "$JAVA_BIN")")/.." && pwd)
        say "Usando o Java $major do sistema ($JAVA_HOME_SEL)."
    fi
fi
if [ -z "$JAVA_HOME_SEL" ]; then
    if ! ls -d "$NEO4J_DIR"/jdk-21* >/dev/null 2>&1; then
        jdk_url="https://aka.ms/download-jdk/microsoft-jdk-21-$OS-$ARCH.tar.gz"
        download_checked "$jdk_url" "downloads/jdk21.tar.gz" "$jdk_url.sha256sum.txt"
        tar -xzf downloads/jdk21.tar.gz -C "$NEO4J_DIR"
    fi
    JAVA_HOME_SEL=$(ls -d "$NEO4J_DIR"/jdk-21* | head -n1)
    [ -d "$JAVA_HOME_SEL/Contents/Home" ] && JAVA_HOME_SEL="$JAVA_HOME_SEL/Contents/Home" # macOS
    say "Usando o OpenJDK 21 portátil ($JAVA_HOME_SEL)."
fi

# ── Neo4j ────────────────────────────────────────────────────────────────────
HOME_NEO="$NEO4J_DIR/neo4j-community-$NEO4J_VERSION"
if [ ! -d "$HOME_NEO" ]; then
    url="https://dist.neo4j.org/neo4j-community-$NEO4J_VERSION-unix.tar.gz"
    download_checked "$url" "downloads/neo4j.tar.gz" "$url.sha256"
    tar -xzf downloads/neo4j.tar.gz -C "$NEO4J_DIR"
fi

CONF="$HOME_NEO/conf/neo4j.conf"
if ! grep -q 'iFrações' "$CONF"; then
    cp "$CONF" "$CONF.original"
    cat >> "$CONF" <<'EOF'

# ---- iFrações ----
# Só acessível nesta máquina
server.default_listen_address=127.0.0.1
# Memória moderada para conviver com o servidor web e o Ollama
server.memory.heap.initial_size=256m
server.memory.heap.max_size=512m
server.memory.pagecache.size=256m
EOF
fi

cat > "$NEO4J_DIR/env.sh" <<EOF
# Gerado por tools/neo4j/install.sh
export JAVA_HOME="$JAVA_HOME_SEL"
export NEO4J_HOME="$HOME_NEO"
export PATH="\$JAVA_HOME/bin:\$NEO4J_HOME/bin:\$PATH"
EOF
. "$NEO4J_DIR/env.sh"

if [ ! -d "$HOME_NEO/data/databases/neo4j" ]; then
    neo4j-admin dbms set-initial-password "$NEO4J_PASSWORD" >/dev/null
    say "Senha inicial do usuário neo4j definida."
else
    say "Base já existe — senha mantida (para trocar: no Neo4j Browser, ALTER CURRENT USER SET PASSWORD …)."
fi

rm -rf "$NEO4J_DIR/downloads"
say "Neo4j $NEO4J_VERSION instalado em $HOME_NEO"

if [ "$START" = 1 ]; then
    sh "$SCRIPT_DIR/start.sh"
fi

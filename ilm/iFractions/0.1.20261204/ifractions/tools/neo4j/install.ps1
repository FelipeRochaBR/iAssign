<#
  iFrações — instala o Neo4j Community (LTS) no Windows, sem precisar de administrador.

    powershell -ExecutionPolicy Bypass -File tools\neo4j\install.ps1
    powershell -ExecutionPolicy Bypass -File tools\neo4j\install.ps1 -Destino D:\neo4j -NaoIniciar

  Usa um OpenJDK 21 portátil (Microsoft Build of OpenJDK) só para o Neo4j.
  Todos os downloads são conferidos pelo SHA-256 publicado pelo fornecedor.
  Senha: variável NEO4J_PASSWORD ou a de app\application\config\neo4j.php.
#>
param(
    [string]$Destino = $(if ($env:NEO4J_DIR) { $env:NEO4J_DIR } else { 'C:\neo4j' }),
    [string]$Versao  = $(if ($env:NEO4J_VERSION) { $env:NEO4J_VERSION } else { '5.26.12' }),
    [switch]$NaoIniciar
)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$projeto = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$config  = Join-Path $projeto 'app\application\config\neo4j.php'
function Diz($m) { Write-Host "==> $m" -ForegroundColor Cyan }

function Baixar-Conferido($url, $arquivo, $urlHash) {
    Diz "Baixando $(Split-Path $arquivo -Leaf)…"
    Invoke-WebRequest -UseBasicParsing $url -OutFile $arquivo
    $tmp = "$arquivo.sha"
    Invoke-WebRequest -UseBasicParsing $urlHash -OutFile $tmp
    $esperado = ((Get-Content $tmp -Raw).Trim() -split '\s+')[0].ToLower()
    $obtido = (Get-FileHash $arquivo -Algorithm SHA256).Hash.ToLower()
    Remove-Item $tmp
    if ($esperado -ne $obtido) { throw "Checksum de $(Split-Path $arquivo -Leaf) não confere (esperado $esperado, obtido $obtido)." }
    Diz 'Checksum SHA-256 conferido.'
}

# ── Senha ────────────────────────────────────────────────────────────────────
$senha = $env:NEO4J_PASSWORD
if (-not $senha -and (Test-Path $config)) {
    $m = Select-String -Path $config -Pattern "neo4j_password'\]\s*=\s*getenv\('NEO4J_PASSWORD'\)\s*\?:\s*'([^']+)'"
    if ($m) { $senha = $m.Matches[0].Groups[1].Value }
}
if (-not $senha -or $senha.Length -lt 8) { throw 'Defina NEO4J_PASSWORD (mín. 8 caracteres) ou configure app\application\config\neo4j.php.' }

New-Item -ItemType Directory -Force $Destino, "$Destino\downloads" | Out-Null

# ── Java 21 portátil ─────────────────────────────────────────────────────────
$jdk = Get-ChildItem $Destino -Directory -ErrorAction SilentlyContinue | Where-Object Name -like 'jdk-21*' | Select-Object -First 1
if (-not $jdk) {
    $u = 'https://aka.ms/download-jdk/microsoft-jdk-21-windows-x64.zip'
    Baixar-Conferido $u "$Destino\downloads\jdk21.zip" "$u.sha256sum.txt"
    Expand-Archive "$Destino\downloads\jdk21.zip" -DestinationPath $Destino -Force
    $jdk = Get-ChildItem $Destino -Directory | Where-Object Name -like 'jdk-21*' | Select-Object -First 1
}
Diz "Java: $($jdk.FullName)"

# ── Neo4j ────────────────────────────────────────────────────────────────────
$home4j = Join-Path $Destino "neo4j-community-$Versao"
if (-not (Test-Path $home4j)) {
    $u = "https://dist.neo4j.org/neo4j-community-$Versao-windows.zip"
    Baixar-Conferido $u "$Destino\downloads\neo4j.zip" "$u.sha256"
    Expand-Archive "$Destino\downloads\neo4j.zip" -DestinationPath $Destino -Force
}
$conf = Join-Path $home4j 'conf\neo4j.conf'
if (-not (Select-String -Path $conf -Pattern 'iFra' -Quiet)) {
    Copy-Item $conf "$conf.original" -Force
    Add-Content -Path $conf -Encoding ASCII -Value @"

# ---- iFracoes ----
# So acessivel nesta maquina
server.default_listen_address=127.0.0.1
# Memoria moderada para conviver com o servidor web e o Ollama
server.memory.heap.initial_size=256m
server.memory.heap.max_size=512m
server.memory.pagecache.size=256m
"@
}

$env:JAVA_HOME = $jdk.FullName
$env:PATH = "$($jdk.FullName)\bin;$env:PATH"
if (-not (Test-Path (Join-Path $home4j 'data\databases\neo4j'))) {
    & "$home4j\bin\neo4j-admin.bat" dbms set-initial-password $senha | Out-Null
    Diz 'Senha inicial do usuário neo4j definida.'
} else {
    Diz 'Base já existe — senha mantida.'
}

# Atalho de dois cliques (janela visível; fechar = parar)
Set-Content -Path (Join-Path $Destino 'iniciar-neo4j.bat') -Encoding ASCII -Value @"
@echo off
rem Inicia o Neo4j do iFracoes (Java portatil). Feche esta janela para parar.
set "JAVA_HOME=$($jdk.FullName)"
set "PATH=%JAVA_HOME%\bin;%PATH%"
"$home4j\bin\neo4j.bat" console
"@
Remove-Item "$Destino\downloads" -Recurse -Force -ErrorAction SilentlyContinue
Diz "Neo4j $Versao instalado em $home4j"

if (-not $NaoIniciar) { & (Join-Path $PSScriptRoot 'start.ps1') -Destino $Destino }

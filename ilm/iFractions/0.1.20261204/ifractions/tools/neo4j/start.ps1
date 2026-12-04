<#
  iFrações — inicia em segundo plano o Neo4j instalado por install.ps1 e sincroniza o grafo.
    powershell -ExecutionPolicy Bypass -File tools\neo4j\start.ps1
  Para parar: tools\neo4j\stop.ps1
#>
param([string]$Destino = $(if ($env:NEO4J_DIR) { $env:NEO4J_DIR } else { 'C:\neo4j' }))
$ErrorActionPreference = 'Stop'
$projeto = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path

$jdk = Get-ChildItem $Destino -Directory -ErrorAction SilentlyContinue | Where-Object Name -like 'jdk-21*' | Select-Object -First 1
$home4j = Get-ChildItem $Destino -Directory -ErrorAction SilentlyContinue | Where-Object Name -like 'neo4j-community-*' | Sort-Object Name -Descending | Select-Object -First 1
if (-not $jdk -or -not $home4j) { throw "Neo4j não encontrado em $Destino. Rode: tools\neo4j\install.ps1" }

$ativo = $false
try { Invoke-WebRequest -UseBasicParsing http://127.0.0.1:7474 -TimeoutSec 2 | Out-Null; $ativo = $true } catch {}
if ($ativo) {
    Write-Host 'Neo4j já está em execução.'
} else {
    $env:JAVA_HOME = $jdk.FullName
    $env:PATH = "$($jdk.FullName)\bin;$env:PATH"
    $logs = Join-Path $home4j.FullName 'logs'
    Start-Process -FilePath (Join-Path $home4j.FullName 'bin\neo4j.bat') -ArgumentList 'console' -WindowStyle Hidden `
        -RedirectStandardOutput "$logs\console-out.log" -RedirectStandardError "$logs\console-err.log" | Out-Null
    Write-Host -NoNewline 'Aguardando o Neo4j responder'
    for ($i = 0; $i -lt 60; $i++) {
        Start-Sleep 2; Write-Host -NoNewline '.'
        try { Invoke-WebRequest -UseBasicParsing http://127.0.0.1:7474 -TimeoutSec 2 | Out-Null; $ativo = $true; break } catch {}
    }
    Write-Host ''
    if (-not $ativo) { throw "Neo4j não respondeu em 120 s — veja $logs\neo4j.log" }
}
Write-Host 'Neo4j em http://127.0.0.1:7474'

# Sincroniza o grafo (idempotente)
$php = (Get-Command php -ErrorAction SilentlyContinue).Source
if (-not $php -and (Test-Path 'C:\xampp\php\php.exe')) { $php = 'C:\xampp\php\php.exe' }
if ($php) {
    Push-Location (Join-Path $projeto 'app'); & $php index.php cli/neo4j sync; Pop-Location
} else {
    Write-Host 'PHP CLI não encontrado — sincronize depois com: php app/index.php cli/neo4j sync'
}

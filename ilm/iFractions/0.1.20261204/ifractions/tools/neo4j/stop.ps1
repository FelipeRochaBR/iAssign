<#
  iFrações — para o Neo4j iniciado por start.ps1 (Windows).
    powershell -ExecutionPolicy Bypass -File tools\neo4j\stop.ps1
#>
param([string]$Destino = $(if ($env:NEO4J_DIR) { $env:NEO4J_DIR } else { 'C:\neo4j' }))
$procs = Get-CimInstance Win32_Process -Filter "Name = 'java.exe'" |
    Where-Object { $_.CommandLine -like "*$Destino*" -and $_.CommandLine -like '*neo4j*' }
if (-not $procs) { Write-Host 'Neo4j não está em execução.'; return }
foreach ($p in $procs) { Stop-Process -Id $p.ProcessId -Force; Write-Host "Neo4j parado (pid $($p.ProcessId))." }

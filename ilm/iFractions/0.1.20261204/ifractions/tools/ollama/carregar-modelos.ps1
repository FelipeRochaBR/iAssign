# Carrega de uma só vez os modelos que o Tutor IA usa e mantém-nos em memória.
# Executar antes da aula:  powershell -ExecutionPolicy Bypass -File tools\ollama\carregar-modelos.ps1
# (guardado em UTF-8 sem acentos nas mensagens, para o Windows PowerShell 5.1)

$base = 'http://127.0.0.1:11434/api'

try {
    Invoke-RestMethod "$base/tags" -TimeoutSec 5 | Out-Null
} catch {
    Write-Host 'O Ollama nao esta em execucao. A iniciar...'
    Start-Process ollama -ArgumentList 'serve' -WindowStyle Hidden
    Start-Sleep -Seconds 8
}

# num_ctx igual ao ollama_num_ctx de application/config/llphant.php (valor diferente obriga a recarregar o modelo)
$modelos = @(
    @{ endpoint = 'generate'; body = @{ model = 'llama3.2:3b'; keep_alive = '8h'; options = @{ num_ctx = 4096 } } },
    @{ endpoint = 'embed';    body = @{ model = 'nomic-embed-text'; input = 'aquecimento'; keep_alive = '8h' } }
)

$falhas = 0
foreach ($m in $modelos) {
    $nome = $m.body.model
    Write-Host "A carregar $nome ..."
    try {
        Invoke-RestMethod "$base/$($m.endpoint)" -Method Post -ContentType 'application/json' -Body ($m.body | ConvertTo-Json -Depth 4) -TimeoutSec 600 | Out-Null
        Write-Host "  OK"
    } catch {
        Write-Host "  FALHOU: $($_.Exception.Message)"
        $falhas++
    }
}

& ollama ps
exit $falhas

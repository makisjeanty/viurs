param(
  [string]$ApiKey,
  [int]$DailyBudget = 90,
  [string]$SshHost = $env:HOSTINGER_SSH_HOST,
  [int]$SshPort = $(if ($env:HOSTINGER_SSH_PORT) { [int]$env:HOSTINGER_SSH_PORT } else { 65002 }),
  [string]$SshUser = $env:HOSTINGER_SSH_USER,
  [string]$KeyPath = "$env:USERPROFILE\.ssh\id_ed25519"
)

$ErrorActionPreference = 'Stop'

$ProjectRoot = Split-Path -Parent $PSScriptRoot
$EnvFile = Join-Path $ProjectRoot '.env'

if (Test-Path $EnvFile) {
  Get-Content $EnvFile | ForEach-Object {
    $line = $_.Trim()
    if (-not $line -or $line.StartsWith('#')) { return }
    $parts = $line -split '=', 2
    if ($parts.Count -ne 2) { return }
    $key = $parts[0].Trim()
    $val = $parts[1].Trim().Trim('"').Trim("'")
    if (-not [Environment]::GetEnvironmentVariable($key)) {
      [Environment]::SetEnvironmentVariable($key, $val)
    }
  }
}

if (-not $SshHost) { $SshHost = $env:HOSTINGER_SSH_HOST }
if (-not $SshUser) { $SshUser = $env:HOSTINGER_SSH_USER }
if ($env:HOSTINGER_SSH_PORT -and -not $PSBoundParameters.ContainsKey('SshPort')) {
  $SshPort = [int]$env:HOSTINGER_SSH_PORT
}

if (-not $SshHost) { throw 'HOSTINGER_SSH_HOST nao definido.' }
if (-not $SshUser) { throw 'HOSTINGER_SSH_USER nao definido.' }
if (-not (Test-Path $KeyPath)) { throw "Chave SSH nao encontrada em: $KeyPath" }

if (-not $ApiKey) {
  $sec = Read-Host -Prompt 'Cole a API Key da API-Football (nao sera exibida)' -AsSecureString
  $bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($sec)
  try {
    $ApiKey = [Runtime.InteropServices.Marshal]::PtrToStringAuto($bstr)
  } finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
  }
}

$ApiKey = ($ApiKey + '').Trim()
if (-not $ApiKey -or $ApiKey -match "['`"\r\n]") {
  throw 'API Key invalida ou vazia.'
}

$DailyBudget = [Math]::Max(1, [Math]::Min(10000, $DailyBudget))

$SecretsPhp = @"
<?php
return [
    'api_football_key' => '$ApiKey',
    'api_football_daily_budget' => $DailyBudget,
];
"@ -replace "`r`n", "`n"

Write-Host '==> Gravando secrets.php fora de public_html na Hostinger...'
$SecretsPhp | ssh -p $SshPort -i $KeyPath -o BatchMode=yes "$SshUser@$SshHost" 'mkdir -p ~/domains/viurs.com.br/data && chmod 750 ~/domains/viurs.com.br/data && cat > ~/domains/viurs.com.br/data/secrets.php && chmod 600 ~/domains/viurs.com.br/data/secrets.php && sqlite3 ~/domains/viurs.com.br/data/viurs.sqlite "DELETE FROM sports_cache;"'
if ($LASTEXITCODE -ne 0) {
  throw "Falha ao gravar secrets.php (exit code $LASTEXITCODE)."
}

Write-Host '==> Verificando /api/jogos.php em producao...'
$resp = curl.exe -sS --max-time 15 "https://viurs.com.br/api/jogos.php?refresh=1" 2>&1
if ($LASTEXITCODE -ne 0) {
  throw "Falha ao consultar https://viurs.com.br/api/jogos.php (curl exit $LASTEXITCODE): $resp"
}
try {
  $obj = $resp | ConvertFrom-Json
} catch {
  Write-Host 'Aviso: resposta nao-JSON recebida (possivel cache DNS local). A chave ja foi gravada no servidor.'
  exit 0
}
$gauchosCount = if ($obj.matches -and $obj.matches.gauchos) { $obj.matches.gauchos.Count } else { 0 }
$brasilCount = if ($obj.matches -and $obj.matches.brasil) { $obj.matches.brasil.Count } else { 0 }
Write-Host ("configured={0} | source={1} | has_live={2} | gauchos={3} | brasil={4}" -f $obj.configured, $obj.source, $obj.has_live, $gauchosCount, $brasilCount)

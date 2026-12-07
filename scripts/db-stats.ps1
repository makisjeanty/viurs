param(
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

$RemoteScript = @'
DB="$HOME/domains/viurs.com.br/data/viurs.sqlite"
if [ ! -f "$DB" ]; then
  echo "Banco nao encontrado em: $DB"
  exit 1
fi
echo "=== Arquivo SQLite ==="
ls -lh "$DB"
echo "=== Newsletter por status e origem ==="
sqlite3 -header -column "$DB" "SELECT status, origem, COUNT(*) AS total FROM newsletter_subscribers GROUP BY status, origem ORDER BY status, total DESC;"
echo "=== Mensagens de contato por status ==="
sqlite3 -header -column "$DB" "SELECT status, email_sent, COUNT(*) AS total FROM contact_messages GROUP BY status, email_sent ORDER BY status;"
'@

$RemoteScriptUnix = $RemoteScript -replace "`r`n", "`n"
$RemoteScriptUnix | ssh -p $SshPort -i $KeyPath -o BatchMode=yes "$SshUser@$SshHost" "bash -s"
if ($LASTEXITCODE -ne 0) {
  throw "Falha ao consultar estatisticas do banco (exit code $LASTEXITCODE)."
}

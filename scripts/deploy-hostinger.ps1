param(
  [string]$SshHost = $env:HOSTINGER_SSH_HOST,
  [int]$SshPort = $(if ($env:HOSTINGER_SSH_PORT) { [int]$env:HOSTINGER_SSH_PORT } else { 65002 }),
  [string]$SshUser = $env:HOSTINGER_SSH_USER,
  [string]$RemoteDir = $env:HOSTINGER_REMOTE_DIR,
  [string]$KeyPath = "$env:USERPROFILE\.ssh\id_ed25519",
  [switch]$DryRun,
  [switch]$SkipBuild
)

$ErrorActionPreference = 'Stop'

$ProjectRoot = Split-Path -Parent $PSScriptRoot
$EnvFile = Join-Path $ProjectRoot '.env'

# Carrega variáveis ausentes a partir do .env local (sem expor valores na saída)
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
if (-not $RemoteDir) { $RemoteDir = $env:HOSTINGER_REMOTE_DIR }
if ($env:HOSTINGER_SSH_PORT -and -not $PSBoundParameters.ContainsKey('SshPort')) {
  $SshPort = [int]$env:HOSTINGER_SSH_PORT
}

if (-not $SshHost) { throw 'HOSTINGER_SSH_HOST não definido (parâmetro -SshHost ou .env).' }
if (-not $SshUser) { throw 'HOSTINGER_SSH_USER não definido (parâmetro -SshUser ou .env).' }
if (-not $RemoteDir) { throw 'HOSTINGER_REMOTE_DIR não definido (parâmetro -RemoteDir ou .env).' }
if ($RemoteDir -match '^\s*/?\s*$') { throw 'HOSTINGER_REMOTE_DIR inválido.' }

if (-not $SkipBuild) {
  Write-Host '==> Executando build estático (npm run build)...'
  Push-Location $ProjectRoot
  try {
    npm run build
    if ($LASTEXITCODE -ne 0) { throw "Falha em npm run build (exit code $LASTEXITCODE)." }
  } finally {
    Pop-Location
  }
}

$DistDir = Join-Path $ProjectRoot 'dist'
if (-not (Test-Path $DistDir)) {
  throw "Diretório dist não encontrado em $DistDir"
}

# Gera dist/ads.txt automaticamente apenas se PUBLIC_ADSENSE_CLIENT válido estiver configurado
$AdSenseClient = ($env:PUBLIC_ADSENSE_CLIENT + '').Trim()
if ($AdSenseClient -match '^ca-pub-(\d+)$') {
  $PublisherId = "pub-$($Matches[1])"
  $AdsTxtPath = Join-Path $DistDir 'ads.txt'
  [System.IO.File]::WriteAllText($AdsTxtPath, "google.com, $PublisherId, DIRECT, f08c47fec0942fa0`n", [System.Text.UTF8Encoding]::new($false))
  Write-Host '==> dist/ads.txt gerado a partir de PUBLIC_ADSENSE_CLIENT.'
}

if (-not (Test-Path $KeyPath)) {
  throw "Chave SSH não encontrada em: $KeyPath"
}

Write-Host "==> Alvo Hostinger: $SshUser@${SshHost}:$SshPort -> $RemoteDir"

if ($DryRun) {
  $fileCount = (Get-ChildItem -Path $DistDir -Recurse -File).Count
  Write-Host "==> [DryRun] Build verificado ($fileCount arquivos em dist/). Nenhum arquivo foi enviado."
  exit 0
}

$Timestamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$ArchiveName = "viurs-dist-$Timestamp.tar.gz"
$LocalArchive = Join-Path $env:TEMP $ArchiveName
$RemoteArchive = "/tmp/$ArchiveName"

try {
  Write-Host '==> Compactando dist/ em arquivo temporário...'
  tar -czf $LocalArchive -C $DistDir .
  if ($LASTEXITCODE -ne 0) { throw "Falha ao compactar dist/ (exit code $LASTEXITCODE)." }

  Write-Host '==> Enviando pacote via SCP para Hostinger...'
  scp -P $SshPort -i $KeyPath -o StrictHostKeyChecking=accept-new $LocalArchive "$SshUser@${SshHost}:$RemoteArchive"
  if ($LASTEXITCODE -ne 0) { throw "Falha no SCP (exit code $LASTEXITCODE)." }

  Write-Host '==> Extraindo pacote no diretorio remoto...'
  $SqReplacement = "'" + '"' + "'" + '"' + "'"
  $SafeRemoteDir = $RemoteDir.Replace("'", $SqReplacement)
  $SafeRemoteArchive = $RemoteArchive.Replace("'", $SqReplacement)
  $RemoteCommand = "mkdir -p '$SafeRemoteDir' && rm -f '$SafeRemoteDir/default.php' && tar -xzf '$SafeRemoteArchive' -C '$SafeRemoteDir' && rm -f '$SafeRemoteArchive'"

  ssh -p $SshPort -i $KeyPath -o StrictHostKeyChecking=accept-new "$SshUser@$SshHost" $RemoteCommand
  if ($LASTEXITCODE -ne 0) { throw "Falha na extracao remota via SSH (exit code $LASTEXITCODE)." }

  Write-Host '==> Deploy concluido com sucesso!'
} finally {
  if (Test-Path $LocalArchive) {
    Remove-Item -Path $LocalArchive -Force -ErrorAction SilentlyContinue
  }
}

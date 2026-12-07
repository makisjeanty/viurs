<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(403);
    echo 'Acesso proibido.';
    exit;
}

function viurs_get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $envPath = getenv('VIURS_DB_PATH');
    $dbPath = is_string($envPath) && trim($envPath) !== ''
        ? trim($envPath)
        : dirname(__DIR__, 2) . '/data/viurs.sqlite';

    $dataDir = dirname($dbPath);
    if (!is_dir($dataDir)) {
        if (!@mkdir($dataDir, 0750, true) && !is_dir($dataDir)) {
            throw new RuntimeException('Não foi possível criar o diretório de dados.');
        }
    }

    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA busy_timeout = 5000;');

    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS contact_messages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nome TEXT NOT NULL,
  email TEXT NOT NULL,
  assunto TEXT NOT NULL,
  mensagem TEXT NOT NULL,
  ip_hash TEXT NOT NULL,
  user_agent TEXT,
  email_sent INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'novo',
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS newsletter_subscribers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL UNIQUE,
  nome TEXT,
  cidade_rs TEXT,
  origem TEXT NOT NULL DEFAULT 'site',
  lgpd_consent INTEGER NOT NULL DEFAULT 1,
  lgpd_consent_at TEXT NOT NULL DEFAULT (datetime('now')),
  ip_hash TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'ativo',
  unsubscribe_token TEXT NOT NULL UNIQUE,
  created_at TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE INDEX IF NOT EXISTS idx_contact_messages_created_at
  ON contact_messages(created_at DESC);

CREATE INDEX IF NOT EXISTS idx_contact_messages_ip_created
  ON contact_messages(ip_hash, created_at);

CREATE INDEX IF NOT EXISTS idx_newsletter_status_created
  ON newsletter_subscribers(status, created_at DESC);

CREATE INDEX IF NOT EXISTS idx_newsletter_ip_created
  ON newsletter_subscribers(ip_hash, created_at);

CREATE TABLE IF NOT EXISTS sports_cache (
  cache_key TEXT PRIMARY KEY,
  payload TEXT NOT NULL,
  has_live INTEGER NOT NULL DEFAULT 0,
  fetched_at TEXT NOT NULL,
  expires_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS sports_quota (
  quota_date TEXT PRIMARY KEY,
  requests_used INTEGER NOT NULL DEFAULT 0,
  last_status INTEGER,
  last_error TEXT,
  updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
SQL);

    return $pdo;
}

function viurs_get_secrets(): array
{
    $secrets = [];
    $secretsPath = dirname(__DIR__, 2) . '/data/secrets.php';
    if (is_file($secretsPath)) {
        $loaded = require $secretsPath;
        if (is_array($loaded)) {
            $secrets = $loaded;
        }
    }

    $envKey = getenv('API_FOOTBALL_KEY');
    if (is_string($envKey) && trim($envKey) !== '') {
        $secrets['api_football_key'] = trim($envKey);
    } elseif (isset($secrets['api_football_key'])) {
        $secrets['api_football_key'] = trim((string)$secrets['api_football_key']);
    } else {
        $secrets['api_football_key'] = '';
    }

    $envBudget = getenv('API_FOOTBALL_DAILY_BUDGET');
    if (is_string($envBudget) && ctype_digit(trim($envBudget))) {
        $secrets['api_football_daily_budget'] = max(1, (int)trim($envBudget));
    } elseif (isset($secrets['api_football_daily_budget'])) {
        $secrets['api_football_daily_budget'] = max(1, (int)$secrets['api_football_daily_budget']);
    } else {
        $secrets['api_football_daily_budget'] = 90;
    }

    return $secrets;
}

function viurs_ip_hash(): string
{
    $forwarded = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    if ($forwarded !== '') {
        $parts = explode(',', $forwarded);
        $ip = trim($parts[0]);
    } else {
        $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    }

    if ($ip === '') {
        $ip = '0.0.0.0';
    }

    return hash('sha256', 'viurs-rs-v1|' . $ip);
}

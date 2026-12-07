PRAGMA journal_mode = WAL;
PRAGMA foreign_keys = ON;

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

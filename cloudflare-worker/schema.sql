CREATE TABLE IF NOT EXISTS players (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  fortnite_username TEXT NOT NULL,
  payment_method TEXT NOT NULL CHECK (payment_method IN ('MTN MoMo', 'Telecel Cash')),
  transaction_reference TEXT NOT NULL UNIQUE,
  payment_status TEXT NOT NULL DEFAULT 'pending'
    CHECK (payment_status IN ('pending', 'verified', 'rejected')),
  created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now'))
);

CREATE INDEX IF NOT EXISTS idx_players_created_at ON players(created_at DESC);
CREATE INDEX IF NOT EXISTS idx_players_status ON players(payment_status);

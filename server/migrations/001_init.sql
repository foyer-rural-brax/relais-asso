-- Schéma initial. Les identifiants des tables métier sont des UUID générés côté client ou serveur.
CREATE TABLE users (
  id          TEXT PRIMARY KEY,
  email       TEXT NOT NULL UNIQUE COLLATE NOCASE,
  first_name  TEXT NOT NULL,
  last_name   TEXT NOT NULL,
  role        TEXT NOT NULL CHECK (role IN ('animateur','correspondant','admin')),
  pepsup_id   TEXT,
  active      INTEGER NOT NULL DEFAULT 1,
  created_at  TEXT NOT NULL
);

CREATE TABLE login_codes (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id     TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  code_hash   TEXT NOT NULL,
  expires_at  TEXT NOT NULL,
  attempts    INTEGER NOT NULL DEFAULT 0,
  used_at     TEXT,
  created_at  TEXT NOT NULL
);

-- Limitation de débit : une ligne par demande de code (clé = e-mail ou IP).
CREATE TABLE auth_throttle (
  key         TEXT NOT NULL,
  at          TEXT NOT NULL
);
CREATE INDEX idx_auth_throttle ON auth_throttle(key, at);

-- Un appareil = une session longue. Seul le hachage du jeton est stocké.
CREATE TABLE devices (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id      TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  token_hash   TEXT NOT NULL UNIQUE,
  label        TEXT,
  created_at   TEXT NOT NULL,
  last_seen_at TEXT NOT NULL,
  expires_at   TEXT NOT NULL,
  revoked_at   TEXT
);

CREATE TABLE activities (
  id         TEXT PRIMARY KEY,
  name       TEXT NOT NULL,
  category   TEXT NOT NULL DEFAULT '',
  season     TEXT NOT NULL DEFAULT '',
  pepsup_ref TEXT
);

-- Qui anime / suit quelle activité.
CREATE TABLE activity_users (
  activity_id TEXT NOT NULL REFERENCES activities(id) ON DELETE CASCADE,
  user_id     TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  PRIMARY KEY (activity_id, user_id)
);

-- Inscrits à une activité (données minimales : nom et prénom, RGPD).
CREATE TABLE members (
  id          TEXT PRIMARY KEY,
  activity_id TEXT NOT NULL REFERENCES activities(id) ON DELETE CASCADE,
  first_name  TEXT NOT NULL,
  last_name   TEXT NOT NULL,
  pepsup_id   TEXT
);
CREATE INDEX idx_members_activity ON members(activity_id);

-- Une séance d'activité (exposée comme « sessions » dans l'API, « meetings » ici pour éviter la confusion avec l'authentification).
CREATE TABLE meetings (
  id          TEXT PRIMARY KEY,
  activity_id TEXT NOT NULL REFERENCES activities(id) ON DELETE CASCADE,
  date        TEXT NOT NULL,
  created_by  TEXT REFERENCES users(id),
  created_at  TEXT NOT NULL,
  UNIQUE (activity_id, date)
);

CREATE TABLE attendances (
  id          TEXT PRIMARY KEY,
  meeting_id  TEXT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
  member_id   TEXT NOT NULL REFERENCES members(id) ON DELETE CASCADE,
  present     INTEGER NOT NULL,
  updated_at  TEXT NOT NULL,
  UNIQUE (meeting_id, member_id)
);

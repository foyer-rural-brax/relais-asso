-- Schéma initial (décisions 0007, 0011, 0015, 0016, 0017). Les identifiants des tables métier sont des UUID générés côté client ou
-- serveur. Dates : horodatages en ISO 8601 UTC, date d'une session en AAAA-MM-JJ.
--
-- Les migrations sont en ajout seul à partir de la première mise en service ; jusque-là ce fichier peut être modifié
-- (décision 0012). Pas de BEGIN, COMMIT ni PRAGMA : le Migrator ouvre la transaction et contrôle les clés étrangères.
--
-- Historique conservé : les clés étrangères des données de présence sont en RESTRICT (aucune suppression en
-- cascade). Une personne ne se supprime pas, elle s'anonymise ; une inscription terminée reçoit left_at.

-- Une personne = un contact Peps'up (animateur, référent, correspondant, administrateur ou simple inscrit). Seules
-- les personnes qui administrent ou tiennent un rôle sur une activité peuvent se connecter. external_id (identifiant
-- dans l'outil du foyer, ex. Peps'up) est vide
-- seulement avant le rapprochement par e-mail (administrateur d'amorçage créé à la main).
-- L'e-mail est propre à la personne (il sert à la connexion). Une personne inscrite par un membre de sa famille n'en a
-- pas : contact_id désigne ce proche, qu'on joint à sa place (décision 0015).
CREATE TABLE people (
  id          TEXT PRIMARY KEY,
  external_id TEXT UNIQUE,
  first_name  TEXT NOT NULL,
  last_name   TEXT NOT NULL,
  email       TEXT UNIQUE COLLATE NOCASE,
  phone       TEXT,
  contact_id  TEXT REFERENCES people(id) ON DELETE RESTRICT CHECK (contact_id <> id),
  is_admin    INTEGER NOT NULL DEFAULT 0 CHECK (is_admin IN (0, 1)),
  active      INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1)),
  created_at  TEXT NOT NULL
);

CREATE TABLE login_codes (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  person_id   TEXT NOT NULL REFERENCES people(id) ON DELETE CASCADE,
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

-- Un appareil = une session de connexion longue. Seul le hachage du jeton est stocké.
CREATE TABLE devices (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  person_id    TEXT NOT NULL REFERENCES people(id) ON DELETE CASCADE,
  token_hash   TEXT NOT NULL UNIQUE,
  label        TEXT,
  created_at   TEXT NOT NULL,
  last_seen_at TEXT NOT NULL,
  expires_at   TEXT NOT NULL,
  revoked_at   TEXT
);
CREATE INDEX idx_devices_person ON devices(person_id);

-- Clé d'API : accès d'un agent ou d'un script au nom d'une personne (décision 0013). Elle a au plus les droits de sa
-- personne, évalués à chaque requête ; scope « read » = lecture seule. Seul le hachage est stocké ; key_prefix
-- (début du jeton, non secret) sert à la reconnaître dans la liste. expires_at vide = sans expiration.
CREATE TABLE api_keys (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  person_id    TEXT NOT NULL REFERENCES people(id) ON DELETE CASCADE,
  key_hash     TEXT NOT NULL UNIQUE,
  key_prefix   TEXT NOT NULL,
  label        TEXT NOT NULL,
  scope        TEXT NOT NULL CHECK (scope IN ('read', 'write')),
  created_at   TEXT NOT NULL,
  last_used_at TEXT,
  expires_at   TEXT,
  revoked_at   TEXT
);
CREATE INDEX idx_api_keys_person ON api_keys(person_id);

-- Saison (décision 0017) : la suivante se prépare pendant que la saison active se déroule. Au plus une saison active et
-- une en préparation.
CREATE TABLE seasons (
  id        TEXT PRIMARY KEY,
  label     TEXT NOT NULL UNIQUE,  -- ex. « 2027-2028 »
  starts_on TEXT NOT NULL CHECK (starts_on GLOB '[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]'),
  ends_on   TEXT NOT NULL CHECK (ends_on GLOB '[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]' AND ends_on > starts_on),
  status    TEXT NOT NULL CHECK (status IN ('preparation', 'active', 'closed'))
);
CREATE UNIQUE INDEX idx_seasons_open ON seasons(status) WHERE status <> 'closed';

-- Une activité est permanente et créée dans l'application ; ses créneaux et ses rôles sont propres à une saison.
CREATE TABLE activities (
  id         TEXT PRIMARY KEY,
  name       TEXT NOT NULL,
  category   TEXT NOT NULL DEFAULT '',
  description TEXT NOT NULL DEFAULT '',
  -- Séances pendant les vacances scolaires et les jours fériés : non par défaut.
  runs_school_holidays INTEGER NOT NULL DEFAULT 0 CHECK (runs_school_holidays IN (0, 1)),
  runs_public_holidays INTEGER NOT NULL DEFAULT 0 CHECK (runs_public_holidays IN (0, 1)),
  -- « fixed » : créneaux à jour et heures fixes. « weekly » : cours à horaire individuel, une feuille par semaine (0016).
  recurrence TEXT NOT NULL DEFAULT 'fixed' CHECK (recurrence IN ('fixed', 'weekly'))
);

-- Créneau d'une activité pour une saison : il porte les inscrits et l'offre reliée. Jour et heures (locales, HH:MM, sans
-- passer minuit) ; tous vides si et seulement si l'activité est hebdomadaire (déclencheurs ci-dessous, décision 0016).
-- Proposé par l'équipe, validé par le correspondant (décision 0017) ; seul un créneau « approved » sert.
CREATE TABLE slots (
  id              TEXT PRIMARY KEY,
  activity_id     TEXT NOT NULL REFERENCES activities(id) ON DELETE RESTRICT,
  season_id       TEXT NOT NULL REFERENCES seasons(id) ON DELETE RESTRICT,
  label           TEXT NOT NULL DEFAULT '',
  weekday         INTEGER CHECK (weekday BETWEEN 1 AND 7),  -- 1 = lundi
  start_time      TEXT CHECK (start_time GLOB '[0-2][0-9]:[0-5][0-9]'),
  end_time        TEXT CHECK (end_time GLOB '[0-2][0-9]:[0-5][0-9]' AND end_time > start_time),
  external_offer  TEXT,  -- offre reliée dans l'outil du foyer (Peps'up : nom du produit)
  -- NULL = comme l'activité ; 0 ou 1 = forcé pour ce créneau.
  runs_school_holidays INTEGER CHECK (runs_school_holidays IN (0, 1)),
  runs_public_holidays INTEGER CHECK (runs_public_holidays IN (0, 1)),
  status          TEXT NOT NULL DEFAULT 'proposed' CHECK (status IN ('proposed', 'approved', 'rejected')),
  review_comment  TEXT NOT NULL DEFAULT '',
  reviewed_by     TEXT REFERENCES people(id) ON DELETE RESTRICT,
  reviewed_at     TEXT,
  UNIQUE (season_id, external_offer),
  CHECK ((weekday IS NULL) = (start_time IS NULL) AND (weekday IS NULL) = (end_time IS NULL))
);
CREATE TRIGGER slots_recurrence_insert BEFORE INSERT ON slots
WHEN (NEW.weekday IS NULL) <> ((SELECT recurrence FROM activities WHERE id = NEW.activity_id) = 'weekly')
BEGIN SELECT RAISE(ABORT, 'jour et heures incompatibles avec la récurrence de l''activité'); END;
CREATE TRIGGER slots_recurrence_update BEFORE UPDATE OF weekday, activity_id ON slots
WHEN (NEW.weekday IS NULL) <> ((SELECT recurrence FROM activities WHERE id = NEW.activity_id) = 'weekly')
BEGIN SELECT RAISE(ABORT, 'jour et heures incompatibles avec la récurrence de l''activité'); END;
CREATE TRIGGER activities_recurrence_update BEFORE UPDATE OF recurrence ON activities
WHEN NEW.recurrence <> OLD.recurrence AND EXISTS (SELECT 1 FROM slots WHERE activity_id = OLD.id)
BEGIN SELECT RAISE(ABORT, 'la récurrence ne change pas tant que l''activité a des créneaux'); END;
-- Réglages de l'association (ex. school_zone : zone des vacances scolaires, C par défaut).
CREATE TABLE settings (
  key    TEXT PRIMARY KEY,
  value  TEXT NOT NULL
);
CREATE INDEX idx_slots_activity ON slots(activity_id);

-- Participation d'une personne à un créneau, venue de Peps'up. left_at renseigné = a quitté le créneau.
CREATE TABLE enrollments (
  id         TEXT PRIMARY KEY,
  slot_id    TEXT NOT NULL REFERENCES slots(id) ON DELETE RESTRICT,
  person_id  TEXT NOT NULL REFERENCES people(id) ON DELETE RESTRICT,
  left_at    TEXT,
  UNIQUE (slot_id, person_id)
);
CREATE INDEX idx_enrollments_person ON enrollments(person_id);

-- Rôle d'une personne sur une activité pour une saison (vaut pour tous ses créneaux). Propre à l'application : la
-- synchronisation n'y touche jamais. Au moins un animateur ou référent et un correspondant par activité : contrôle
-- applicatif, pas une contrainte SQL (elle empêcherait de remplacer le dernier titulaire).
CREATE TABLE activity_roles (
  season_id   TEXT NOT NULL REFERENCES seasons(id) ON DELETE RESTRICT,
  activity_id TEXT NOT NULL REFERENCES activities(id) ON DELETE CASCADE,
  person_id   TEXT NOT NULL REFERENCES people(id) ON DELETE CASCADE,
  role        TEXT NOT NULL CHECK (role IN ('animateur', 'referent', 'correspondant')),
  PRIMARY KEY (season_id, activity_id, person_id, role)
);
CREATE INDEX idx_activity_roles_person ON activity_roles(person_id);

-- Session : une date réelle d'un créneau (« séance » dans le cahier des charges) ; pour une activité « weekly », une
-- semaine, datée de son lundi. Annulée : aucun pointage ; « à rattraper » tant qu'aucune session ne la désigne.
CREATE TABLE sessions (
  id          TEXT PRIMARY KEY,
  slot_id     TEXT NOT NULL REFERENCES slots(id) ON DELETE RESTRICT,
  date        TEXT NOT NULL CHECK (date GLOB '[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]'),
  created_by  TEXT REFERENCES people(id) ON DELETE RESTRICT,
  created_at  TEXT NOT NULL,
  -- Appel terminé : qui l'a validé et quand. Vide = appel en cours.
  validated_by TEXT REFERENCES people(id) ON DELETE RESTRICT,
  validated_at TEXT,
  cancelled_at  TEXT,
  cancelled_by  TEXT REFERENCES people(id) ON DELETE RESTRICT,
  cancel_reason TEXT NOT NULL DEFAULT '' CHECK (cancel_reason = '' OR cancelled_at IS NOT NULL),
  to_make_up    INTEGER NOT NULL DEFAULT 0 CHECK (to_make_up IN (0, 1) AND (to_make_up = 0 OR cancelled_at IS NOT NULL)),
  -- Sur la séance de rattrapage (même créneau, vérifié par le service).
  makes_up_session_id TEXT UNIQUE REFERENCES sessions(id) ON DELETE RESTRICT CHECK (makes_up_session_id <> id),
  UNIQUE (slot_id, date)
);

-- Présence d'une inscription à une session. status NULL = non renseigné ; « no_class » (pas de cours) et « cancelled »
-- (annulé, à rattraper tant que made_up_on est vide) sont réservés aux activités « weekly » (vérifié par le service). L'inscription doit être celle du créneau de la session (vérifié par
-- le service de synchronisation).
CREATE TABLE attendances (
  id             TEXT PRIMARY KEY,
  session_id     TEXT NOT NULL REFERENCES sessions(id) ON DELETE RESTRICT,
  enrollment_id  TEXT NOT NULL REFERENCES enrollments(id) ON DELETE RESTRICT,
  status         TEXT CHECK (status IN ('present', 'absent', 'no_class', 'cancelled')),
  made_up_on     TEXT CHECK (made_up_on IS NULL OR (status IS 'cancelled'
                   AND made_up_on GLOB '[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]')),
  updated_at     TEXT NOT NULL,
  updated_by     TEXT REFERENCES people(id) ON DELETE RESTRICT,
  UNIQUE (session_id, enrollment_id)
);
CREATE INDEX idx_attendances_enrollment ON attendances(enrollment_id);

-- Trace des corrections (cahier § 7) : toute valeur remplacée, et toute présence ajoutée à un appel déjà validé. La
-- première saisie n'y figure pas (son auteur est sur la présence). changed_at = réception par le serveur. Tenue par
-- déclencheurs : aucun chemin d'écriture ne l'évite. Une saisie rejouée à l'identique n'ajoute rien.
CREATE TABLE attendance_history (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  attendance_id  TEXT NOT NULL REFERENCES attendances(id) ON DELETE RESTRICT,
  old_status     TEXT,
  new_status     TEXT,
  old_made_up_on TEXT,
  new_made_up_on TEXT,
  changed_by     TEXT REFERENCES people(id) ON DELETE RESTRICT,
  changed_at     TEXT NOT NULL
);
CREATE INDEX idx_attendance_history_attendance ON attendance_history(attendance_id);
CREATE TRIGGER attendances_history_update AFTER UPDATE OF status, made_up_on ON attendances
WHEN (OLD.status IS NOT NEW.status OR OLD.made_up_on IS NOT NEW.made_up_on)
  AND (OLD.status IS NOT NULL OR (SELECT validated_at FROM sessions WHERE id = NEW.session_id) IS NOT NULL)
BEGIN
  INSERT INTO attendance_history (attendance_id, old_status, new_status, old_made_up_on, new_made_up_on, changed_by, changed_at)
  VALUES (NEW.id, OLD.status, NEW.status, OLD.made_up_on, NEW.made_up_on, NEW.updated_by, NEW.updated_at);
END;
CREATE TRIGGER attendances_history_insert AFTER INSERT ON attendances
WHEN NEW.status IS NOT NULL AND (SELECT validated_at FROM sessions WHERE id = NEW.session_id) IS NOT NULL
BEGIN
  INSERT INTO attendance_history (attendance_id, new_status, new_made_up_on, changed_by, changed_at)
  VALUES (NEW.id, NEW.status, NEW.made_up_on, NEW.updated_by, NEW.updated_at);
END;

-- Non-inscrits présents (cahier § 11) : lignes libres, hors du référentiel des personnes. person_id seulement si
-- la personne est un contact Peps'up connu.
CREATE TABLE guest_attendances (
  id          TEXT PRIMARY KEY,
  session_id  TEXT NOT NULL REFERENCES sessions(id) ON DELETE RESTRICT,
  first_name  TEXT NOT NULL,
  last_name   TEXT NOT NULL,
  comment     TEXT NOT NULL DEFAULT '',
  person_id   TEXT REFERENCES people(id) ON DELETE RESTRICT,
  created_at  TEXT NOT NULL
);
CREATE INDEX idx_guest_attendances_session ON guest_attendances(session_id);

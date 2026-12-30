-- ActiveRecord test schema for SQLite.
-- SqliteTestDatabase builds a file from this script in the system temporary directory
-- once per test process; the db-sqlite suite's shared cases read and write that file.
-- Same tables and rows as scripts/mysql/database.sql.

CREATE TABLE departments (
  department_id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
  name VARCHAR(255) NOT NULL,
  description TEXT NULL,
  active INTEGER NOT NULL DEFAULT 0,
  sort_key INTEGER NOT NULL DEFAULT 0
);

INSERT INTO departments (department_id, name, description, active, sort_key) VALUES
(1, 'Facilities', NULL, 0, 1),
(2, 'Marketing', NULL, 1, 2),
(3, 'Sales', NULL, 0, 3),
(4, 'Human resources', NULL, 1, 4),
(5, '+GX Service', NULL, 1, 5),
(6, 'Services', NULL, 1, 6),
(7, 'Logistics', NULL, 1, 7),
(8, 'Research and Development', NULL, 1, 8);

CREATE TABLE department_sections (
  department_id INTEGER NOT NULL,
  section_id INTEGER NOT NULL,
  sort_key INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (department_id, section_id)
);

INSERT INTO department_sections (department_id, section_id, sort_key) VALUES
(1, 1, 1),
(1, 2, 2),
(2, 3, 3),
(2, 4, 4),
(2, 5, 5);

CREATE TABLE simple_users (
  username VARCHAR(255) NOT NULL PRIMARY KEY
);

INSERT INTO simple_users (username) VALUES
('tom'), ('matt'), ('greg'), ('mickey'), ('brad'), ('zach'), ('ian'), ('lola'), ('david'), ('sam');

CREATE TABLE blogs (
  blog_id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
  blog_name VARCHAR(255) NOT NULL,
  blog_author VARCHAR(255) NOT NULL
);

INSERT INTO blogs (blog_id, blog_name, blog_author) VALUES
(1, 'personal blog', 'personal blog');

CREATE TABLE users (
  username VARCHAR(40) NOT NULL PRIMARY KEY,
  password VARCHAR(40) DEFAULT NULL,
  email VARCHAR(40) DEFAULT NULL,
  first_name VARCHAR(40) DEFAULT NULL,
  last_name VARCHAR(40) DEFAULT NULL,
  job_title VARCHAR(40) DEFAULT NULL,
  work_phone VARCHAR(40) DEFAULT NULL,
  work_fax VARCHAR(40) DEFAULT NULL,
  active INTEGER DEFAULT 1,
  department_id INTEGER NULL,
  salutation VARCHAR(40) DEFAULT NULL,
  hint_question VARCHAR(40) DEFAULT NULL,
  hint_answer VARCHAR(40) DEFAULT NULL
);

INSERT INTO users VALUES ('admin', '123456', 'Joe.Dalton@somewhere.com', 'Joe', 'Dalton', 'Ceo', '+1 234 567890', '+1 234 567890', 1, 1, 'Dear', 'fav color', 'red');

CREATE TABLE upsert_test (
  upsert_id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
  username VARCHAR(100) NOT NULL,
  score INTEGER NOT NULL DEFAULT 0,
  note VARCHAR(100) DEFAULT NULL,
  CONSTRAINT uq_upsert_test_username UNIQUE (username)
);

CREATE TABLE lock_articles (
  article_id INTEGER NOT NULL,
  title VARCHAR(100) NOT NULL,
  body VARCHAR(255),
  revision INTEGER,
  PRIMARY KEY (article_id)
);

CREATE TABLE default_items (
  item_id INTEGER NOT NULL,
  label VARCHAR(20) DEFAULT 'draft',
  quoted_label VARCHAR(20) DEFAULT 'it''s',
  amount INTEGER DEFAULT 3,
  price DECIMAL(6,2) DEFAULT -1.5,
  made_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  plain_note VARCHAR(20),
  PRIMARY KEY (item_id)
);

CREATE TABLE stamp_notes (
  note_id INTEGER NOT NULL,
  title VARCHAR(100) NOT NULL,
  created_at INTEGER,
  updated_at INTEGER,
  deleted_at INTEGER,
  PRIMARY KEY (note_id)
);

CREATE TABLE stamp_events (
  event_id INTEGER NOT NULL,
  title VARCHAR(100) NOT NULL,
  created_at TIMESTAMP,
  updated_at TIMESTAMP,
  deleted_at TIMESTAMP,
  PRIMARY KEY (event_id)
);

CREATE TABLE cast_items (
  item_id INTEGER NOT NULL,
  item_name VARCHAR(50) NOT NULL,
  item_status VARCHAR(10) NOT NULL DEFAULT 'active',
  priority INTEGER,
  created_at TIMESTAMP,
  settings VARCHAR(255),
  note VARCHAR(50) DEFAULT 'none',
  PRIMARY KEY (item_id)
);

CREATE TABLE rel_teams (
  team_id INTEGER NOT NULL,
  team_name VARCHAR(20) NOT NULL,
  PRIMARY KEY (team_id)
);

CREATE TABLE rel_skills (
  skill_id INTEGER NOT NULL,
  skill_name VARCHAR(20) NOT NULL,
  PRIMARY KEY (skill_id)
);

CREATE TABLE rel_players (
  player_id INTEGER NOT NULL,
  team_id INTEGER,
  player_name VARCHAR(20) NOT NULL,
  is_active INTEGER NOT NULL DEFAULT 1,
  score INTEGER,
  PRIMARY KEY (player_id),
  CONSTRAINT fk_rel_players_team FOREIGN KEY (team_id) REFERENCES rel_teams (team_id)
);

CREATE TABLE rel_profiles (
  player_id INTEGER NOT NULL,
  bio VARCHAR(50),
  PRIMARY KEY (player_id),
  CONSTRAINT fk_rel_profiles_player FOREIGN KEY (player_id) REFERENCES rel_players (player_id)
);

CREATE TABLE rel_player_skills (
  player_id INTEGER NOT NULL,
  skill_id INTEGER NOT NULL,
  PRIMARY KEY (player_id, skill_id),
  CONSTRAINT fk_rel_ps_player FOREIGN KEY (player_id) REFERENCES rel_players (player_id),
  CONSTRAINT fk_rel_ps_skill FOREIGN KEY (skill_id) REFERENCES rel_skills (skill_id)
);

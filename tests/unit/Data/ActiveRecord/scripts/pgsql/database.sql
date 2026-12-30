-- ActiveRecord test schema for PostgreSQL.
-- Loaded into the prado_unitest database as prado_unitest by .github/scripts/setup-pgsql.sh.
-- That script creates the database with the C locale: the ordering tests expect a binary
-- sort, in which '+GX Service' comes before every letter.
-- Same tables and rows as scripts/mysql/database.sql.

DROP TABLE IF EXISTS departments CASCADE;
CREATE TABLE departments (
  department_id BIGSERIAL NOT NULL,
  name VARCHAR(255) NOT NULL,
  description TEXT NULL,
  active BOOLEAN NOT NULL DEFAULT FALSE,
  sort_key SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (department_id)
);

INSERT INTO departments (department_id, name, description, active, sort_key) VALUES
(1, 'Facilities', NULL, FALSE, 1),
(2, 'Marketing', NULL, TRUE, 2),
(3, 'Sales', NULL, FALSE, 3),
(4, 'Human resources', NULL, TRUE, 4),
(5, '+GX Service', NULL, TRUE, 5),
(6, 'Services', NULL, TRUE, 6),
(7, 'Logistics', NULL, TRUE, 7),
(8, 'Research and Development', NULL, TRUE, 8);
SELECT setval('departments_department_id_seq', 8);

DROP TABLE IF EXISTS department_sections CASCADE;
CREATE TABLE department_sections (
  department_id BIGINT NOT NULL,
  section_id BIGINT NOT NULL,
  sort_key SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (department_id, section_id)
);

INSERT INTO department_sections (department_id, section_id, sort_key) VALUES
(1, 1, 1),
(1, 2, 2),
(2, 3, 3),
(2, 4, 4),
(2, 5, 5);

DROP TABLE IF EXISTS simple_users CASCADE;
CREATE TABLE simple_users (
  username VARCHAR(255) NOT NULL,
  PRIMARY KEY (username)
);

INSERT INTO simple_users (username) VALUES
('tom'), ('matt'), ('greg'), ('mickey'), ('brad'), ('zach'), ('ian'), ('lola'), ('david'), ('sam');

DROP TABLE IF EXISTS blogs CASCADE;
CREATE TABLE blogs (
  blog_id BIGSERIAL NOT NULL,
  blog_name VARCHAR(255) NOT NULL,
  blog_author VARCHAR(255) NOT NULL,
  PRIMARY KEY (blog_id)
);

INSERT INTO blogs (blog_id, blog_name, blog_author) VALUES
(1, 'personal blog', 'personal blog');
SELECT setval('blogs_blog_id_seq', 1);

DROP TABLE IF EXISTS users CASCADE;
CREATE TABLE users (
  username VARCHAR(40) NOT NULL,
  password VARCHAR(40) DEFAULT NULL,
  email VARCHAR(40) DEFAULT NULL,
  first_name VARCHAR(40) DEFAULT NULL,
  last_name VARCHAR(40) DEFAULT NULL,
  job_title VARCHAR(40) DEFAULT NULL,
  work_phone VARCHAR(40) DEFAULT NULL,
  work_fax VARCHAR(40) DEFAULT NULL,
  active BOOLEAN DEFAULT TRUE,
  department_id BIGINT NULL,
  salutation VARCHAR(40) DEFAULT NULL,
  hint_question VARCHAR(40) DEFAULT NULL,
  hint_answer VARCHAR(40) DEFAULT NULL,
  PRIMARY KEY (username)
);

INSERT INTO users VALUES ('admin', '123456', 'Joe.Dalton@somewhere.com', 'Joe', 'Dalton', 'Ceo', '+1 234 567890', '+1 234 567890', TRUE, 1, 'Dear', 'fav color', 'red');

DROP TABLE IF EXISTS upsert_test CASCADE;
CREATE TABLE upsert_test (
  upsert_id SERIAL NOT NULL,
  username VARCHAR(100) NOT NULL,
  score INTEGER NOT NULL DEFAULT 0,
  note VARCHAR(100) DEFAULT NULL,
  PRIMARY KEY (upsert_id),
  CONSTRAINT uq_upsert_test_username UNIQUE (username)
);

DROP TABLE IF EXISTS lock_articles CASCADE;
CREATE TABLE lock_articles (
  article_id INTEGER NOT NULL,
  title VARCHAR(100) NOT NULL,
  body VARCHAR(255),
  revision INTEGER,
  PRIMARY KEY (article_id)
);

DROP TABLE IF EXISTS default_items CASCADE;
CREATE TABLE default_items (
  item_id INTEGER NOT NULL,
  label VARCHAR(20) DEFAULT 'draft',
  quoted_label VARCHAR(20) DEFAULT 'it''s',
  amount INTEGER DEFAULT 3,
  price NUMERIC(6,2) DEFAULT -1.5,
  made_at TIMESTAMP DEFAULT now(),
  plain_note VARCHAR(20),
  PRIMARY KEY (item_id)
);

DROP TABLE IF EXISTS stamp_notes CASCADE;
CREATE TABLE stamp_notes (
  note_id INTEGER NOT NULL,
  title VARCHAR(100) NOT NULL,
  created_at INTEGER,
  updated_at INTEGER,
  deleted_at INTEGER,
  PRIMARY KEY (note_id)
);

DROP TABLE IF EXISTS stamp_events CASCADE;
CREATE TABLE stamp_events (
  event_id INTEGER NOT NULL,
  title VARCHAR(100) NOT NULL,
  created_at TIMESTAMP(0),
  updated_at TIMESTAMP(0),
  deleted_at TIMESTAMP(0),
  PRIMARY KEY (event_id)
);

DROP TABLE IF EXISTS cast_items CASCADE;
CREATE TABLE cast_items (
  item_id INTEGER NOT NULL,
  item_name VARCHAR(50) NOT NULL,
  item_status VARCHAR(10) NOT NULL DEFAULT 'active',
  priority INTEGER,
  created_at TIMESTAMP(0),
  settings JSONB,
  note VARCHAR(50) DEFAULT 'none',
  PRIMARY KEY (item_id)
);

DROP TABLE IF EXISTS rel_player_skills CASCADE;

DROP TABLE IF EXISTS rel_profiles CASCADE;

DROP TABLE IF EXISTS rel_players CASCADE;

DROP TABLE IF EXISTS rel_skills CASCADE;

DROP TABLE IF EXISTS rel_teams CASCADE;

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

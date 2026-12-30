-- ActiveRecord test schema for Microsoft SQL Server.
-- Loaded into the prado_unitest database by .github/scripts/setup-sqlsrv.sh (sqlcmd).
-- Requires SQL Server 2016+ for DROP TABLE IF EXISTS.
-- Same tables and rows as scripts/mysql/database.sql.

DROP TABLE IF EXISTS departments;
CREATE TABLE departments (
  department_id BIGINT NOT NULL IDENTITY(1,1),
  name VARCHAR(255) NOT NULL,
  description VARCHAR(MAX) NULL,
  active BIT NOT NULL DEFAULT 0,
  sort_key SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (department_id)
);
GO

SET IDENTITY_INSERT departments ON;
INSERT INTO departments (department_id, name, description, active, sort_key) VALUES
(1, 'Facilities', NULL, 0, 1),
(2, 'Marketing', NULL, 1, 2),
(3, 'Sales', NULL, 0, 3),
(4, 'Human resources', NULL, 1, 4),
(5, '+GX Service', NULL, 1, 5),
(6, 'Services', NULL, 1, 6),
(7, 'Logistics', NULL, 1, 7),
(8, 'Research and Development', NULL, 1, 8);
SET IDENTITY_INSERT departments OFF;
GO

DROP TABLE IF EXISTS department_sections;
CREATE TABLE department_sections (
  department_id BIGINT NOT NULL,
  section_id BIGINT NOT NULL,
  sort_key SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (department_id, section_id)
);
GO

INSERT INTO department_sections (department_id, section_id, sort_key) VALUES
(1, 1, 1),
(1, 2, 2),
(2, 3, 3),
(2, 4, 4),
(2, 5, 5);
GO

DROP TABLE IF EXISTS simple_users;
CREATE TABLE simple_users (
  username VARCHAR(255) NOT NULL,
  PRIMARY KEY (username)
);
GO

INSERT INTO simple_users (username) VALUES
('tom'), ('matt'), ('greg'), ('mickey'), ('brad'), ('zach'), ('ian'), ('lola'), ('david'), ('sam');
GO

DROP TABLE IF EXISTS blogs;
CREATE TABLE blogs (
  blog_id BIGINT NOT NULL IDENTITY(1,1),
  blog_name VARCHAR(255) NOT NULL,
  blog_author VARCHAR(255) NOT NULL,
  PRIMARY KEY (blog_id)
);
GO

SET IDENTITY_INSERT blogs ON;
INSERT INTO blogs (blog_id, blog_name, blog_author) VALUES
(1, 'personal blog', 'personal blog');
SET IDENTITY_INSERT blogs OFF;
GO

DROP TABLE IF EXISTS users;
CREATE TABLE users (
  username VARCHAR(40) NOT NULL,
  password VARCHAR(40) NULL,
  email VARCHAR(40) NULL,
  first_name VARCHAR(40) NULL,
  last_name VARCHAR(40) NULL,
  job_title VARCHAR(40) NULL,
  work_phone VARCHAR(40) NULL,
  work_fax VARCHAR(40) NULL,
  active BIT DEFAULT 1,
  department_id BIGINT NULL,
  salutation VARCHAR(40) NULL,
  hint_question VARCHAR(40) NULL,
  hint_answer VARCHAR(40) NULL,
  PRIMARY KEY (username)
);
GO

INSERT INTO users VALUES ('admin', '123456', 'Joe.Dalton@somewhere.com', 'Joe', 'Dalton', 'Ceo', '+1 234 567890', '+1 234 567890', 1, 1, 'Dear', 'fav color', 'red');
GO

DROP TABLE IF EXISTS upsert_test;
CREATE TABLE upsert_test (
  upsert_id INT NOT NULL IDENTITY(1,1),
  username VARCHAR(100) NOT NULL,
  score INT NOT NULL DEFAULT 0,
  note VARCHAR(100) NULL,
  PRIMARY KEY (upsert_id),
  CONSTRAINT uq_upsert_test_username UNIQUE (username)
);
GO

DROP TABLE IF EXISTS lock_articles;
CREATE TABLE lock_articles (
  article_id INT NOT NULL,
  title VARCHAR(100) NOT NULL,
  body VARCHAR(255) NULL,
  revision INT NULL,
  PRIMARY KEY (article_id)
);
GO

DROP TABLE IF EXISTS default_items;
CREATE TABLE default_items (
  item_id INT NOT NULL,
  label VARCHAR(20) DEFAULT 'draft',
  quoted_label VARCHAR(20) DEFAULT 'it''s',
  amount INT DEFAULT 3,
  price DECIMAL(6,2) DEFAULT -1.5,
  made_at DATETIME2(0) DEFAULT GETDATE(),
  plain_note VARCHAR(20),
  PRIMARY KEY (item_id)
);
GO

DROP TABLE IF EXISTS stamp_notes;
CREATE TABLE stamp_notes (
  note_id INT NOT NULL,
  title VARCHAR(100) NOT NULL,
  created_at INT NULL,
  updated_at INT NULL,
  deleted_at INT NULL,
  PRIMARY KEY (note_id)
);
GO

DROP TABLE IF EXISTS stamp_events;
CREATE TABLE stamp_events (
  event_id INT NOT NULL,
  title VARCHAR(100) NOT NULL,
  created_at DATETIME2(0) NULL,
  updated_at DATETIME2(0) NULL,
  deleted_at DATETIME2(0) NULL,
  PRIMARY KEY (event_id)
);
GO

DROP TABLE IF EXISTS cast_items;
CREATE TABLE cast_items (
  item_id INT NOT NULL,
  item_name VARCHAR(50) NOT NULL,
  item_status VARCHAR(10) NOT NULL DEFAULT 'active',
  priority INT NULL,
  created_at DATETIME2(0) NULL,
  settings VARCHAR(255) NULL,
  note VARCHAR(50) DEFAULT 'none',
  PRIMARY KEY (item_id)
);
GO

DROP TABLE IF EXISTS rel_player_skills;
GO

DROP TABLE IF EXISTS rel_profiles;
GO

DROP TABLE IF EXISTS rel_players;
GO

DROP TABLE IF EXISTS rel_skills;
GO

DROP TABLE IF EXISTS rel_teams;
GO

CREATE TABLE rel_teams (
  team_id INT NOT NULL,
  team_name VARCHAR(20) NOT NULL,
  PRIMARY KEY (team_id)
);
GO

CREATE TABLE rel_skills (
  skill_id INT NOT NULL,
  skill_name VARCHAR(20) NOT NULL,
  PRIMARY KEY (skill_id)
);
GO

CREATE TABLE rel_players (
  player_id INT NOT NULL,
  team_id INT NULL,
  player_name VARCHAR(20) NOT NULL,
  is_active INT NOT NULL DEFAULT 1,
  score INT NULL,
  PRIMARY KEY (player_id),
  CONSTRAINT fk_rel_players_team FOREIGN KEY (team_id) REFERENCES rel_teams (team_id)
);
GO

CREATE TABLE rel_profiles (
  player_id INT NOT NULL,
  bio VARCHAR(50) NULL,
  PRIMARY KEY (player_id),
  CONSTRAINT fk_rel_profiles_player FOREIGN KEY (player_id) REFERENCES rel_players (player_id)
);
GO

CREATE TABLE rel_player_skills (
  player_id INT NOT NULL,
  skill_id INT NOT NULL,
  PRIMARY KEY (player_id, skill_id),
  CONSTRAINT fk_rel_ps_player FOREIGN KEY (player_id) REFERENCES rel_players (player_id),
  CONSTRAINT fk_rel_ps_skill FOREIGN KEY (skill_id) REFERENCES rel_skills (skill_id)
);
GO

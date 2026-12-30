-- ActiveRecord test schema for MySQL and MariaDB.
-- Loaded into the prado_unitest database by .github/scripts/setup-mysql.sh.
-- Cut from the PRADO framework tests/initdb_mysql.sql, with the `order` columns renamed to `sort_key`
-- and `Users` to `users` so the same fixture exists in every dialect: these are the tables the tests under
-- tests/unit/Data/ActiveRecord/DbSpecific/Mysql read and write. scripts/<driver>/database.sql holds the same tables for the other drivers.

DROP TABLE IF EXISTS `departments`;
CREATE TABLE `departments` (
  `department_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_key` SMALLINT(3) NOT NULL DEFAULT 0,
  PRIMARY KEY (`department_id`)
)
AUTO_INCREMENT=1
ENGINE = INNODB
CHARACTER SET utf8 COLLATE utf8_general_ci;

INSERT INTO `departments` (`department_id`, `name`, `description`, `active`, `sort_key`) VALUES
(1, 'Facilities', NULL, 0, 1),
(2, 'Marketing', NULL, 1, 2),
(3, 'Sales', NULL, 0, 3),
(4, 'Human resources', NULL, 1, 4),
(5, '+GX Service', NULL, 1, 5),
(6, 'Services', NULL, 1, 6),
(7, 'Logistics', NULL, 1, 7),
(8, 'Research and Development', NULL, 1, 8);

DROP TABLE IF EXISTS `department_sections`;
CREATE TABLE `department_sections` (
  `department_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `section_id` BIGINT UNSIGNED NOT NULL,
  `sort_key` SMALLINT(3) NOT NULL DEFAULT 0,
  PRIMARY KEY (`department_id`, `section_id`)
)
AUTO_INCREMENT=1
ENGINE = INNODB
CHARACTER SET utf8 COLLATE utf8_general_ci;

INSERT INTO `department_sections` (`department_id`, `section_id`, `sort_key`) VALUES
(1, 1, 1),
(1, 2, 2),
(2, 3, 3),
(2, 4, 4),
(2, 5, 5);

DROP TABLE IF EXISTS `simple_users`;
CREATE TABLE `simple_users` (
  `username` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`username`)
)
AUTO_INCREMENT=1
ENGINE = INNODB
CHARACTER SET utf8 COLLATE utf8_general_ci;

INSERT INTO `simple_users` VALUES
('tom'),
('matt'),
('greg'),
('mickey'),
('brad'),
('zach'),
('ian'),
('lola'),
('david'),
('sam');

DROP TABLE IF EXISTS `blogs`;
CREATE TABLE `blogs` (
  `blog_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `blog_name` VARCHAR(255) NOT NULL,
  `blog_author` VARCHAR(255) NOT NULL,
  PRIMARY KEY (`blog_id`)
)
AUTO_INCREMENT=1
ENGINE = INNODB
CHARACTER SET utf8 COLLATE utf8_general_ci;

INSERT INTO blogs (blog_id, blog_name, blog_author) VALUES
(1, 'personal blog', 'personal blog');

DROP TABLE IF EXISTS `baserecordtest`;
CREATE TABLE `baserecordtest` (
  `baserecordtest_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  PRIMARY KEY (`baserecordtest_id`)
)
AUTO_INCREMENT=1
ENGINE = INNODB
CHARACTER SET utf8 COLLATE utf8_general_ci;

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `username` varchar(40) NOT NULL,
  `password` varchar(40) default NULL,
  `email` varchar(40) default NULL,
  `first_name` varchar(40) default NULL,
  `last_name` varchar(40) default NULL,
  `job_title` varchar(40) default NULL,
  `work_phone` varchar(40) default NULL,
  `work_fax` varchar(40) default NULL,
  `active` tinyint(1) default 1,
  `department_id` BIGINT UNSIGNED NULL,
  `salutation` varchar(40) default NULL,
  `hint_question` varchar(40) default NULL,
  `hint_answer` varchar(40) default NULL,
  PRIMARY KEY  (`username`)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;

INSERT INTO users VALUES('admin', '123456', 'Joe.Dalton@somewhere.com', 'Joe', 'Dalton', 'Ceo', '+1 234 567890', '+1 234 567890', 1, 1, 'Dear', 'fav color', 'red');

DROP TABLE IF EXISTS `teams`;
CREATE TABLE `teams` (
  `name` varchar(50) NOT NULL,
  `location` varchar(50) NOT NULL,
  PRIMARY KEY  (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `players`;
CREATE TABLE `players` (
  `player_id` bigint(10) NOT NULL AUTO_INCREMENT,
  `age` SMALLINT(3) NOT NULL,
  `team` varchar(50) NOT NULL,
  `skills` bigint(10) NOT NULL,
  `profile` bigint(10) NOT NULL,
  PRIMARY KEY  (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `profiles`;
CREATE TABLE `profiles` (
  `profile_id` bigint(10) NOT NULL AUTO_INCREMENT,
  `salary` SMALLINT(3) NOT NULL,
  `player` bigint(10) NOT NULL ,
  PRIMARY KEY  (`profile_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `skills`;
CREATE TABLE `skills` (
  `skill_id` bigint(10) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  PRIMARY KEY  (`skill_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `upsert_test`;
CREATE TABLE `upsert_test` (
  `upsert_id` INT NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(100) NOT NULL,
  `score` INT NOT NULL DEFAULT 0,
  `note` VARCHAR(100) NULL,
  PRIMARY KEY (`upsert_id`),
  UNIQUE KEY `uq_upsert_test_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `lock_articles`;
CREATE TABLE `lock_articles` (
  `article_id` INT NOT NULL,
  `title` VARCHAR(100) NOT NULL,
  `body` VARCHAR(255) NULL,
  `revision` INT NULL,
  PRIMARY KEY (`article_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `default_items`;
CREATE TABLE default_items (
  item_id INT NOT NULL,
  label VARCHAR(20) DEFAULT 'draft',
  quoted_label VARCHAR(20) DEFAULT 'it''s',
  amount INT DEFAULT 3,
  price DECIMAL(6,2) DEFAULT -1.5,
  made_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  plain_note VARCHAR(20),
  PRIMARY KEY (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `stamp_notes`;
CREATE TABLE `stamp_notes` (
  `note_id` INT NOT NULL,
  `title` VARCHAR(100) NOT NULL,
  `created_at` INT NULL,
  `updated_at` INT NULL,
  `deleted_at` INT NULL,
  PRIMARY KEY (`note_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS `stamp_events`;
CREATE TABLE `stamp_events` (
  `event_id` INT NOT NULL,
  `title` VARCHAR(100) NOT NULL,
  `created_at` DATETIME NULL,
  `updated_at` DATETIME NULL,
  `deleted_at` DATETIME NULL,
  PRIMARY KEY (`event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS cast_items;
CREATE TABLE cast_items (
  item_id INT NOT NULL,
  item_name VARCHAR(50) NOT NULL,
  item_status VARCHAR(10) NOT NULL DEFAULT 'active',
  priority INT NULL,
  created_at DATETIME NULL,
  settings JSON NULL,
  note VARCHAR(50) DEFAULT 'none',
  PRIMARY KEY (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

DROP TABLE IF EXISTS rel_player_skills;

DROP TABLE IF EXISTS rel_profiles;

DROP TABLE IF EXISTS rel_players;

DROP TABLE IF EXISTS rel_skills;

DROP TABLE IF EXISTS rel_teams;

CREATE TABLE rel_teams (
  team_id INT NOT NULL,
  team_name VARCHAR(20) NOT NULL,
  PRIMARY KEY (team_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE rel_skills (
  skill_id INT NOT NULL,
  skill_name VARCHAR(20) NOT NULL,
  PRIMARY KEY (skill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE rel_players (
  player_id INT NOT NULL,
  team_id INT,
  player_name VARCHAR(20) NOT NULL,
  is_active INT NOT NULL DEFAULT 1,
  score INT,
  PRIMARY KEY (player_id),
  CONSTRAINT fk_rel_players_team FOREIGN KEY (team_id) REFERENCES rel_teams (team_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE rel_profiles (
  player_id INT NOT NULL,
  bio VARCHAR(50),
  PRIMARY KEY (player_id),
  CONSTRAINT fk_rel_profiles_player FOREIGN KEY (player_id) REFERENCES rel_players (player_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE rel_player_skills (
  player_id INT NOT NULL,
  skill_id INT NOT NULL,
  PRIMARY KEY (player_id, skill_id),
  CONSTRAINT fk_rel_ps_player FOREIGN KEY (player_id) REFERENCES rel_players (player_id),
  CONSTRAINT fk_rel_ps_skill FOREIGN KEY (skill_id) REFERENCES rel_skills (skill_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

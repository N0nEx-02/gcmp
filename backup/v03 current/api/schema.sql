CREATE DATABASE IF NOT EXISTS gamecreators
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE gamecreators;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(32) NOT NULL,
  email VARCHAR(254) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  bio VARCHAR(1000) NOT NULL DEFAULT '',
  profile_image_path VARCHAR(2048) NOT NULL DEFAULT '',
  website_url VARCHAR(2048) NOT NULL DEFAULT '',
  social_url VARCHAR(2048) NOT NULL DEFAULT '',
  role ENUM('user', 'admin') NOT NULL DEFAULT 'user',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS games (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  creator_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(120) NOT NULL,
  slug VARCHAR(140) NOT NULL,
  description TEXT NOT NULL,
  category VARCHAR(40) NOT NULL,
  game_url VARCHAR(2048) NOT NULL,
  cover_url VARCHAR(2048) NOT NULL DEFAULT '',
  download_url VARCHAR(2048) NOT NULL DEFAULT '',
  download_path VARCHAR(2048) NOT NULL DEFAULT '',
  custom_url VARCHAR(2048) NOT NULL DEFAULT '',
  custom_label VARCHAR(60) NOT NULL DEFAULT '',
  status ENUM('pending', 'published', 'rejected', 'hidden') NOT NULL DEFAULT 'pending',
  moderation_note VARCHAR(500) NOT NULL DEFAULT '',
  moderated_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_games_slug (slug),
  KEY idx_games_status_created (status, created_at),
  KEY idx_games_creator_status (creator_id, status),
  KEY idx_games_category_status (category, status),
  CONSTRAINT fk_games_creator FOREIGN KEY (creator_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_games_moderator FOREIGN KEY (moderated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reviews (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  game_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  body VARCHAR(2000) NOT NULL DEFAULT '',
  status ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reviews_game_user (game_id, user_id),
  KEY idx_reviews_game_status (game_id, status, created_at),
  CONSTRAINT fk_reviews_game FOREIGN KEY (game_id) REFERENCES games (id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS comments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  game_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  body VARCHAR(2000) NOT NULL,
  status ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_comments_game_status (game_id, status, created_at),
  CONSTRAINT fk_comments_game FOREIGN KEY (game_id) REFERENCES games (id) ON DELETE CASCADE,
  CONSTRAINT fk_comments_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS favorites (
  user_id BIGINT UNSIGNED NOT NULL,
  game_id BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, game_id),
  KEY idx_favorites_game (game_id),
  CONSTRAINT fk_favorites_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_favorites_game FOREIGN KEY (game_id) REFERENCES games (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS follows (
  follower_id BIGINT UNSIGNED NOT NULL,
  creator_id BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (follower_id, creator_id),
  KEY idx_follows_creator (creator_id),
  CONSTRAINT fk_follows_follower FOREIGN KEY (follower_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_follows_creator FOREIGN KEY (creator_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT chk_follows_not_self CHECK (follower_id <> creator_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reports (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reporter_id BIGINT UNSIGNED NOT NULL,
  target_type ENUM('game', 'review', 'comment') NOT NULL,
  target_id BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(1000) NOT NULL,
  status ENUM('open', 'resolved', 'dismissed') NOT NULL DEFAULT 'open',
  reviewed_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_reports_status_created (status, created_at),
  KEY idx_reports_target (target_type, target_id),
  CONSTRAINT fk_reports_reporter FOREIGN KEY (reporter_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_reports_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS forum_threads (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(120) NOT NULL,
  category ENUM('General', 'Showcase', 'Help', 'Feedback', 'Announcements') NOT NULL DEFAULT 'General',
  body TEXT NOT NULL,
  status ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
  is_locked TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_forum_threads_status_created (status, created_at),
  KEY idx_forum_threads_category_status (category, status, created_at),
  CONSTRAINT fk_forum_threads_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS forum_replies (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  thread_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  status ENUM('visible', 'hidden') NOT NULL DEFAULT 'visible',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_forum_replies_thread_status_created (thread_id, status, created_at),
  CONSTRAINT fk_forum_replies_thread FOREIGN KEY (thread_id) REFERENCES forum_threads (id) ON DELETE CASCADE,
  CONSTRAINT fk_forum_replies_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO users (username, email, password_hash, bio)
VALUES (
  'gc_catalog_seed',
  'catalog-seed@gamecreators.invalid',
  '!disabled-login!',
  'Official picks from the GameCreators catalog.'
)
ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id);

SET @gc_catalog_creator_id = LAST_INSERT_ID();

INSERT IGNORE INTO games
  (creator_id, title, slug, description, category, game_url, status)
VALUES
  (@gc_catalog_creator_id, 'Dungeon Blade', 'seed-dungeon-blade', 'A compact fantasy action RPG. Explore the dungeon, face its dangers, and see how far your blade can take you.', 'Action', '../dungeon-blade-action-rpg.html', 'published'),
  (@gc_catalog_creator_id, 'RailRush', 'seed-railrush', 'A train-track puzzle game. Plan a safe route through the switchyard and keep every train moving.', 'Puzzle', '../Puzzle/railrush_puzzle_game.html', 'published'),
  (@gc_catalog_creator_id, 'Fidget Rush', 'seed-fidget-rush', 'A quick arcade game built for short, lively play sessions.', 'Arcade', '../fidget-rush.html', 'published'),
  (@gc_catalog_creator_id, 'Crimson Horde', 'seed-crimson-horde', 'A bullet-heaven roguelike. Survive the horde, grow stronger, and make it through the next wave.', 'Roguelike', '../survivor/crimson-horde-roguelike.html', 'published'),
  (@gc_catalog_creator_id, '2S Sprint', 'seed-2s-sprint', 'A fast platforming challenge that rewards quick reactions and careful timing.', 'Platformer', '../d2platform.html', 'published'),
  (@gc_catalog_creator_id, 'Geometric Merge', 'seed-geometric-merge', 'A casual shape-merging puzzle. Combine pieces, make space, and aim for a new high score.', 'Puzzle', '../game.html', 'published'),
  (@gc_catalog_creator_id, 'Chibi Sprite Studio', 'seed-chibi-sprite-studio', 'A creative tool for building a small chibi RPG character sprite.', 'Creative', '../chibi-rpg-sprite-creator.html', 'published'),
  (@gc_catalog_creator_id, 'Neon Dash', 'seed-neon-dash', 'A neon-lit platformer about quick movement and keeping your momentum.', 'Platformer', '../nd/index%20(2).html', 'published');

-- After registering your account, run this once to grant it administrator access:
-- UPDATE users SET role = 'admin' WHERE email = 'you@example.com';

-- LABSAY PDF 2.0 Database Schema
-- MySQL 8.0+

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';
SET time_zone = '+00:00';

DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `files`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
  `id`           INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `name`         VARCHAR(120)     NOT NULL,
  `email`        VARCHAR(191)     NOT NULL,
  `password`     VARCHAR(255)     NOT NULL,
  `role`         ENUM('user','admin') NOT NULL DEFAULT 'user',
  `avatar`       VARCHAR(255)     DEFAULT NULL,
  `storage_used` BIGINT UNSIGNED  NOT NULL DEFAULT 0,
  `storage_limit` BIGINT UNSIGNED NOT NULL DEFAULT 536870912, -- 512 MB
  `is_active`    TINYINT(1)       NOT NULL DEFAULT 1,
  `created_at`   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `files` (
  `id`            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `user_id`       INT UNSIGNED     NOT NULL,
  `original_name` VARCHAR(255)     NOT NULL,
  `stored_name`   VARCHAR(255)     NOT NULL,
  `file_size`     BIGINT UNSIGNED  NOT NULL DEFAULT 0,
  `page_count`    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `tool_used`     VARCHAR(50)      NOT NULL DEFAULT 'upload',
  `is_deleted`    TINYINT(1)       NOT NULL DEFAULT 0,
  `created_at`    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_files_user` (`user_id`, `is_deleted`),
  KEY `idx_files_created` (`created_at`),
  CONSTRAINT `fk_files_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `activity_logs` (
  `id`         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED  NOT NULL,
  `action`     VARCHAR(100)  NOT NULL,
  `detail`     VARCHAR(500)  DEFAULT NULL,
  `ip_address` VARCHAR(45)   DEFAULT NULL,
  `created_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_activity_user` (`user_id`),
  KEY `idx_activity_created` (`created_at`),
  CONSTRAINT `fk_activity_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- Default admin account (password: Admin@123)
INSERT INTO `users` (`name`, `email`, `password`, `role`) VALUES
('Admin', 'admin@labsay.com', '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

-- LABSAY PDF 2.0 Migration SQL

-- Add last_login to users
ALTER TABLE `users` ADD COLUMN `last_login` DATETIME DEFAULT NULL AFTER `storage_limit`;

-- Settings table
CREATE TABLE IF NOT EXISTS `settings` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `key`        VARCHAR(50)  NOT NULL,
  `value`      TEXT         DEFAULT NULL,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_settings_key` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sessions table (for tracking active logins if needed)
CREATE TABLE IF NOT EXISTS `sessions` (
  `id`         VARCHAR(191) NOT NULL,
  `user_id`    INT UNSIGNED NOT NULL,
  `ip_address` VARCHAR(45)  DEFAULT NULL,
  `user_agent` TEXT         DEFAULT NULL,
  `last_activity` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sessions_user` (`user_id`),
  CONSTRAINT `fk_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default settings
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES
('site_name', 'LABSAY PDF 2.0'),
('max_upload_size', '52428800'), -- 50 MB
('allowed_tools', 'merge,split,compress,rotate,jpg-to-pdf,pdf-to-jpg,watermark,protect,unlock'),
('gs_path', 'gs');

-- Ensure indexes
ALTER TABLE `files` ADD INDEX IF NOT EXISTS `idx_files_tool` (`tool_used`);

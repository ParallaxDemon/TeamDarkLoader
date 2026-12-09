-- TeamDark paid Admin tenant controls
-- Import this only if the hosting DB user cannot CREATE TABLE at runtime.

CREATE TABLE IF NOT EXISTS app_tenant_settings (
  app_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  maintenance_enabled TINYINT(1) NOT NULL DEFAULT 0,
  maintenance_message VARCHAR(180) NOT NULL DEFAULT 'API under maintenance',
  key_pattern VARCHAR(96) NOT NULL DEFAULT 'Team-Dark-{RANDOM}',
  key_random_length TINYINT UNSIGNED NOT NULL DEFAULT 16,
  updated_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_tenant_updated_by(updated_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

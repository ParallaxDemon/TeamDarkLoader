-- Team Dark Panel Store / Razorpay rental orders.
-- Runtime code creates this table automatically; this file is provided for explicit deployments.
CREATE TABLE IF NOT EXISTS panel_store_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_token CHAR(64) NOT NULL UNIQUE,
  plan_months TINYINT UNSIGNED NOT NULL,
  amount_paise INT UNSIGNED NOT NULL,
  status ENUM('pending','failed','expired','fulfilled') NOT NULL DEFAULT 'pending',
  razorpay_mode ENUM('test','live') NOT NULL DEFAULT 'test',
  razorpay_qr_id VARCHAR(80) NULL UNIQUE,
  qr_image_url VARCHAR(500) NOT NULL DEFAULT '',
  payment_id VARCHAR(80) NULL UNIQUE,
  app_id BIGINT UNSIGNED NULL,
  referral_id BIGINT UNSIGNED NULL,
  qr_expires_at DATETIME NULL,
  paid_at DATETIME NULL,
  rental_expires_at DATETIME NULL,
  last_error VARCHAR(240) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_panel_store_status(status),
  INDEX idx_panel_store_created(created_at),
  INDEX idx_panel_store_referral(referral_id),
  INDEX idx_panel_store_app(app_id),
  INDEX idx_panel_store_expiry(rental_expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

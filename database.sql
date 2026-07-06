SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','quality','employee','viewer') NOT NULL DEFAULT 'employee',
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO users (name, email, password_hash, role, active)
VALUES ('Administrator', 'admin@example.com', '$2y$12$TWVduvAjy0HiKvgkGpNR9e40WklvEvc33sQMhm8KCziuC0C9czcxa', 'admin', 1)
ON DUPLICATE KEY UPDATE email = email;

CREATE TABLE IF NOT EXISTS standorte (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  kuerzel VARCHAR(20) NOT NULL,
  adresse VARCHAR(255) NULL,
  aktiv TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_standorte_kuerzel (kuerzel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO standorte (name, kuerzel, adresse, aktiv)
VALUES
('Wunstorf', 'WUN', 'Wunstorf', 1),
('Hannover', 'HAN', 'Hannover', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), adresse = VALUES(adresse), aktiv = VALUES(aktiv);

CREATE TABLE IF NOT EXISTS user_standorte (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  standort_id INT UNSIGNED NOT NULL,
  standort_role ENUM('admin','standortleiter','quality','employee','viewer') NOT NULL DEFAULT 'employee',
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user_standort (user_id, standort_id),
  INDEX idx_user_standorte_standort (standort_id),
  CONSTRAINT fk_user_standorte_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_user_standorte_standort FOREIGN KEY (standort_id) REFERENCES standorte(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO user_standorte (user_id, standort_id, standort_role, is_default)
SELECT u.id, s.id, 'admin', CASE WHEN s.kuerzel = 'WUN' THEN 1 ELSE 0 END
FROM users u
JOIN standorte s ON s.kuerzel IN ('WUN','HAN')
WHERE u.email = 'admin@example.com';

CREATE TABLE IF NOT EXISTS customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  type ENUM('customer','supplier','internal') NOT NULL DEFAULT 'customer',
  contact_name VARCHAR(190) NULL,
  contact_email VARCHAR(190) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claims (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  standort_id INT UNSIGNED NULL,
  claim_number VARCHAR(40) NOT NULL UNIQUE,
  claim_type ENUM('customer','supplier','internal') NOT NULL DEFAULT 'customer',
  partner_name VARCHAR(190) NOT NULL,
  article_number VARCHAR(120) NULL,
  article_name VARCHAR(190) NULL,
  quantity_affected DECIMAL(12,2) NULL,
  delivery_date DATE NULL,
  claim_date DATE NOT NULL,
  priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  status ENUM('new','in_progress','waiting','overdue','closed','rejected','archived') NOT NULL DEFAULT 'new',
  short_description VARCHAR(255) NOT NULL,
  problem_description TEXT NULL,
  responsible_user_id INT UNSIGNED NULL,
  source_module VARCHAR(50) NULL,
  source_type VARCHAR(50) NULL,
  source_id INT UNSIGNED NULL,
  source_number VARCHAR(100) NULL,
  source_url VARCHAR(500) NULL,
  created_by INT UNSIGNED NOT NULL,
  closed_by INT UNSIGNED NULL,
  closed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_status (status),
  INDEX idx_priority (priority),
  INDEX idx_claim_date (claim_date),
  INDEX idx_claims_standort (standort_id),
  CONSTRAINT fk_claims_standort FOREIGN KEY (standort_id) REFERENCES standorte(id) ON DELETE SET NULL,
  CONSTRAINT fk_claims_responsible FOREIGN KEY (responsible_user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_claims_created_by FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_claims_closed_by FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claim_steps (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  claim_id INT UNSIGNED NOT NULL,
  step_key ENUM('D1','D2','D3','D4','D5','D6','D7','D8') NOT NULL,
  title VARCHAR(190) NOT NULL,
  description TEXT NULL,
  content MEDIUMTEXT NULL,
  status ENUM('open','in_progress','done') NOT NULL DEFAULT 'open',
  completed_by INT UNSIGNED NULL,
  completed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_claim_step (claim_id, step_key),
  CONSTRAINT fk_steps_claim FOREIGN KEY (claim_id) REFERENCES claims(id) ON DELETE CASCADE,
  CONSTRAINT fk_steps_completed_by FOREIGN KEY (completed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claim_actions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  claim_id INT UNSIGNED NOT NULL,
  step_key ENUM('D1','D2','D3','D4','D5','D6','D7','D8') NOT NULL,
  title VARCHAR(190) NOT NULL,
  description TEXT NULL,
  responsible_user_id INT UNSIGNED NULL,
  due_date DATE NULL,
  status ENUM('open','in_progress','done','cancelled') NOT NULL DEFAULT 'open',
  completed_at DATETIME NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_claim_actions_claim (claim_id),
  INDEX idx_claim_actions_due (due_date),
  CONSTRAINT fk_actions_claim FOREIGN KEY (claim_id) REFERENCES claims(id) ON DELETE CASCADE,
  CONSTRAINT fk_actions_responsible FOREIGN KEY (responsible_user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_actions_created_by FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claim_files (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  claim_id INT UNSIGNED NOT NULL,
  step_key ENUM('D1','D2','D3','D4','D5','D6','D7','D8') NULL,
  category ENUM('problem','containment','cause','corrective','proof','other') NOT NULL DEFAULT 'other',
  caption TEXT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name VARCHAR(255) NOT NULL,
  file_path VARCHAR(500) NOT NULL,
  mime_type VARCHAR(120) NULL,
  size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_files_claim (claim_id),
  INDEX idx_files_step (step_key),
  CONSTRAINT fk_files_claim FOREIGN KEY (claim_id) REFERENCES claims(id) ON DELETE CASCADE,
  CONSTRAINT fk_files_uploaded_by FOREIGN KEY (uploaded_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claim_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  claim_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  action VARCHAR(120) NOT NULL,
  details TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_history_claim (claim_id),
  CONSTRAINT fk_history_claim FOREIGN KEY (claim_id) REFERENCES claims(id) ON DELETE CASCADE,
  CONSTRAINT fk_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

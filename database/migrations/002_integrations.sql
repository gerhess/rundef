CREATE TABLE IF NOT EXISTS integration_secrets (
  id CHAR(36) PRIMARY KEY, application_id CHAR(36) NOT NULL, environment VARCHAR(60) NOT NULL,
  code VARCHAR(160) NOT NULL, secret_type VARCHAR(40) NOT NULL DEFAULT 'GENERIC', ciphertext LONGTEXT NOT NULL,
  metadata_json TEXT NULL, active TINYINT(1) NOT NULL DEFAULT 1, expires_at DATETIME NULL,
  created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_integration_secret (application_id,environment,code),
  CONSTRAINT fk_integration_secret_app FOREIGN KEY(application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS integration_identities (
  id CHAR(36) PRIMARY KEY, application_id CHAR(36) NOT NULL, code VARCHAR(160) NOT NULL,
  name VARCHAR(180) NOT NULL, auth_type VARCHAR(50) NOT NULL, credential_hash VARCHAR(255) NULL,
  configuration_json LONGTEXT NULL, scopes_json TEXT NULL, active TINYINT(1) NOT NULL DEFAULT 1,
  expires_at DATETIME NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_integration_identity (application_id,code),
  CONSTRAINT fk_integration_identity_app FOREIGN KEY(application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS integration_messages (
  id CHAR(36) PRIMARY KEY, application_id CHAR(36) NOT NULL, direction VARCHAR(12) NOT NULL,
  endpoint_code VARCHAR(241) NULL, connector_code VARCHAR(241) NULL, correlation_id VARCHAR(160) NOT NULL,
  idempotency_key VARCHAR(255) NULL, status VARCHAR(30) NOT NULL, attempts INT NOT NULL DEFAULT 0,
  available_at DATETIME NOT NULL, request_json LONGTEXT NULL, response_json LONGTEXT NULL,
  error_json LONGTEXT NULL, trace_id CHAR(36) NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_integration_idempotency (application_id,direction,endpoint_code,idempotency_key),
  KEY idx_integration_queue (status,available_at), KEY idx_integration_correlation (correlation_id),
  CONSTRAINT fk_integration_message_app FOREIGN KEY(application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS integration_attempts (
  id CHAR(36) PRIMARY KEY, message_id CHAR(36) NOT NULL, attempt_number INT NOT NULL,
  status VARCHAR(30) NOT NULL, request_json LONGTEXT NULL, response_json LONGTEXT NULL,
  error_json LONGTEXT NULL, duration_ms INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL,
  KEY idx_integration_attempt_message(message_id,attempt_number),
  CONSTRAINT fk_integration_attempt_message FOREIGN KEY(message_id) REFERENCES integration_messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS oauth_token_cache (
  profile_code VARCHAR(241) NOT NULL, environment VARCHAR(60) NOT NULL, token_ciphertext LONGTEXT NOT NULL,
  expires_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
  PRIMARY KEY(profile_code,environment)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS integration_rate_limits (
  application_id CHAR(36) NOT NULL, endpoint_code VARCHAR(241) NOT NULL, bucket_key VARCHAR(255) NOT NULL,
  window_started_at DATETIME NOT NULL, request_count INT NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL,
  PRIMARY KEY(application_id,endpoint_code,bucket_key),
  CONSTRAINT fk_integration_rate_app FOREIGN KEY(application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS integration_replay_tokens (
  application_id CHAR(36) NOT NULL, token_hash CHAR(64) NOT NULL, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL,
  PRIMARY KEY(application_id,token_hash), KEY idx_integration_replay_expiry(expires_at),
  CONSTRAINT fk_integration_replay_app FOREIGN KEY(application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

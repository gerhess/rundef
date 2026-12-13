CREATE TABLE IF NOT EXISTS capability_requests (
  id CHAR(36) PRIMARY KEY,
  application_id CHAR(36) NOT NULL,
  application_code VARCHAR(100) NOT NULL,
  name VARCHAR(180) NOT NULL,
  proposal_json LONGTEXT NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'PENDING',
  requested_by CHAR(36) NULL,
  requested_by_name VARCHAR(180) NOT NULL,
  reviewed_by CHAR(36) NULL,
  reviewed_by_name VARCHAR(180) NULL,
  review_note VARCHAR(1000) NULL,
  created_at DATETIME NOT NULL,
  reviewed_at DATETIME NULL,
  KEY idx_capability_requests_status (status, created_at),
  KEY idx_capability_requests_application (application_id, created_at),
  CONSTRAINT fk_capability_request_application FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

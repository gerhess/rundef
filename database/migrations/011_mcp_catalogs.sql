CREATE TABLE IF NOT EXISTS mcp_catalogs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  application_id CHAR(36) NOT NULL,
  environment VARCHAR(40) NOT NULL,
  server_reference VARCHAR(255) NOT NULL,
  server_digest CHAR(64) NOT NULL,
  catalog_digest CHAR(64) NULL,
  catalog_json LONGTEXT NULL,
  status VARCHAR(20) NOT NULL,
  error_message VARCHAR(255) NULL,
  created_by CHAR(36) NULL,
  reviewed_by CHAR(36) NULL,
  created_at DATETIME NOT NULL,
  completed_at DATETIME NULL,
  reviewed_at DATETIME NULL,
  KEY idx_mcp_catalog(application_id,environment,server_reference,id),
  CONSTRAINT fk_mcp_catalog_app FOREIGN KEY(application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

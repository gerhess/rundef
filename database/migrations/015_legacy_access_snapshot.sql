CREATE TABLE IF NOT EXISTS tenant_legacy_access (
  tenant_id VARCHAR(100) NOT NULL,
  user_id CHAR(36) NOT NULL,
  captured_at DATETIME NOT NULL,
  PRIMARY KEY(tenant_id,user_id),
  CONSTRAINT fk_legacy_access_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_legacy_access_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO tenant_legacy_access(tenant_id,user_id,captured_at)
SELECT t.id,u.id,NOW() FROM tenants t CROSS JOIN users u WHERE t.isolation_enabled=0;

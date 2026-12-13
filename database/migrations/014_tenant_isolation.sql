CREATE TABLE IF NOT EXISTS tenants (
  id VARCHAR(100) PRIMARY KEY,
  name VARCHAR(180) NOT NULL,
  isolation_enabled TINYINT(1) NOT NULL DEFAULT 1,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO tenants(id,name,isolation_enabled,active,created_at) VALUES('default','default',0,1,NOW());
INSERT IGNORE INTO tenants(id,name,isolation_enabled,active,created_at)
SELECT DISTINCT tenant_id,tenant_id,0,1,NOW() FROM applications;
CREATE TABLE IF NOT EXISTS tenant_memberships (
  tenant_id VARCHAR(100) NOT NULL,
  user_id CHAR(36) NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  updated_by CHAR(36) NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY(tenant_id,user_id),
  CONSTRAINT fk_membership_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_membership_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_access_audit (
  id CHAR(36) PRIMARY KEY,
  tenant_id VARCHAR(100) NOT NULL,
  actor_id CHAR(36) NOT NULL,
  subject_id CHAR(36) NULL,
  action VARCHAR(30) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_tenant_audit(tenant_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS oauth_token_cache_scoped (
  application_id CHAR(36) NOT NULL,
  profile_code VARCHAR(241) NOT NULL,
  environment VARCHAR(60) NOT NULL,
  token_ciphertext LONGTEXT NOT NULL,
  expires_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY(application_id,profile_code,environment),
  CONSTRAINT fk_oauth_scope_application FOREIGN KEY(application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

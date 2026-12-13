CREATE TABLE IF NOT EXISTS application_releases (
  id CHAR(36) PRIMARY KEY,
  application_id CHAR(36) NOT NULL,
  environment VARCHAR(60) NOT NULL,
  label VARCHAR(180) NOT NULL,
  digest CHAR(64) NOT NULL,
  snapshot_json LONGTEXT NOT NULL,
  validation_json LONGTEXT NOT NULL,
  created_by CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_release_scope (application_id,environment,id),
  KEY idx_release_application (application_id,environment,created_at),
  CONSTRAINT fk_release_application FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS application_release_bindings (
  application_id CHAR(36) NOT NULL,
  environment VARCHAR(60) NOT NULL,
  release_id CHAR(36) NOT NULL,
  generation INT NOT NULL,
  activated_by CHAR(36) NOT NULL,
  activated_at DATETIME NOT NULL,
  PRIMARY KEY (application_id,environment),
  CONSTRAINT fk_binding_application FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE,
  CONSTRAINT fk_binding_release FOREIGN KEY (application_id,environment,release_id)
    REFERENCES application_releases(application_id,environment,id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS application_release_events (
  id CHAR(36) PRIMARY KEY,
  application_id CHAR(36) NOT NULL,
  environment VARCHAR(60) NOT NULL,
  release_id CHAR(36) NOT NULL,
  previous_release_id CHAR(36) NULL,
  generation INT NOT NULL,
  actor_id CHAR(36) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_release_event_generation (application_id,environment,generation),
  CONSTRAINT fk_release_event_application FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

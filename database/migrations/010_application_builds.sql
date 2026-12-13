CREATE TABLE IF NOT EXISTS application_builds (
  id CHAR(36) PRIMARY KEY,
  application_id CHAR(36) NOT NULL,
  environment VARCHAR(40) NOT NULL,
  instance_id CHAR(36) NULL,
  base_release_id CHAR(36) NOT NULL,
  base_generation INT NOT NULL,
  source_digest CHAR(64) NOT NULL,
  goal TEXT NOT NULL,
  request_key VARCHAR(120) NULL,
  request_digest CHAR(64) NULL,
  model_profile VARCHAR(255) NOT NULL,
  max_attempts INT NOT NULL,
  status VARCHAR(30) NOT NULL,
  plan_json LONGTEXT NULL,
  plan_digest CHAR(64) NULL,
  proposal_id CHAR(36) NULL,
  created_by CHAR(36) NULL,
  published_release_id CHAR(36) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_build_request(application_id,environment,created_by,request_key),
  KEY idx_build_application(application_id,environment,created_at),
  CONSTRAINT fk_build_application FOREIGN KEY(application_id) REFERENCES applications(id) ON DELETE CASCADE,
  CONSTRAINT fk_build_instance FOREIGN KEY(instance_id) REFERENCES process_instances(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS application_build_attempts (
  build_id CHAR(36) NOT NULL,
  attempt INT NOT NULL,
  candidate_json LONGTEXT NULL,
  candidate_digest CHAR(64) NULL,
  evidence_json LONGTEXT NOT NULL,
  evidence_digest CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY(build_id,attempt),
  CONSTRAINT fk_build_attempt FOREIGN KEY(build_id) REFERENCES application_builds(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

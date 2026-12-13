CREATE TABLE IF NOT EXISTS process_run_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  instance_id CHAR(36) NOT NULL,
  revision INT NOT NULL,
  kind VARCHAR(40) NOT NULL,
  status VARCHAR(24) NOT NULL,
  detail_json LONGTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_run_history(instance_id,revision),
  CONSTRAINT fk_run_history_instance FOREIGN KEY(instance_id) REFERENCES process_instances(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS process_run_signals (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  instance_id CHAR(36) NOT NULL,
  event_key VARCHAR(120) NOT NULL,
  event_name VARCHAR(120) NOT NULL,
  content_digest CHAR(64) NOT NULL,
  payload_json LONGTEXT NOT NULL,
  consumed_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_run_signal(instance_id,event_key),
  KEY idx_run_signal_available(instance_id,event_name,consumed_at),
  CONSTRAINT fk_run_signal_instance FOREIGN KEY(instance_id) REFERENCES process_instances(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS process_run_effects (
  id CHAR(36) PRIMARY KEY,
  instance_id CHAR(36) NOT NULL,
  ordinal INT NOT NULL,
  status VARCHAR(24) NOT NULL,
  attempt INT NOT NULL DEFAULT 1,
  intent_digest CHAR(64) NOT NULL,
  request_json LONGTEXT NOT NULL,
  result_json LONGTEXT NULL,
  error_json LONGTEXT NULL,
  lease_token CHAR(64) NOT NULL,
  lease_until BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_run_effect(instance_id,ordinal),
  CONSTRAINT fk_run_effect_instance FOREIGN KEY(instance_id) REFERENCES process_instances(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS process_worker_heartbeats (
  application_id CHAR(36) NOT NULL,
  environment VARCHAR(40) NOT NULL,
  worker_id VARCHAR(120) NOT NULL,
  heartbeat_epoch BIGINT NOT NULL,
  processed BIGINT NOT NULL DEFAULT 0,
  PRIMARY KEY(application_id,environment,worker_id),
  CONSTRAINT fk_process_worker_application FOREIGN KEY(application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS process_checkpoints (
  instance_id CHAR(36) PRIMARY KEY,
  application_id CHAR(36) NOT NULL,
  environment VARCHAR(40) NOT NULL,
  release_id CHAR(36) NOT NULL,
  process_reference VARCHAR(255) NOT NULL,
  context_json LONGTEXT NOT NULL,
  state_json LONGTEXT NOT NULL,
  result_json LONGTEXT NULL,
  error_json LONGTEXT NULL,
  revision INT NOT NULL DEFAULT 0,
  available_epoch BIGINT NOT NULL,
  deadline_epoch BIGINT NOT NULL,
  CONSTRAINT fk_checkpoint_instance FOREIGN KEY(instance_id) REFERENCES process_instances(id) ON DELETE CASCADE,
  CONSTRAINT fk_checkpoint_application FOREIGN KEY(application_id) REFERENCES applications(id) ON DELETE CASCADE,
  KEY idx_checkpoint_ready(application_id,environment,available_epoch)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

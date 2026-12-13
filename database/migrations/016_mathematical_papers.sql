CREATE TABLE IF NOT EXISTS mathematical_papers (
  id CHAR(36) PRIMARY KEY,
  application_id CHAR(36) NOT NULL,
  environment VARCHAR(40) NOT NULL,
  instance_id CHAR(36) NOT NULL,
  release_id CHAR(36) NOT NULL,
  process_reference VARCHAR(255) NOT NULL,
  title VARCHAR(180) NOT NULL,
  proposition VARCHAR(600) NOT NULL,
  proof_digest CHAR(64) NOT NULL,
  sha256 CHAR(64) NOT NULL,
  byte_size INT UNSIGNED NOT NULL,
  ciphertext MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_math_papers_run(application_id,environment,instance_id),
  CONSTRAINT fk_math_paper_app FOREIGN KEY(application_id) REFERENCES applications(id) ON DELETE CASCADE,
  CONSTRAINT fk_math_paper_instance FOREIGN KEY(instance_id) REFERENCES process_instances(id) ON DELETE CASCADE,
  CONSTRAINT fk_math_paper_release FOREIGN KEY(release_id) REFERENCES application_releases(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS applications (
  id CHAR(36) PRIMARY KEY, code VARCHAR(100) NOT NULL UNIQUE, name VARCHAR(180) NOT NULL,
  tenant_id VARCHAR(100) NOT NULL DEFAULT 'default', created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS definitions (
  id CHAR(36) PRIMARY KEY, application_id CHAR(36) NOT NULL, namespace VARCHAR(120) NOT NULL,
  code VARCHAR(120) NOT NULL, type VARCHAR(40) NOT NULL, name VARCHAR(180) NOT NULL,
  description TEXT NULL, current_version INT NOT NULL DEFAULT 1, status VARCHAR(20) NOT NULL DEFAULT 'DRAFT',
  base_definition_id CHAR(36) NULL, payload_json LONGTEXT NOT NULL,
  created_at DATETIME NOT NULL, created_by CHAR(36) NULL, updated_at DATETIME NOT NULL, updated_by CHAR(36) NULL,
  UNIQUE KEY uq_definition_code (application_id, namespace, code), KEY idx_definition_type (application_id,type,status),
  CONSTRAINT fk_definition_application FOREIGN KEY (application_id) REFERENCES applications(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS definition_versions (
  id CHAR(36) PRIMARY KEY, definition_id CHAR(36) NOT NULL, version INT NOT NULL, status VARCHAR(20) NOT NULL,
  source_json LONGTEXT NOT NULL, runtime_ir_json LONGTEXT NULL, validation_json LONGTEXT NULL,
  created_at DATETIME NOT NULL, created_by CHAR(36) NULL,
  UNIQUE KEY uq_definition_version (definition_id,version),
  CONSTRAINT fk_version_definition FOREIGN KEY (definition_id) REFERENCES definitions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS definition_dependencies (
  definition_id CHAR(36) NOT NULL, depends_on_id CHAR(36) NOT NULL, dependency_type VARCHAR(40) NOT NULL,
  PRIMARY KEY(definition_id,depends_on_id,dependency_type),
  CONSTRAINT fk_dep_source FOREIGN KEY(definition_id) REFERENCES definitions(id) ON DELETE CASCADE,
  CONSTRAINT fk_dep_target FOREIGN KEY(depends_on_id) REFERENCES definitions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS objects (
  id CHAR(36) PRIMARY KEY, entity_id CHAR(36) NOT NULL, tenant_id VARCHAR(100) NOT NULL DEFAULT 'default',
  status VARCHAR(40) NOT NULL DEFAULT 'ACTIVE', object_version INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL, created_by CHAR(36) NULL, updated_at DATETIME NOT NULL, updated_by CHAR(36) NULL,
  KEY idx_objects_entity (entity_id,tenant_id,status),
  CONSTRAINT fk_object_entity FOREIGN KEY(entity_id) REFERENCES definitions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS object_values (
  object_id CHAR(36) NOT NULL, attribute_code VARCHAR(120) NOT NULL, data_type VARCHAR(30) NOT NULL,
  value_string TEXT NULL, value_integer BIGINT NULL, value_decimal DECIMAL(24,6) NULL,
  value_boolean TINYINT(1) NULL, value_date DATE NULL, value_datetime DATETIME NULL,
  value_json LONGTEXT NULL, value_reference CHAR(36) NULL,
  PRIMARY KEY(object_id,attribute_code), KEY idx_value_reference(value_reference),
  KEY idx_value_string(attribute_code,value_string(120)), KEY idx_value_decimal(attribute_code,value_decimal),
  CONSTRAINT fk_value_object FOREIGN KEY(object_id) REFERENCES objects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS object_relations (
  source_object_id CHAR(36) NOT NULL, relation_code VARCHAR(120) NOT NULL, target_object_id CHAR(36) NOT NULL,
  position INT NOT NULL DEFAULT 0, metadata_json TEXT NULL,
  PRIMARY KEY(source_object_id,relation_code,target_object_id), KEY idx_relation_target(target_object_id),
  CONSTRAINT fk_relation_source FOREIGN KEY(source_object_id) REFERENCES objects(id) ON DELETE CASCADE,
  CONSTRAINT fk_relation_target FOREIGN KEY(target_object_id) REFERENCES objects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS execution_traces (
  id CHAR(36) PRIMARY KEY, parent_id CHAR(36) NULL, definition_id CHAR(36) NULL, definition_version INT NULL,
  execution_type VARCHAR(40) NOT NULL, status VARCHAR(20) NOT NULL, inputs_json LONGTEXT NULL,
  outputs_json LONGTEXT NULL, error_json LONGTEXT NULL, duration_ms INT NOT NULL DEFAULT 0,
  started_at DATETIME NOT NULL, finished_at DATETIME NULL, KEY idx_trace_definition(definition_id,started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS process_instances (
  id CHAR(36) PRIMARY KEY, definition_id CHAR(36) NOT NULL, definition_version INT NOT NULL,
  current_step VARCHAR(120) NULL, status VARCHAR(20) NOT NULL, variables_json LONGTEXT NOT NULL,
  started_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, finished_at DATETIME NULL,
  KEY idx_process_status(status,updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id CHAR(36) PRIMARY KEY, username VARCHAR(120) NOT NULL UNIQUE, display_name VARCHAR(180) NOT NULL,
  password_hash VARCHAR(255) NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS roles (id CHAR(36) PRIMARY KEY, code VARCHAR(100) NOT NULL UNIQUE, name VARCHAR(180) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS permissions (id CHAR(36) PRIMARY KEY, code VARCHAR(160) NOT NULL UNIQUE, name VARCHAR(180) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS user_roles (user_id CHAR(36) NOT NULL, role_id CHAR(36) NOT NULL, PRIMARY KEY(user_id,role_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS role_permissions (role_id CHAR(36) NOT NULL, permission_id CHAR(36) NOT NULL, PRIMARY KEY(role_id,permission_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS schema_migrations (migration VARCHAR(190) PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


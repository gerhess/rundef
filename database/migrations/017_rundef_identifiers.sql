-- Rename application-owned secret identifiers after the RunDef rebrand.
-- If both spellings exist, preserve the previous credential as the active value.
UPDATE integration_secrets old
JOIN integration_secrets current
  ON current.application_id=old.application_id
 AND current.environment=old.environment
 AND current.code='rundef_openai_api_key'
SET current.secret_type=old.secret_type,
    current.ciphertext=old.ciphertext,
    current.metadata_json=old.metadata_json,
    current.active=old.active,
    current.expires_at=old.expires_at,
    current.updated_at=old.updated_at
WHERE old.code='dynapp_openai_api_key';

DELETE old FROM integration_secrets old
JOIN integration_secrets current
  ON current.application_id=old.application_id
 AND current.environment=old.environment
 AND current.code='rundef_openai_api_key'
WHERE old.code='dynapp_openai_api_key';

UPDATE integration_secrets
SET code='rundef_openai_api_key'
WHERE code='dynapp_openai_api_key';

UPDATE integration_secrets old
JOIN integration_secrets current
  ON current.application_id=old.application_id
 AND current.environment=old.environment
 AND current.code='rundef_ai_provider'
SET current.secret_type=old.secret_type,
    current.ciphertext=old.ciphertext,
    current.metadata_json=old.metadata_json,
    current.active=old.active,
    current.expires_at=old.expires_at,
    current.updated_at=old.updated_at
WHERE old.code='dynapp_ai_provider';

DELETE old FROM integration_secrets old
JOIN integration_secrets current
  ON current.application_id=old.application_id
 AND current.environment=old.environment
 AND current.code='rundef_ai_provider'
WHERE old.code='dynapp_ai_provider';

UPDATE integration_secrets
SET code='rundef_ai_provider'
WHERE code='dynapp_ai_provider';

UPDATE integration_secrets
SET secret_type='RUNDEF_AI_PROVIDER'
WHERE secret_type='DYNAPP_AI_PROVIDER';

UPDATE integration_secrets
SET metadata_json=REPLACE(metadata_json,'dynapp_assistant','rundef_assistant')
WHERE metadata_json LIKE '%dynapp_assistant%';

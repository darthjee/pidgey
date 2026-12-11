-- Assigning updated_at to itself keeps ON UPDATE CURRENT_TIMESTAMP from bumping it.
UPDATE smtp_connections c
JOIN integrations i ON i.organization_id = c.organization_id AND i.slug = 'default'
SET c.integration_id = i.id, c.updated_at = c.updated_at
WHERE c.integration_id IS NULL;

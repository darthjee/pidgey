INSERT INTO api_token_integrations (api_token_id, integration_id)
SELECT t.id, i.id
FROM api_tokens t
JOIN integrations i ON i.organization_id = t.organization_id AND i.slug = 'default'
WHERE t.revoked_at IS NULL
AND NOT EXISTS (SELECT 1 FROM api_token_integrations l WHERE l.api_token_id = t.id);

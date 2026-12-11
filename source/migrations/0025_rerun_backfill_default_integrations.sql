INSERT INTO integrations (organization_id, slug, name, enabled)
SELECT o.id, 'default', 'Default', TRUE
FROM organizations o
WHERE NOT EXISTS (
    SELECT 1 FROM integrations i WHERE i.organization_id = o.id AND i.slug = 'default'
)
AND (
    EXISTS (
        SELECT 1 FROM smtp_connections c
        WHERE c.organization_id = o.id AND c.integration_id IS NULL
    )
    OR EXISTS (
        SELECT 1 FROM api_tokens t
        WHERE t.organization_id = o.id AND t.revoked_at IS NULL
        AND NOT EXISTS (SELECT 1 FROM api_token_integrations l WHERE l.api_token_id = t.id)
    )
);

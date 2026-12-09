INSERT INTO integrations (organization_id, slug, name, enabled)
SELECT o.id, 'default', 'Default', TRUE
FROM organizations o
WHERE NOT EXISTS (
    SELECT 1 FROM integrations i WHERE i.organization_id = o.id AND i.slug = 'default'
);

ALTER TABLE smtp_connections
    DROP FOREIGN KEY fk_smtp_connections_organization_id,
    DROP INDEX ix_smtp_connections_organization_id,
    DROP COLUMN organization_id;

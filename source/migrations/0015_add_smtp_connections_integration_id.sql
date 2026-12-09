ALTER TABLE smtp_connections
    ADD COLUMN integration_id BIGINT NULL,
    ADD INDEX ix_smtp_connections_integration_id (integration_id),
    ADD CONSTRAINT fk_smtp_connections_integration_id FOREIGN KEY (integration_id)
        REFERENCES integrations (id) ON DELETE RESTRICT;

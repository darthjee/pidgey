ALTER TABLE smtp_connections
    ADD COLUMN active_integration_id BIGINT GENERATED ALWAYS AS (IF(active, integration_id, NULL)) STORED,
    ADD UNIQUE INDEX uq_smtp_connections_active_integration_id (active_integration_id);

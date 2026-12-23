CREATE TABLE integration_request_logs (
    id BIGINT NOT NULL AUTO_INCREMENT,
    organization_id BIGINT NOT NULL,
    integration_id BIGINT NULL,
    api_token_id BIGINT NOT NULL,
    recipient VARCHAR(255) NOT NULL,
    status ENUM('sent', 'failed') NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_integration_request_logs_organization_id_created_at (organization_id, created_at),
    KEY ix_integration_request_logs_organization_id_integration_id_created_at
        (organization_id, integration_id, created_at),
    KEY ix_integration_request_logs_integration_id (integration_id),
    KEY ix_integration_request_logs_api_token_id (api_token_id),
    CONSTRAINT fk_integration_request_logs_organization_id FOREIGN KEY (organization_id)
        REFERENCES organizations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_integration_request_logs_integration_id FOREIGN KEY (integration_id)
        REFERENCES integrations (id) ON DELETE SET NULL,
    CONSTRAINT fk_integration_request_logs_api_token_id FOREIGN KEY (api_token_id)
        REFERENCES api_tokens (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

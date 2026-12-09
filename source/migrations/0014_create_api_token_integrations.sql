CREATE TABLE api_token_integrations (
    api_token_id BIGINT NOT NULL,
    integration_id BIGINT NOT NULL,
    PRIMARY KEY (api_token_id, integration_id),
    KEY ix_api_token_integrations_integration_id (integration_id),
    CONSTRAINT fk_api_token_integrations_api_token_id FOREIGN KEY (api_token_id)
        REFERENCES api_tokens (id) ON DELETE RESTRICT,
    CONSTRAINT fk_api_token_integrations_integration_id FOREIGN KEY (integration_id)
        REFERENCES integrations (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

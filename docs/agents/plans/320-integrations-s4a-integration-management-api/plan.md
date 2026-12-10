# Plan: Integrations S4a: integration management API

Issue: [320-integrations-s4a-integration-management-api.md](../../issues/320-integrations-s4a-integration-management-api.md)

## Overview

This is the backend half of S4 (epic #311). It adds the integration management API (create, read, rename, delete, enable, disable) and moves SMTP connection list, create and activation under the integration. The organization-wide connection routes are removed. Two migrations make `smtp_connections.organization_id` nullable and drop the organization-level single-active index. The code stops reading and writing the organization columns. Only the backend agent has work. The screens are #321 (S4b) and must ship in the same release.

See [backend.md](backend.md) for the full plan.

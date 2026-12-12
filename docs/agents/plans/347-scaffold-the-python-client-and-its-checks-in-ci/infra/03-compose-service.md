# Compose service clients_python

Add the one-off service right after `clients` in `docker-compose.yml`, as in development.md > Compose service, **with the amended virtualenv mount**:

```yaml
  # One-off service for the Python client under clients/python/ (see
  # docs/agents/specs/python-client/development.md). Run it with `make clients-python-checks`.
  clients_python:
    image: darthjee/django:0.2.0
    working_dir: /home/app/app
    environment:
      POETRY_VIRTUALENVS_PATH: /home/app/.venvs
    volumes:
      - ./clients:/home/app/app/clients
      - ./source/openapi:/home/app/app/source/openapi:ro
      - ./docker_volumes/clients_python_venv:/home/app/.venvs
      - ./docker_volumes/clients_python_poetry_cache:/home/app/.cache/pypoetry
```

No ports, no secrets, no `depends_on`. `clients` is unchanged.

## Files to Change
- `docker-compose.yml` — new `clients_python` service.

# Package skeleton and pyproject.toml

Create the package and all of its tool configuration, following `docs/agents/specs/python-client/packaging.md` (Location and names, Python versions, Dependencies > Build backend and layout) and `development.md` (Lint and types).

- `pyproject.toml`:
  - `[build-system]`: `requires = ["poetry-core>=2.0,<3"]`, `build-backend = "poetry.core.masonry.api"`.
  - `[project]` (PEP 621): `name = "pidgey-client"`, `version = "0.0.0"`, `requires-python = ">=3.11"`, `dependencies = []`, the description and the trove classifiers for 3.11, 3.12 and 3.15 that packaging.md > Python versions lists. No `optional-dependencies` yet (row 6 adds the `django` extra).
  - `[tool.poetry]`: `packages = [{ include = "pidgey_client", from = "src" }]`, only if poetry-core needs it for the `src/` layout.
  - `[tool.ruff]`, `[tool.ruff.lint]`, `[tool.ruff.lint.per-file-ignores]` and `[tool.ruff.lint.isort]`, verbatim from development.md > Configuration.
  - `[tool.mypy]` (`python_version = "3.11"`, `strict = true`, `files = ["src", "tests"]`) and the `tests.*` override, verbatim from development.md > Type checker.
  - `[tool.pytest.ini_options]`: `testpaths = ["tests/unit"]` and `timeout = 10`, from testing.md > Framework and tools and Tests layout.
  - `[tool.coverage.run]`: `branch = true`, `source = ["pidgey_client"]`. `[tool.coverage.report]`: `fail_under = 100`, `show_missing = true`, with the rest of testing.md > Coverage as specified.
- `src/pidgey_client/__init__.py`: a module docstring and `__version__ = "0.0.0"` (a string literal, `library.md` > Exports). Add `__all__ = ["__version__"]` if the export rules call for it. No client code.
- `src/pidgey_client/py.typed`: empty (development.md > `py.typed`).

## Files to Change
- `clients/python/pyproject.toml` — new: metadata, build backend, tool configuration.
- `clients/python/src/pidgey_client/__init__.py` — new: `__version__`.
- `clients/python/src/pidgey_client/py.typed` — new: empty PEP 561 marker.

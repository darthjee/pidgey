#!/usr/bin/env bash
# Runs every check of the Python client under clients/python.
# Called with no argument, from any working directory, by CI and by
# `make clients-python-checks`.
set -euo pipefail

PYTHON_DIR="$(cd "$(dirname "$0")/../python" && pwd)"

cd "$PYTHON_DIR"

echo "==> poetry check --lock"
poetry check --lock

echo "==> poetry sync"
poetry sync

echo "==> ruff format --check"
poetry run ruff format --check

echo "==> ruff check"
poetry run ruff check

echo "==> mypy"
poetry run mypy

echo "==> coverage run -m pytest"
poetry run coverage run -m pytest

echo "==> coverage report"
poetry run coverage report

echo "==> coverage lcov"
poetry run coverage lcov -o coverage/lcov.info

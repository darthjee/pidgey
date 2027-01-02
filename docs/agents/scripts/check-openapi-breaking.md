# `check_openapi_breaking.sh`

Fails when the `/v1` OpenAPI document has a breaking change (an `oasdiff` `ERR`-level finding)
compared with `source/openapi/v1.json` at the merge-base of the base ref and `HEAD`. `WARN`
findings are printed but do not fail. It never passes silently: a check that cannot run fails.
The document itself is described in [api/endpoints/openapi.md](../api/endpoints/openapi.md).

It is a single file, `scripts/check_openapi_breaking.sh`, with no sourced parts.

## Usage

```bash
scripts/check_openapi_breaking.sh <head document> [base ref]
```

| Argument or variable | Meaning |
| --- | --- |
| `<head document>` | The OpenAPI file to check. Required. |
| `[base ref]` | The ref to compare against. Default: `origin/main`. |
| `OASDIFF_VERSION` | Tag of the `tufin/oasdiff` image. Read only by the Docker fallback, which requires it. |

It uses `oasdiff` when it is on the `PATH`, and otherwise runs the `tufin/oasdiff` image with
`docker`. Run it inside the repository, with the base ref already fetched.

Examples:

```bash
make openapi-diff                                 # fetches origin/main and checks the working copy
git fetch origin main
OASDIFF_VERSION=v1.39.0 scripts/check_openapi_breaking.sh source/openapi/v1.json
scripts/check_openapi_breaking.sh source/openapi/v1.json origin/main
```

The last form, without `OASDIFF_VERSION`, needs `oasdiff` on the `PATH`.

## Exit codes

| Exit code | Cause |
| --- | --- |
| `0` | No `ERR` finding. |
| `2` | Wrong number of arguments (the usage is printed). |
| Other non-zero | A breaking change; head document not found; no merge-base with the base ref (is it fetched?); no base document at the merge-base; `OASDIFF_VERSION` unset for the Docker fallback; neither `oasdiff` nor `docker` available; or `oasdiff` or `docker` failing. |

## Callers

- The CircleCI job `backend_checks`, against `origin/main`, which it fetches first.
- `make openapi-diff`, which fetches `origin/main` and exports the `Makefile`'s
  `OASDIFF_VERSION`.

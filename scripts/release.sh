#!/usr/bin/env bash
#
# release.sh — release pidgey and/or its Node.js client packages.
#
# Run scripts/release.sh --help for the usage.
#
# The per-concern logic lives in scripts/release/*.sh. The release steps are
# not implemented yet: a valid request changes nothing and exits 1.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# ROOT is read by the sourced scripts.
# shellcheck disable=SC2034
ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"

# shellcheck source-path=SCRIPTDIR source=release/args.sh
source "$SCRIPT_DIR/release/args.sh"

parse_args "$@"

echo "Release steps are not implemented yet." >&2
exit 1

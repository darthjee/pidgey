# shellcheck shell=bash
# The Python counterpart of release_lib.sh, with which it shares no code. Sourced,
# never run, by python_release_build.sh, python_release_publish.sh,
# python_smoke_test.sh and python_checks.sh, so they all read the release tag,
# check the version and the changelog, build, compare the file lists and compare
# with what an index serves in exactly the same way. The publish jobs build the checkout again and require the bytes of
# the build job.
#
# The sourcing script runs with `set -euo pipefail` and defines fail().
#
# Never enable shell tracing in a release script.

CLIENTS_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PYTHON_DIR="${CLIENTS_DIR}/python"

PYTHON_TAG_PATTERN='^pidgey-client-python-v([0-9]+)\.([0-9]+)\.([0-9]+)$'

# Sets VERSION from the tag. Never call it in a command substitution.
parse_tag() {
  local tag="$1"

  [[ "$tag" =~ $PYTHON_TAG_PATTERN ]] \
    || fail "tag \"${tag}\" is not pidgey-client-python-vX.Y.Z"

  VERSION="${BASH_REMATCH[1]}.${BASH_REMATCH[2]}.${BASH_REMATCH[3]}"
}

# Prints [project] version of pyproject.toml.
project_version() {
  (cd "$PYTHON_DIR" && poetry version --short)
}

# check_version <version>
check_version() {
  local version="$1" found

  found="$(project_version)" || fail "cannot read the version of ${PYTHON_DIR}/pyproject.toml"
  [ "$version" = "$found" ] \
    || fail "tag version ${version} differs from the pyproject.toml version ${found}"
}

# check_changelog <version>: a level-2 heading starting with the bare version.
check_changelog() {
  local version="$1" changelog="${PYTHON_DIR}/CHANGELOG.md"

  [ -f "$changelog" ] || fail "${changelog} is missing"
  grep -Eq "^## ${version//./\\.}( |\$)" "$changelog" \
    || fail "${changelog} has no \"## ${version}\" entry"
}

# Sets and exports SOURCE_DATE_EPOCH, replacing any value of the environment, to
# the HEAD commit time, so that two builds of one commit give the same bytes.
#
# PYTHON_RELEASE_SOURCE_DATE_EPOCH stands in for it only where git cannot give a
# commit time at all, as in the clients_python compose service, which has no git:
# the release script tests set it there. It is never used silently: it is refused
# when git does answer, and in any CircleCI job, where releases are built.
set_source_date_epoch() {
  local head="" override="${PYTHON_RELEASE_SOURCE_DATE_EPOCH:-}"

  if command -v git > /dev/null; then
    head="$(git -C "$PYTHON_DIR" log -1 --format=%ct)" || head=""
  fi

  if [ -n "$head" ]; then
    [ -z "$override" ] \
      || fail "PYTHON_RELEASE_SOURCE_DATE_EPOCH is set, but git gives the HEAD commit time: unset it"
  else
    [ -n "$override" ] \
      || fail "cannot read the HEAD commit time (no git, or no git repository): a release is built from a git checkout"
    [ -z "${CIRCLECI:-}" ] \
      || fail "PYTHON_RELEASE_SOURCE_DATE_EPOCH is refused in a CircleCI job"
    echo "Warning: no HEAD commit time from git; building with PYTHON_RELEASE_SOURCE_DATE_EPOCH=${override}" >&2
    head="$override"
  fi

  [[ "$head" =~ ^[0-9]+$ ]] || fail "the commit time \"${head}\" is not a number of seconds"

  export SOURCE_DATE_EPOCH="$head"
}

# Sets WHEEL_NAME and SDIST_NAME, the two files of <version>.
dist_names() {
  WHEEL_NAME="pidgey_client-$1-py3-none-any.whl"
  SDIST_NAME="pidgey_client-$1.tar.gz"
}

# check_dist_dir <dir> <version>: exactly the wheel and the sdist of the version,
# as regular files. Sets WHEEL_NAME and SDIST_NAME.
check_dist_dir() {
  local dir="$1" expected found name

  dist_names "$2"
  [ -d "$dir" ] || fail "${dir} is not a directory"

  expected="$(printf '%s\n' "$WHEEL_NAME" "$SDIST_NAME" | LC_ALL=C sort)"
  found="$(cd "$dir" && find . -mindepth 1 | sed 's|^\./||' | LC_ALL=C sort)" \
    || fail "cannot list ${dir}"
  [ "$found" = "$expected" ] \
    || fail "${dir} must hold exactly ${WHEEL_NAME} and ${SDIST_NAME}, found: ${found//$'\n'/ }"

  for name in "$WHEEL_NAME" "$SDIST_NAME"; do
    [ -f "${dir}/${name}" ] && [ ! -L "${dir}/${name}" ] \
      || fail "${dir}/${name} is not a regular file"
  done
}

# poetry_build <out_dir>: builds the wheel and the sdist of VERSION into
# <out_dir>, which must be missing or empty. Only for builds that are not
# published, such as the smoke check: a release uses build_dist.
poetry_build() {
  local out_dir

  mkdir -p "$1"
  out_dir="$(cd "$1" && pwd)"

  (cd "$PYTHON_DIR" && poetry build -o "$out_dir" >&2) || fail "poetry build failed"

  check_dist_dir "$out_dir" "$VERSION"
}

# build_dist <out_dir>: the release build of VERSION (set by parse_tag), with
# SOURCE_DATE_EPOCH set to the HEAD commit time.
build_dist() {
  set_source_date_epoch
  poetry_build "$1"
}

# Prints the member names of a wheel, sorted, with the version replaced.
wheel_members() {
  python3 -I -c '
import re, sys, zipfile

with zipfile.ZipFile(sys.argv[1]) as archive:
    for name in archive.namelist():
        print(re.sub(r"pidgey_client-\d+\.\d+\.\d+", "pidgey_client-VERSION", name))
' "$1" | LC_ALL=C sort
}

# Prints the member names of an sdist, sorted, with its top folder stripped and
# the version replaced. A member outside that folder is marked, so that it can
# never pass for a member inside it.
sdist_members() {
  python3 -I -c '
import re, sys, tarfile

with tarfile.open(sys.argv[1]) as archive:
    for name in archive.getnames():
        inside, count = re.subn(r"^pidgey_client-\d+\.\d+\.\d+/", "", name)
        if not count:
            inside = "outside the top folder: " + name
        print(re.sub(r"pidgey_client-\d+\.\d+\.\d+", "pidgey_client-VERSION", inside))
' "$1" | LC_ALL=C sort
}

# check_members <lister> <archive> <expected list>
check_members() {
  local lister="$1" archive="$2" expected="$3" listing

  [ -f "$expected" ] || fail "${expected} is missing"
  listing="$("$lister" "$archive")" || fail "cannot list ${archive}"
  printf '%s\n' "$listing" | diff -u "$expected" - >&2 \
    || fail "the file list of ${archive} differs from ${expected}"
}

# check_file_lists <whl> <tgz>
check_file_lists() {
  check_members wheel_members "$1" "${PYTHON_DIR}/wheel-files.txt"
  check_members sdist_members "$2" "${PYTHON_DIR}/sdist-files.txt"
}

# compare_served <answer> [<reference_dir>]: compares the files of <answer>, the
# JSON an index gives for the version, with WHEEL_NAME and SDIST_NAME (set by
# dist_names). Only reports: one "<state><TAB><name>" line per file. First the
# served files, in the served order: matches or differs (by sha256 against the
# file of <reference_dir>), unexpected (neither of the two names), or not checked
# without a reference folder. Then missing for each of the two not served. Fails
# when <answer> is not the expected JSON.
#
# The name of an unexpected file comes from the network: it is printed with
# repr(), so it cannot forge a line or send terminal escapes.
compare_served() {
  # shellcheck disable=SC2016
  python3 -I -c '
import hashlib, json, os, sys

answer, reference_dir, expected = sys.argv[1], sys.argv[2], sys.argv[3:]
sys.stdout.reconfigure(errors="backslashreplace")

local = {}
if reference_dir:
    for name in expected:
        with open(os.path.join(reference_dir, name), "rb") as handle:
            local[name] = hashlib.sha256(handle.read()).hexdigest()

try:
    with open(answer, "rb") as handle:
        urls = json.load(handle)["urls"]
    served = [(item["filename"], item["digests"]["sha256"]) for item in urls]
    if not all(isinstance(value, str) for pair in served for value in pair):
        raise TypeError
except (ValueError, KeyError, TypeError):
    sys.exit("the answer of the index is not the expected JSON")

for name, digest in served:
    if name not in expected:
        print(f"unexpected\t{name!r}")
    elif not reference_dir:
        print(f"not checked\t{name}")
    elif digest == local[name]:
        print(f"matches\t{name}")
    else:
        print(f"differs\t{name}")

names = {name for name, _ in served}
for name in expected:
    if name not in names:
        print(f"missing\t{name}")
' "$1" "${2:-}" "$WHEEL_NAME" "$SDIST_NAME"
}

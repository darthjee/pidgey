#!/usr/bin/env bash
#
# The release branch of scripts/release.sh: version resolution, branch, bump,
# commit and push. Meant to be SOURCED: it reads ROOT, DRY_RUN and the parsed
# request of args.sh, and uses fail (preflight.sh), build_summary (summary.sh),
# read_remote_tags, remote_tag_commit and tag_name (tags.sh) and the helpers of
# scripts/bump-version/*.sh.
#
# It checks out other commits, so every script it needs must be sourced before
# it runs; bump-version.sh is deliberately the one of the checked out commit.

# Prints the default version of <target>, as bump-version.sh resolves it, read
# from the checked out tree.
default_version() {
  case "$1" in
    project) project_default_version ;;
    nodejs-client) nodejs_client_default_version ;;
    python-client) python_client_default_version ;;
    cli) cli_default_version ;;
  esac
}

# Prints the version of <target>: <version> when given, else the default one.
resolve_version() {
  local target="$1" version="$2"

  if [[ -z "$version" ]]; then
    version="$(default_version "$target")" ||
      fail "Could not resolve the default version of $target."
  fi

  # In a subshell because validate_semver exits on failure.
  (validate_semver "$version") 2>/dev/null ||
    fail "Invalid version of $target: $version"

  printf '%s\n' "$version"
}

# Detaches at origin/main and fills the omitted versions of the requested
# targets from it.
resolve_versions() {
  git -C "$ROOT" checkout --quiet --detach origin/main ||
    fail "Could not check out origin/main."

  if [[ "$RELEASE_PROJECT" == "true" ]]; then
    PROJECT_VERSION="$(resolve_version project "$PROJECT_VERSION")" || exit 1
  fi
  if [[ "$RELEASE_NODEJS_CLIENT" == "true" ]]; then
    NODEJS_CLIENT_VERSION="$(resolve_version nodejs-client "$NODEJS_CLIENT_VERSION")" || exit 1
  fi
  if [[ "$RELEASE_PYTHON_CLIENT" == "true" ]]; then
    PYTHON_CLIENT_VERSION="$(resolve_version python-client "$PYTHON_CLIENT_VERSION")" || exit 1
  fi
  if [[ "$RELEASE_CLI" == "true" ]]; then
    CLI_VERSION="$(resolve_version cli "$CLI_VERSION")" || exit 1
  fi
}

# Fails when the resolved python-client version is already tagged on origin:
# its PR would be merged and then no tag of the run could be pushed.
require_untagged_python_client() {
  local tag

  [[ "$RELEASE_PYTHON_CLIENT" == "true" ]] || return 0

  read_remote_tags
  tag="$(tag_name python-client "$PYTHON_CLIENT_VERSION")"

  if [[ -n "$(remote_tag_commit "$tag")" ]]; then
    fail "The tag $tag is already on origin: nothing was pushed. Choose a higher --python-client version, or rerun the CircleCI workflow of the tag if its publish failed."
  fi
}

# Succeeds when the ref <ref> exists.
ref_exists() {
  git -C "$ROOT" show-ref --verify --quiet "$1"
}

# Succeeds when commit <ancestor> is contained in <descendant>.
is_ancestor() {
  git -C "$ROOT" merge-base --is-ancestor "$1" "$2"
}

# Checks out <branch>: created from origin/main, or reused from the local one
# and/or origin's, fast-forwarded when behind. Never rebases.
checkout_release_branch() {
  local branch="$1" has_local="false" has_remote="false"
  local local_ref="refs/heads/$1" remote_ref="refs/remotes/origin/$1"

  if ref_exists "$local_ref"; then
    has_local="true"
  fi
  if ref_exists "$remote_ref"; then
    has_remote="true"
  fi

  if [[ "$has_local" == "false" && "$has_remote" == "false" ]]; then
    git -C "$ROOT" checkout --quiet --no-track -b "$branch" origin/main ||
      fail "Could not create $branch."
    return 0
  fi

  if [[ "$has_local" == "false" ]]; then
    git -C "$ROOT" checkout --quiet --track -b "$branch" "origin/$branch" ||
      fail "Could not create $branch from origin."
    return 0
  fi

  if [[ "$has_remote" == "true" ]] &&
    ! is_ancestor "$local_ref" "$remote_ref" &&
    ! is_ancestor "$remote_ref" "$local_ref"; then
    fail "$branch and origin/$branch have diverged. HEAD is left detached at origin/main."
  fi

  git -C "$ROOT" checkout --quiet "$branch" || fail "Could not check out $branch."

  if [[ "$has_remote" == "true" ]] && is_ancestor "$local_ref" "$remote_ref"; then
    git -C "$ROOT" merge --quiet --ff-only "$remote_ref" ||
      fail "Could not fast-forward $branch."
  fi
}

# Runs bump-version.sh for each requested target, in the release order.
bump_targets() {
  local target

  for target in $TARGETS; do
    case "$target" in
      project)
        "$ROOT/scripts/bump-version.sh" "$PROJECT_VERSION"
        ;;
      nodejs-client)
        "$ROOT/scripts/bump-version.sh" nodejs-client "$NODEJS_CLIENT_VERSION"
        ;;
      python-client)
        "$ROOT/scripts/bump-version.sh" python-client "$PYTHON_CLIENT_VERSION"
        ;;
      cli)
        "$ROOT/scripts/bump-version.sh" cli "$CLI_VERSION"
        ;;
    esac || fail "The version bump of $target failed."
  done
}

# Prints the commit message, naming every target and version.
release_message() {
  local target version message=""

  for target in $TARGETS; do
    case "$target" in
      project) version="$PROJECT_VERSION" ;;
      nodejs-client) version="$NODEJS_CLIENT_VERSION" ;;
      python-client) version="$PYTHON_CLIENT_VERSION" ;;
      cli) version="$CLI_VERSION" ;;
    esac
    message="${message:+$message, }$target $version"
  done

  printf 'Release %s\n' "$message"
}

# Commits the tracked changes, if there is any.
commit_bump() {
  local status=0

  git -C "$ROOT" add -u || fail "git add failed."
  git -C "$ROOT" diff --cached --quiet || status=$?

  case "$status" in
    0) return 0 ;;
    1) git -C "$ROOT" commit --quiet -m "$(release_message)" || fail "git commit failed." ;;
    *) fail "git diff failed." ;;
  esac
}

# Fails when the branch has nothing that origin/main lacks.
require_commits_to_release() {
  local ahead

  ahead="$(git -C "$ROOT" rev-list --count origin/main..HEAD)" ||
    fail "git rev-list failed."

  if [[ "$ahead" == "0" ]]; then
    fail "There is nothing to release: origin/main already has these versions."
  fi
}

# Prepares and pushes the release branch. Exits 0 before the push on a dry
# run. The release branch is left checked out.
prepare_release_branch() {
  local branch

  resolve_versions
  require_untagged_python_client
  branch="release/$(build_summary "$PROJECT_VERSION" "$NODEJS_CLIENT_VERSION" "$PYTHON_CLIENT_VERSION" "$CLI_VERSION")"

  checkout_release_branch "$branch"
  bump_targets
  commit_bump
  require_commits_to_release

  if [[ "$DRY_RUN" == "true" ]]; then
    echo "Dry run: the release commit is on the local branch $branch. Nothing was pushed."
    exit 0
  fi

  git -C "$ROOT" push -u origin "$branch" || fail "git push of $branch failed."

  echo "Pushed $branch."
}

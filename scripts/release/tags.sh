#!/usr/bin/env bash
#
# Tagging of the merge commit, of scripts/release.sh. Meant to be SOURCED: it
# reads ROOT, ASSUME_YES, TARGETS and the versions of args.sh and
# MERGE_COMMIT (merge.sh), and uses ref_exists (branch.sh), stop (checks.sh),
# wait_for_library_publish (publish_wait.sh) and create_github_release
# (github_release.sh).

# Output of git ls-remote --tags origin
REMOTE_TAGS=""

# Prints the version being released of <target>.
target_version() {
  case "$1" in
    project) printf '%s\n' "$PROJECT_VERSION" ;;
    nodejs-client) printf '%s\n' "$NODEJS_CLIENT_VERSION" ;;
    python-client) printf '%s\n' "$PYTHON_CLIENT_VERSION" ;;
    cli) printf '%s\n' "$CLI_VERSION" ;;
  esac
}

# Prints the tag of <target> at <version>.
tag_name() {
  case "$1" in
    project) printf '%s\n' "$2" ;;
    nodejs-client) printf 'pidgey-client-v%s\n' "$2" ;;
    python-client) printf 'pidgey-client-python-v%s\n' "$2" ;;
    cli) printf 'pidgey-cli-v%s\n' "$2" ;;
  esac
}

# Sets REMOTE_TAGS. A failed query stops the script: it is never read as "no
# tags".
read_remote_tags() {
  REMOTE_TAGS="$(git -C "$ROOT" ls-remote --tags origin)" ||
    stop 1 "Could not list the tags of origin."
}

# Prints the commit of <tag> in REMOTE_TAGS, the peeled one for an annotated
# tag, or nothing when origin does not have it.
remote_tag_commit() {
  local tag="$1" sha ref plain="" peeled=""

  while read -r sha ref; do
    case "$ref" in
      "refs/tags/$tag") plain="$sha" ;;
      "refs/tags/$tag^{}") peeled="$sha" ;;
    esac
  done <<<"$REMOTE_TAGS"

  printf '%s\n' "${peeled:-$plain}"
}

# Stops the script when a tag of the run is, on origin or locally, on a commit
# other than MERGE_COMMIT.
check_tag_conflicts() {
  local target tag commit conflicts=""

  for target in $TARGETS; do
    tag="$(tag_name "$target" "$(target_version "$target")")"

    commit="$(remote_tag_commit "$tag")"
    if [[ -n "$commit" && "$commit" != "$MERGE_COMMIT" ]]; then
      conflicts="${conflicts}"$'\n'"  $tag on origin is on $commit"
    fi

    if ref_exists "refs/tags/$tag"; then
      commit="$(git -C "$ROOT" rev-parse --quiet --verify "refs/tags/$tag^{commit}")" ||
        commit="an object that is not a commit"
      if [[ "$commit" != "$MERGE_COMMIT" ]]; then
        conflicts="${conflicts}"$'\n'"  the local $tag is on $commit"
      fi
    fi
  done

  if [[ -n "$conflicts" ]]; then
    stop 1 "Tags are not on the merge commit $MERGE_COMMIT, nothing was pushed:$conflicts"
  fi
}

# Returns when the push of <tag> is confirmed, or with --yes. Otherwise stops.
confirm_tag() {
  local tag="$1" answer=""

  if [[ "$ASSUME_YES" == "true" ]]; then
    return 0
  fi

  printf 'Push the tag %s on %s? [y/N] ' "$tag" "$MERGE_COMMIT"

  if ! read -r answer; then
    echo
    stop 1 "No input to read a confirmation from: $tag not pushed."
  fi

  case "$answer" in
    y | yes) return 0 ;;
    *) stop 1 "Not confirmed: $tag not pushed." ;;
  esac
}

# Pushes the lightweight tag <tag> of MERGE_COMMIT, unless origin has it.
push_tag() {
  local tag="$1"

  if [[ -n "$(remote_tag_commit "$tag")" ]]; then
    echo "The tag $tag is already on origin."
    return 0
  fi

  confirm_tag "$tag"

  if ! ref_exists "refs/tags/$tag"; then
    git -C "$ROOT" tag --no-sign "$tag" "$MERGE_COMMIT" ||
      stop 1 "Could not create the tag $tag."
  fi

  git -C "$ROOT" push --no-follow-tags origin "refs/tags/$tag" ||
    stop 1 "The push of the tag $tag failed."

  echo "Pushed the tag $tag."
}

# For a combined client release with the CLI tag still to be pushed, returns
# only when the library is on npm: the CLI depends on it.
wait_before_cli_tag() {
  local cli_tag library_tag

  [[ "$RELEASE_NODEJS_CLIENT" == "true" ]] || return 0

  cli_tag="$(tag_name cli "$CLI_VERSION")"
  [[ -z "$(remote_tag_commit "$cli_tag")" ]] || return 0

  library_tag="$(tag_name nodejs-client "$NODEJS_CLIENT_VERSION")"
  # A resumed run drops a superseded library tag from TARGETS.
  if [[ " $TARGETS " != *" nodejs-client "* ]]; then
    library_tag="none, $library_tag is superseded"
  fi

  wait_for_library_publish "$NODEJS_CLIENT_VERSION" "$library_tag" "$cli_tag"
}

# Lists the tags of the run, now all on origin.
report_tags() {
  local target

  echo "Released. These tags are on origin, on $MERGE_COMMIT:"
  for target in $TARGETS; do
    printf -- '- %s\n' "$(tag_name "$target" "$(target_version "$target")")"
  done
  echo "Watch CircleCI for the deploy and publish pipelines."
}

# Tags MERGE_COMMIT once per target, in the order of TARGETS, and creates the
# GitHub release of each tag. Every tag is checked before the first push.
tag_release() {
  local target tag

  # The merge commit is newer than the preflight fetch.
  git -C "$ROOT" fetch origin || stop 1 "git fetch from origin failed."

  read_remote_tags
  check_tag_conflicts

  # A for loop, so the confirmations read the real stdin.
  for target in $TARGETS; do
    if [[ "$target" == "cli" ]]; then
      wait_before_cli_tag
    fi
    tag="$(tag_name "$target" "$(target_version "$target")")"
    push_tag "$tag"
    # Outside push_tag: a tag already on origin may still lack its release.
    create_github_release "$tag"
  done

  report_tags
}

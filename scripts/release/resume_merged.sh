#!/usr/bin/env bash
#
# Detection of a merged release PR lacking a tag or a GitHub release, of
# scripts/release.sh. Meant to be SOURCED: it reads ROOT, DRY_RUN, TARGETS and
# the parsed request of args.sh, and uses fail (preflight.sh),
# parse_release_head (summary.sh), head_matches_request (resume.sh),
# tag_name, read_remote_tags and remote_tag_commit (tags.sh) and
# release_missing (github_release.sh).
#
# A target is pending for a merged PR when no other merged PR has a higher
# version of it, origin has no tag of that target with a higher version, and
# either origin lacks the tag of that version or GitHub lacks its release: an
# old version is never tagged or released after a newer one.
#
# PR_URL, PR_MERGED, TARGETS and the *_VERSION globals it sets are read by the
# other sourced scripts.
# shellcheck disable=SC2034

# One "<target> <url> <version>" line per pending target
PENDING_TARGETS=""

# Prints "<url><tab><head>" of each merged PR into main whose head is in this
# repository, the last merged first. A fork's PR is never considered.
merged_prs() {
  (
    cd "$ROOT" &&
      gh pr list --state merged --base main --limit 1000 \
        --json url,headRefName,isCrossRepository,mergedAt \
        --jq '[.[] | select(.isCrossRepository == false)] | sort_by(.mergedAt) |
          reverse | .[] | [.url, .headRefName] | @tsv'
  )
}

# Succeeds when version $1 is higher than version $2.
version_gt() {
  local a1 a2 a3 b1 b2 b3

  IFS=. read -r a1 a2 a3 <<<"$1"
  IFS=. read -r b1 b2 b3 <<<"$2"

  if ((10#$a1 != 10#$b1)); then
    ((10#$a1 > 10#$b1))
  elif ((10#$a2 != 10#$b2)); then
    ((10#$a2 > 10#$b2))
  else
    ((10#$a3 > 10#$b3))
  fi
}

# Prints the version of <target> in the last parsed head.
head_version() {
  case "$1" in
    project) printf '%s\n' "$HEAD_PROJECT_VERSION" ;;
    nodejs-client) printf '%s\n' "$HEAD_NODEJS_CLIENT_VERSION" ;;
    python-client) printf '%s\n' "$HEAD_PYTHON_CLIENT_VERSION" ;;
    cli) printf '%s\n' "$HEAD_CLI_VERSION" ;;
  esac
}

# Succeeds when origin has a tag of <target> higher than <version>.
remote_has_higher_version() {
  local target="$1" version="$2" sha ref pattern

  pattern="^refs/tags/$(tag_name "$target" "")([0-9]+\.[0-9]+\.[0-9]+)(\^\{\})?\$"

  while read -r sha ref; do
    [[ "$ref" =~ $pattern ]] || continue
    ! version_gt "${BASH_REMATCH[1]}" "$version" || return 0
  done <<<"$REMOTE_TAGS"

  return 1
}

# Fills PENDING_TARGETS from the merged PRs <prs>: for each target, the PR of
# its highest version, unless origin went past it or has both its tag and its
# release.
find_pending_targets() {
  local prs="$1" target url head version best best_url tag

  PENDING_TARGETS=""

  for target in project nodejs-client python-client cli; do
    best=""
    best_url=""

    while IFS=$'\t' read -r url head; do
      parse_release_head "$head" || continue
      version="$(head_version "$target")"
      [[ -n "$version" ]] || continue

      if [[ -z "$best" ]] || version_gt "$version" "$best"; then
        best="$version"
        best_url="$url"
      fi
    done <<<"$prs"

    [[ -n "$best" ]] || continue
    if remote_has_higher_version "$target" "$best"; then
      continue
    fi
    tag="$(tag_name "$target" "$best")"
    if [[ -n "$(remote_tag_commit "$tag")" ]] && ! release_missing "$tag"; then
      continue
    fi

    PENDING_TARGETS="${PENDING_TARGETS}${target} ${best_url} ${best}"$'\n'
  done
}

# Prints the pending targets of the PR <url>, space separated.
pending_targets_of() {
  local url="$1" target pr_url version found=""

  while read -r target pr_url version; do
    if [[ "$pr_url" == "$url" ]]; then
      found="${found:+$found }$target"
    fi
  done <<<"$PENDING_TARGETS"

  printf '%s\n' "$found"
}

# Succeeds when the request names a version of <target> higher than <version>.
requests_higher_version() {
  local target="$1" version="$2" requested="" explicit=""

  case "$target" in
    project)
      requested="$RELEASE_PROJECT"
      explicit="$PROJECT_VERSION"
      ;;
    nodejs-client)
      requested="$RELEASE_NODEJS_CLIENT"
      explicit="$NODEJS_CLIENT_VERSION"
      ;;
    python-client)
      requested="$RELEASE_PYTHON_CLIENT"
      explicit="$PYTHON_CLIENT_VERSION"
      ;;
    cli)
      requested="$RELEASE_CLI"
      explicit="$CLI_VERSION"
      ;;
  esac

  [[ "$requested" == "true" && -n "$explicit" ]] && version_gt "$explicit" "$version"
}

# Succeeds when the request names a higher version for every one of <targets>
# of the last parsed head: that PR is then given up and ignored.
request_supersedes() {
  local target

  for target in $1; do
    requests_higher_version "$target" "$(head_version "$target")" || return 1
  done
}

# Prints what each of the pending <targets> of the last parsed head lacks: its
# tag (and so its release too) or only its GitHub release.
missing_items() {
  local target tag item list=""

  for target in $1; do
    tag="$(tag_name "$target" "$(head_version "$target")")"
    item="tag $tag"
    if [[ -n "$(remote_tag_commit "$tag")" ]]; then
      item="GitHub release $tag"
    fi
    list="${list:+$list, }$item"
  done

  printf '%s\n' "$list"
}

# Prints the command that finishes the PR of the last parsed head.
finish_command() {
  local target version command="scripts/release.sh"

  for target in project nodejs-client python-client cli; do
    version="$(head_version "$target")"
    [[ -n "$version" ]] || continue
    command="$command --$target $version"
  done

  printf '%s\n' "$command"
}

# Returns when no merged release PR has a pending target, or the request gives
# them all up, leaving PR_MERGED "false". When one matches the request, sets
# PR_URL, PR_MERGED and its versions, drops its superseded targets from
# TARGETS and returns, or exits 0 on a dry run. Otherwise reports the pending
# PRs and exits. Changes nothing.
resume_merged_pr() {
  local prs url head targets target version tag kept=""
  local listed="" count=0 found_url="" found_head="" found_targets=""

  prs="$(merged_prs)" || fail "Could not list the merged PRs with gh."
  [[ -n "$prs" ]] || return 0

  read_remote_tags
  find_pending_targets "$prs"
  [[ -n "$PENDING_TARGETS" ]] || return 0

  while IFS=$'\t' read -r url head; do
    parse_release_head "$head" || continue
    targets="$(pending_targets_of "$url")"
    [[ -n "$targets" ]] || continue
    if request_supersedes "$targets"; then
      continue
    fi

    listed="${listed}  ${head} ${url}"$'\n'
    listed="${listed}    missing: $(missing_items "$targets")"$'\n'
    listed="${listed}    finish with: $(finish_command)"$'\n'

    if head_matches_request; then
      count=$((count + 1))
      found_url="$url"
      found_head="$head"
      found_targets="$targets"
    fi
  done <<<"$prs"

  [[ -n "$listed" ]] || return 0

  if [[ $count -ne 1 ]]; then
    printf 'Merged release PRs lack tags or GitHub releases:\n%s' "$listed" >&2
    if [[ $count -eq 0 ]]; then
      fail "None matches the request: nothing was changed."
    fi
    fail "More than one matches the request: name the versions of one of them."
  fi

  parse_release_head "$found_head"
  printf 'Found the merged release PR of this request: %s %s\n' "$found_head" "$found_url"
  printf 'Missing: %s\n' "$(missing_items "$found_targets")"

  if [[ "$DRY_RUN" == "true" ]]; then
    exit 0
  fi

  PR_URL="$found_url"
  PR_MERGED="true"
  PROJECT_VERSION="$HEAD_PROJECT_VERSION"
  NODEJS_CLIENT_VERSION="$HEAD_NODEJS_CLIENT_VERSION"
  PYTHON_CLIENT_VERSION="$HEAD_PYTHON_CLIENT_VERSION"
  CLI_VERSION="$HEAD_CLI_VERSION"

  for target in $TARGETS; do
    version="$(head_version "$target")"
    tag="$(tag_name "$target" "$version")"

    # A tag on origin stays in the run, for its release, unless origin went
    # past it.
    if [[ " $found_targets " != *" $target "* ]] &&
      { [[ -z "$(remote_tag_commit "$tag")" ]] ||
        remote_has_higher_version "$target" "$version"; }; then
      echo "Not tagging or releasing $tag: a newer release of $target supersedes it."
    else
      kept="${kept:+$kept }$target"
    fi
  done
  TARGETS="$kept"
}

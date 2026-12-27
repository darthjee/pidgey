# Plan: Make scripts/release.sh create the GitHub release of each tag

Issue: [419-make-scripts-release-sh-create-the-github-release-of-each-tag.md](../issues/419-make-scripts-release-sh-create-the-github-release-of-each-tag.md)

## Overview

`scripts/release.sh` creates the GitHub release of each tag it pushes (project, Node.js client and CLI), after the tag is on origin, titled with the tag name and carrying GitHub's generated notes. A release that already exists is skipped. This is a single-owner change in `scripts/` and is planned for `infra`.

See [infra.md](infra.md) for the full plan.

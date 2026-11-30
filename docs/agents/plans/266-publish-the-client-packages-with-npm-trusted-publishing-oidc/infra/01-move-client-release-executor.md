# Move the client-release executor to Node 24, pinned by digest

npm trusted publishing needs npm 11.5.1 or later; no Node 22 release bundles npm 11. Move the `client-release` executor, shared by `pack_package` and `publish_package`, from `cimg/node:22.12.0` to `cimg/node:24.22.3@sha256:fd58086d53f0713edf07da6e57b383fd386f6199ea82ad546fd4debbf3604b3d` (re-check the digest with `docker buildx imagetools inspect cimg/node:24.22.3` or the Docker Hub API; use the multi-arch index digest).

Rewrite the executor comment: it is no longer "the clients' Node floor"; it is the release image, chosen for npm ≥ 11.5.1 (trusted publishing), pinned by digest, shared by both jobs so the byte comparison holds. The floor stays tested by the `cimg/node:22.12.0` instance of `clients_checks` (unchanged). Update the comment above `pack_package` / `publish_package` ("The publish job holds the npm token") to say it holds no npm secret and publishes with an OIDC ID token.

## Files to Change
- `.circleci/config.yml` — `executors.client-release.docker[0].image`, the executor comment, and the comment of the release jobs.

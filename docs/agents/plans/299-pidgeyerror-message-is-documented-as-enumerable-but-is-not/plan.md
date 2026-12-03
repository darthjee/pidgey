# Plan: PidgeyError.message is documented as enumerable but is not

Issue: [299-pidgeyerror-message-is-documented-as-enumerable-but-is-not.md](../../issues/299-pidgeyerror-message-is-documented-as-enumerable-but-is-not.md)

## Overview

Make `PidgeyError.message` an enumerable own property, so the code matches its JSDoc and the area doc, and update the usage guide and the changelog. The whole change sits in the `pidgey-client` package and its guide, owned by the `nodejs` agent.

See [nodejs.md](nodejs.md) for the full plan.

# Register the tree

- `docs/README.md`:
  - add six rows to the `Guides` table, one per new file, each with a link and a one-line summary, in the same shape as the existing rows and placed after the `pidgey-api` rows;
  - widen the intro sentence ("for anyone using a Pidgey through its API") so it also covers users of the official Node.js library.
- `docs/guides/pidgey-api/README.md`: replace "The options of the packages are documented on their npm pages." with a pointer to `../pidgey-nodejs/README.md` for the library. Keep the `Scenario | Option` table as it is.
- `AGENTS.md`:
  - add a `[Pidgey Node.js client guide](docs/guides/pidgey-nodejs/README.md)` row to the `Documentation` table, after the API guide row;
  - generalize rule 2 from "the affected files of `docs/guides/pidgey-api/`" to the affected files of `docs/guides/` (the API guide for the public `/v1` surface or token acquisition, a client guide for a change to that client's options or behaviour);
  - adjust the "consumer-facing guide lives under" sentence to the plural.

## Files to Change
- `docs/README.md` — six rows, intro sentence.
- `docs/guides/pidgey-api/README.md` — one sentence replaced.
- `AGENTS.md` — new Documentation row, generalized rule 2.

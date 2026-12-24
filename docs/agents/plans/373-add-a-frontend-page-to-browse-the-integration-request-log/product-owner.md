# product-owner Plan: Add a frontend page to browse the integration request log

Main plan: [plan.md](plan.md)

## Shared contracts

See [plan.md#shared-contracts](plan.md#shared-contracts) for the full contract. Document the
screen (route, nav location, columns, filter, pagination, empty states) and the
endpoint/client pairing exactly as frontend builds them — do not restate or redecide any of it.

## Steps

- [01 — screens.md: the new Request log screen](product-owner/01-screens-doc.md)
- [02 — testing.md: definition of done and fixtures](product-owner/02-testing-doc.md)
- [03 — api-compatibility.md: the new endpoint row](product-owner/03-api-compatibility-doc.md)

## Notes

- These doc updates land in the same change set as frontend's code, once the screen exists to
  describe accurately — do not write them from the plan alone if frontend's implementation
  ends up diverging from it in some small way; describe what was actually built.

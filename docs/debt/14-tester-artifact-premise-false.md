# ~~The `tester` role cannot persist its own artifacts~~ — the premise was FALSE. Closed 2026-07-29.


- **Status:** ✅ **struck.** **The `tester` role can write `.md` files.** v1.0.5 dispatch ⑦ was told to
  try it and report which was true; it wrote **both** `docs/reports/v1-0-5-visual-audit.md` and
  `docs/reports/v1-0-5-tests.md` **on the first attempt, with no failure.**
- **Kept as a tombstone**, because the *lesson* outlives the item and the item itself was wrong.

The original claim (v1.0.4, dispatch ⑤): the `tester` subagent cannot write `.md`, so v1.0.4's
visual-audit checklist existed **only inside a returned agent message** until Lead persisted it by hand.

**What actually happened is worse than a tool limitation and more useful to know:** the artifact nearly
evaporated in v1.0.4, someone inferred a capability boundary from that near-miss, and the inference was
written into the register as fact and believed for a full release — **while the role's own tool list said
otherwise the whole time.** Nobody tested it until a brief explicitly said *"try it and report which is
true."*

> **The durable lesson, and the reason this tombstone stays:** a debt item asserting that something
> *cannot* be done is a **claim**, and claims decay exactly like the documented-path class in #23b. When
> a register entry and a tool list disagree, **the register is the one that was written by inference.**

**The real obligation survives its false diagnosis:** *persisting any subagent artifact that exists only
in a returned message* is still a non-optional Lead step. The near-miss it came from was genuine — the
cause was simply never the tool.

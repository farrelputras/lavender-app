# Delivery-process debt carried out of v1.0.5


- **Status:** open — **process, not code.** Lands in `docs/agents/`, not the app.
- **First found:** v1.0.5 execution.

### a) 🔴 The release report is a **single-writer** artifact, and nothing enforces it

Two Lead sessions raced on `docs/reports/v1-0-5.md`. **Only luck prevented a clobber** — a ~3,700-line
document that is the sole record of the release, with no locking, no merge strategy, and an editing
model where the second writer silently wins.

> **The rule, adopt it immediately:** treat an unexplained *"file has been modified on disk"* warning on
> a release report as a **stop-and-check**, never as a prompt to re-read and append. And do not run two
> Lead sessions against one release report at all.

### b) The `C-5` class: a documented path that never existed

`app/utils/editLogic.ts` was referenced in planning documents through several sessions. **It has never
existed** — the real file is `app/screens/RentalDetailScreen.editLogic.ts`. Nobody caught it until an
agent went to open it. This is the seventh factual correction of the release and every one was caught by
**an agent reading a file**, never by a reviewer reading a document. Recorded as a class, not an
incident: **a path in a plan is a claim, and claims in plans are unverified until something opens them.**

### c) Noticed in v1.0.5, deliberately not acted on

Dispatch ⑨ flagged rather than silently absorbing: three pre-existing `no-unused-styles` errors;
`PembayaranSheet`'s remaining inline styles and its `rgba(0,0,0,0.4)` colour literal;
`HutangDetailScreen`'s unused `handleAddPayment`. Also outstanding from the same release: ⑥'s D-4 and
⑪'s stale **line-reference comments** inside the AC-9 characterisation instrument — comment text only,
pointing at offsets the D-5 migration has since moved. **The instrument's assertions are correct; its
comments lie about where things are.** Whoever legitimately opens that file next should fix them and
nobody should open it just for that.

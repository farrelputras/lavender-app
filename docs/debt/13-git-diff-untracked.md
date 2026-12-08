# `git diff` is blind to untracked files — and this project's new test files are untracked


- **Status:** the **specific instance is closed** (v1.0.4's `test(v1.0.4)` commit tracked all 14 files).
  Kept as a **standing note**, because the trap recurs for every newly-authored test file.
- **First found:** v1.0.4 execution, 2026-07-22 — hit **three separate times** in one release.
- **Severity:** process only — but it defeats scope-and-cleanliness proofs, which is how an unreviewed
  change ships.

`git diff` reports **nothing** for a file git has never tracked; it does not warn, it returns empty.
Three separate scope/cleanliness proofs in v1.0.4 had to fall back to file mtimes or the session's own
edit record, because the test files under review were untracked and `git diff` reported them clean.

**Check `git status --short` (or `git add -N` first) before trusting a `git diff` as a scope proof** —
especially when the work under review *creates* files, which every test-authoring dispatch does.

### It recurred in v1.0.5 (2026-07-29), including against the session that was documenting it

- A resuming Lead read the previous session's handoff as recording a **CLEAN** working tree. `git status`
  showed an **untracked handoff `.md`**. Harmless in substance — a document, no fence disturbed — but the
  claim was reached via a check structurally incapable of falsifying it.
- Dispatch ⑦ then created **11 untracked files** (10 test suites + one helper), every one invisible to
  every diff-based fence proof run against the release.

> **The mechanism, stated once so it stops surprising people:** `git diff` walks *tracked* paths. A file
> git has never hashed has **no index entry**, so there is no "before" side to diff against — it is not
> reported as changed because the diff machinery does not know it exists. Only `git status`, which walks
> the filesystem, sees it. **A subagent adding a new file under a fenced path would come back green from
> every diff-based fence proof ever run.** That is the failure this note exists to prevent, and it is why
> v1.0.5's fence proofs pair `--stat` with `git status --short` rather than trusting either alone.

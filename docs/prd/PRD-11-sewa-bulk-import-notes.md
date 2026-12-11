# PRD-11 — notes

## A-1 (2026-12-09) — template widened to the paper form

Farrel's call 2026-12-09, recorded as a scope decision in `docs/releases/admin-panel-v1-0-2.md` ("PRD-11
OQ-1 answered: template is widened"): a 14-column template would import rentals that the PRD-10 form
itself refuses, because the snapshot columns it leaves empty are the ones Mom reads off the paper.

What changed, and why 22 rather than "14 + 8 new":

| Change | Reason |
|---|---|
| `penyewa` → `penyewa_nama` | It is no longer a `users.name` key to resolve; it is the snapshot value passed through (BR-4's post-PRD-10 branch, now the only branch). |
| + `penyewa_nim`, `penyewa_kampus`, `penyewa_phone`, `penyewa_alamat`, `teman_nama`, `teman_phone` | The 7 snapshot columns `20261209102217` adds to `rentals`; minus `penyewa_nama`, renamed above. |
| + `jaminan`, `dp` | PRD-10's jaminan textarea and DP-as-payment. `dp` maps to one `newPayments` CASH entry, exactly as the form does. |
| New columns appended **after** `catatan` | Existing column positions stay put, so a file Farrel already filled from the old template still parses its old columns correctly. Same precedent as PRD-9 BR-9 appending `vehicle_category` last. |

`penyewa_phone` is the only newly-required column: PRD-10 BR-6 makes No. HP pemakai required, and an
imported rental without a phone number is one Mom cannot call about. Everything else optional, matching
the form.

Validation consequence: BR-5's "penyewa ada & unik" is gone — there is nothing to look up. The preview now
checks presence only, same as `Buat sewa`.

## Status bookkeeping

Moved from "designed, not scheduled" to scheduled: **admin-panel v1.0.2**, second slice after PRD-12
(`docs/releases/admin-panel-v1-0-2.md`). Suite baseline is v1.0.1's final **59 / 262**, not the 39 the PRD
inherited from v1 — AC-11 updated accordingly.

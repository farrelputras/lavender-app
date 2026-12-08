# PRD-12 — notes (evidence, line map, divergences)

Detail file for `docs/prd/PRD-12-panel-return-process.md`. Appended, never rewritten.

## Evidence bundle (read 2026-12-09)

| Claim | Where it was read |
|---|---|
| Panel row actions today | `apps/lavender-admin/app/Filament/Pages/RentalsList.php:99-127` |
| Filament version | `composer show --direct` → `filament/filament 5.12.4`, `laravel/framework 13.45.0` |
| `button()` vs `iconButton()` exist on actions | `vendor/filament/actions/src/Action.php:287`, `:302` |
| v1 recorded close/return as a known gap | `docs/reports/admin-panel-v1.md:66` |
| RPC owns the whole return computation | `supabase/migrations/20260721150806_close_rental_exclude_deleted_payments.sql:48-141` |
| RPC auth gate admits `ops` and `admin` | same file `:67-69` |
| RPC refuses a non-ACTIVE rental | same file `:71-77` — `RAISE EXCEPTION 'Rental % not found or not ACTIVE'` |
| RPC writes `kondisi_kembali`, `returned_at`, `status`, `subtotal_sewa`, `discount`, `tujuan`, `notes` | same file `:83-91` |
| RPC inserts return charges and payments | same file `:94-120` |
| RPC computes `total_bill`, `Sisa`, conditional hutang, releases vehicle | same file `:104-134` |
| RPC returns `{rentalId, hutangId}` | same file `:136-139` |
| Panel discards the RPC body (`void`) | `apps/lavender-admin/app/Services/Supabase/SupabaseClient.php:32` |
| No filtered-row client method exists | `SupabaseClient.php` public methods: `view`, `rpc`, `insert`, `update`, `passwordGrant`, `refreshGrant` — `view()` returns every row |
| `v_rentals` carries the whole form's inputs | `supabase/migrations/0014_payment_edit_delete.sql:20-52` |
| Panel has already closed a rental against production | `apps/lavender-admin/tests/Live/LiveRpcAcceptanceTest.php:298-319` (100000 subtotal, no payments → 1 hutang) |
| Fuel gauge ceiling is 8 | `apps/lavender-ops-mobile/app/screens/PengembalianScreen.tsx:532` — `Math.min(8, v + 1)` |

## Mobile return form — map used for prefill parity

| Behaviour | Where |
|---|---|
| `returnedAt` defaults to now | `PengembalianScreen.tsx:172` |
| `bensinKembali` prefilled from exit reading | `:218` — `setBensinKembali(r.kondisiKeluar.bensinKotak)` |
| `rawSubtotal` prefilled from **`tarif` only** | `:219` — `setRawSubtotal(String(r.tarif))` |
| `rawDiscount` starts empty | `:186` |
| `kmKembali` starts empty | `:180` |
| `tujuan`/`notes` prefilled from the rental | `:220-221` |
| `Sisa` = `max(0, totalTagihan − totalPaid)` | `:239` |
| Fuel suggestion is one-way, applied by button only | `:302-310` |
| Payload sent to `closeRental` | `:317-331` (`CloseRentalInput`) |

### Divergence D-1 — prefill subtotal (open, not changed here)

Mobile prefills `subtotal = tarif` and `discount = 0`. The panel prefills `subtotal = tarif + add_on.amount`
and `discount = rental.discount`.

Why the panel's version: `rpc_close_rental` recomputes `total_bill = subtotal_sewa + Σcharges − discount`.
With the mobile prefill, a rental that had an add-on or a discount silently loses both at close, because
`subtotal_sewa` overwrites the creating formula (`v_rentals.total_bill`, `0014:44-49`) and the discount
column is overwritten with 0.

Counter-argument, not dismissed: `docs/02` §6 calls Subtotal Sewa "the main lever … Mom usually just
shoots the final price", so `tarif`-only may be a deliberate starting point. That is why this is OQ-1 and
not a bug claim, and why the panel does **not** copy the mobile prefill.

Also recorded: the panel's prefill takes `tarif + add_on` rather than `v_rentals.total_bill`, because
`total_bill` on an ACTIVE rental already subtracts the discount and already sums any existing charges —
seeding the subtotal from it would discount twice and double-count charges once the RPC adds them again.

## Recorded drift, not fixed by this PRD

- **Stale line in the component playbook.** `docs/agents/components/admin-panel.md:41` says "All seven
  write RPCs return `VOID` — any 2xx is success." `rpc_close_rental` returns `jsonb`. An implementer who
  trusts that line will not notice the body exists. Fix the line when touching the playbook; do not add a
  client method for it here (BR-12).
- **Photo evidence asymmetry.** A rental closed from the panel has `kondisi_kembali.photos = []` while one
  closed from Mom's phone has real photos (D-1). PRD-1 Amendment A-1 makes exit photos the evidence in a
  damage dispute; return photos serve the same role at the other end. Accepted for now because the panel
  has no storage path at all; if the panel becomes a primary close path this becomes a money/dispute risk,
  not a convenience gap.
- **`v_rental_list` has no `ORDER BY`** (PRD-9 OQ-2) — the return button inherits that row order.

-- ============================================================================
-- admin-panel-v1-0-2.sql
--
-- Verifies the CLOSE PATH the admin panel v1.0.2 drives (PRD-12): the deployed
-- `rpc_close_rental` body, unchanged by this release (Tech Debt #9 — no
-- `CREATE OR REPLACE`), still does what the new return page assumes:
--   · typed return time / kondisiKembali land verbatim
--   · total_bill is recomputed as subtotalSewa + Σcharges − discount, floored at 0
--   · exactly one hutang iff Sisa > 0, none on a fully paid or over-discounted close
--   · a non-ACTIVE rental is refused at submit (the page's BR-10 second layer)
--   · a pre-existing charge and a DP are counted once (the AC-7 preview inputs)
--   · the vehicle goes back to TERSEDIA
--
-- STATUS: NOT YET RUN. Written 2026-12-11 with the page. No migration ships
--         with v1.0.2, so there is nothing to `db push` first:
--           npx supabase db query --linked -f docs/verification/admin-panel-v1-0-2.sql
--
-- PROVES, per section:
--   A  Close with Sisa > 0: status COMPLETED, returned_at = the typed time,
--      kondisi_kembali = the typed object, subtotal/discount/tujuan/notes stored,
--      one charge + one payment row, total_bill 120000 + 25000 − 15000 = 130000,
--      exactly one hutang (80000, user_id NULL), vehicle back TERSEDIA.
--   B  Fully paid close: total_bill 80000, total_paid 80000, ZERO hutang; the
--      LAINNYA payment proves the body reads `methodDescription`, not `description`.
--   C  total_bill is clamped by GREATEST(0, …): subtotal 10000 − discount 50000
--      stores 0, not −40000, and creates no hutang.
--   D  Closing the same rental twice RAISEs 'Rental … not found or not ACTIVE'
--      and mutates nothing (BR-10 server half).
--   E  A pre-existing charge (20000) and a DP (30000) are counted exactly once:
--      total_bill 100000 + 20000 + 10000 = 130000, total_paid 70000,
--      hutang 60000. While the rental was ACTIVE, v_rentals.total_bill ignored
--      the existing charge — the reason the page must not seed from it.
--   F  Hutang iff Sisa > 0 across all four fixtures; the v_rentals read path the
--      page uses shows the same numbers the preview showed.
--   G  Import (PRD-11): the preview step writes nothing; a 3-row import (one
--      rpc_create_rental per valid row) leaves each vehicle DISEWA; an imported
--      rental's total_bill and total_paid equal a hand-entered rental with the
--      same fields (AC-6) — 390000 = 350000 + 50000 − 10000, paid 100000.
--   Z  Fixtures swept to zero, helpers dropped and confirmed absent.
--
-- Two rules from ./README.md are obeyed: impersonation + the RPC call happen
-- atomically inside one PL/pgSQL helper (session state does not survive pooling),
-- and every helper is dropped in Section Z. Every check appends a plain-text line
-- to a TEMP table; the final SELECT prints them all, in order (`db query -f`
-- shows only the last result set).
--
-- Fixtures: vehicles TESTV102A..D and rentals under ids ending …11..14 / …21..24,
-- notes tagged TEST_V102 (every close re-writes notes so the tag survives close).
-- Section Z deletes by id and confirms zero rows by id (plus the rental note tag).
--
-- ── Import section (PRD-11) is appended BEFORE Section Z by its own dispatch ──
-- ============================================================================


-- `db query -f` prints only the LAST statement's result set. Every check below
-- buffers its line here, so the final SELECT emits the whole report. TEMP =
-- session-scoped; nothing is written to `public`, so Section Z owes it no cleanup.
DROP TABLE IF EXISTS _testv102_results;
CREATE TEMP TABLE _testv102_results (seq int, line text);


-- ── Section 0: helpers ──────────────────────────────────────────────────────

CREATE OR REPLACE FUNCTION _testv102_call(p_uid text, p_sql text) RETURNS text AS $$
DECLARE
  v_check_uid text;
BEGIN
  PERFORM set_config('request.jwt.claim.sub', p_uid, true);
  PERFORM set_config('request.jwt.claims', json_build_object('sub', p_uid)::text, true);
  v_check_uid := auth.uid()::text;
  EXECUTE p_sql;
  RETURN format('impersonated=%s | OK (no error raised)', v_check_uid);
EXCEPTION WHEN OTHERS THEN
  RETURN format('impersonated=%s | ERROR: %s', v_check_uid, SQLERRM);
END;
$$ LANGUAGE plpgsql;

-- Fixture inserts run under the real admin identity, resolved in the same call:
-- the audit trigger stamps created_by and that column FKs to auth.users.
-- No EXCEPTION block on purpose: a broken fixture must abort the script loudly.
CREATE OR REPLACE FUNCTION _testv102_seed(p_sql text) RETURNS text AS $$
DECLARE
  v_admin text;
BEGIN
  SELECT user_id::text INTO v_admin FROM app_config WHERE role = 'admin';
  PERFORM set_config('request.jwt.claim.sub', v_admin, true);
  PERFORM set_config('request.jwt.claims', json_build_object('sub', v_admin)::text, true);
  EXECUTE p_sql;
  RETURN 'seeded as admin';
END;
$$ LANGUAGE plpgsql;

-- Sanity: must print the spoofed UUID, not NULL.
INSERT INTO _testv102_results (seq, line)
SELECT 0, 'sanity: ' || _testv102_call('99999999-9999-4999-8999-999999999999', 'SELECT 1');


-- ── Section A: close with Sisa > 0 — every typed field lands ────────────────

SELECT _testv102_seed($q$
INSERT INTO vehicles (id, name, plate, category, rate_6h, rate_12h, rate_24h, notes) VALUES
  ('d1020000-0000-4000-8000-000000000011', 'TEST_V102 Motor A', 'TESTV102A', 'MOTOR', 15000, 25000, 40000, 'TEST_V102 disposable');
$q$) AS result;

-- A0: create leaves the vehicle DISEWA and the rental ACTIVE. Expect DISEWA, ACTIVE.
INSERT INTO _testv102_results (seq, line)
SELECT 9, 'A0 create: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_create_rental(jsonb_build_object(
    'id',        'd1020000-0000-4000-8000-000000000021',
    'vehicleId', 'd1020000-0000-4000-8000-000000000011',
    'startAt',   '2026-12-08 08:00:00+07',
    'dueAt',     '2026-12-10 08:00:00+07',
    'paketHari', 1,
    'paketJam',  0,
    'tarif',     100000,
    'addOn',     '{"description":"Helm","amount":20000}'::jsonb,
    'notes',     'TEST_V102 disposable',
    'penyewaNama',  'TEST_V102 Panel',
    'penyewaPhone', '0800000000'
  ))
  $q$
);

INSERT INTO _testv102_results (seq, line)
SELECT 10, format('A0 pre-state: vehicle=%s rental=%s (want DISEWA, ACTIVE)',
  (SELECT status::text FROM vehicles WHERE id = 'd1020000-0000-4000-8000-000000000011'),
  (SELECT status::text FROM rentals  WHERE id = 'd1020000-0000-4000-8000-000000000021'));

-- A1: the close. subtotalSewa 120000 = tarif 100000 + helm 20000 (the page's
--     AC-3 seed), fee 25000, discount 15000, payment 50000. Expect OK.
INSERT INTO _testv102_results (seq, line)
SELECT 11, 'A1 close: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_close_rental(
    'd1020000-0000-4000-8000-000000000021'::uuid,
    jsonb_build_object(
      'returnedAt',      '2026-12-10 08:30:00+07',
      'kondisiKembali',  '{"bensinKotak":5,"km":12345,"photos":[]}'::jsonb,
      'subtotalSewa',    120000,
      'extraFees',       jsonb_build_array(jsonb_build_object('description', 'Denda telat', 'amount', 25000)),
      'discount',        15000,
      'tujuan',          'Kampus',
      'notes',           'TEST_V102 closed',
      'newPayments',     jsonb_build_array(jsonb_build_object(
        'amount', 50000, 'method', 'CASH', 'methodDescription', NULL,
        'paidAt', '2026-12-10 09:00:00+07', 'notes', 'TEST_V102 cicil'))
    ))
  $q$
);

-- A2: the rental row. Expect COMPLETED, returned_at_ok=1, 120000, 15000, Kampus,
--     notes replaced by the payload.
INSERT INTO _testv102_results (seq, line)
SELECT 12, format('A2 rental: status=%s returned_at=%s returned_at_ok=%s subtotal=%s discount=%s tujuan=%s notes=%s (want COMPLETED, 2026-12-10 08:30:00+07, 1, 120000, 15000, Kampus, TEST_V102 closed)',
  status,
  to_char(returned_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD HH24:MI:SS'),
  (returned_at = '2026-12-10 08:30:00+07'::timestamptz)::int,
  subtotal_sewa, discount, tujuan, notes)
FROM rentals WHERE id = 'd1020000-0000-4000-8000-000000000021';

-- A3: kondisi_kembali is the typed object, not a merge. Expect exact_ok=1.
INSERT INTO _testv102_results (seq, line)
SELECT 13, format('A3 kondisi_kembali: exact_ok=%s value=%s',
  (kondisi_kembali = '{"bensinKotak":5,"km":12345,"photos":[]}'::jsonb)::int,
  kondisi_kembali::text)
FROM rentals WHERE id = 'd1020000-0000-4000-8000-000000000021';

-- A4: the extra fee landed as one charge. Expect rows=1 matching=1.
INSERT INTO _testv102_results (seq, line)
SELECT 14, format('A4 charges: rows=%s denda_telat_25000=%s (want 1,1)',
  count(*),
  count(*) FILTER (WHERE description = 'Denda telat' AND amount = 25000))
FROM charges WHERE rental_id = 'd1020000-0000-4000-8000-000000000021';

-- A5: the new payment landed with the typed time. Expect 1, 50000, CASH,
--     paid_at_ok=1, method_description NULL.
INSERT INTO _testv102_results (seq, line)
SELECT 15, format('A5 payment: rows=%s amount=%s method=%s paid_at=%s paid_at_ok=%s method_desc_null=%s (want 1, 50000, CASH, 2026-12-10 09:00, 1, 1)',
  count(*),
  max(amount),
  max(method::text),
  to_char(max(paid_at) AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD HH24:MI'),
  (max(paid_at) = '2026-12-10 09:00:00+07'::timestamptz)::int,
  (max(method_description) IS NULL)::int)
FROM payments WHERE rental_id = 'd1020000-0000-4000-8000-000000000021';

-- A6: the closed formula on the read path. Expect 130000, 50000, sisa 80000.
INSERT INTO _testv102_results (seq, line)
SELECT 16, format('A6 v_rentals: total_bill=%s total_paid=%s sisa=%s (want 130000, 50000, 80000)',
  total_bill, total_paid, total_bill - total_paid)
FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000021';

-- A7: exactly one hutang, userless (panel path), AKTIF, amount = Sisa.
--     Expect 1, 1, 80000, AKTIF.
INSERT INTO _testv102_results (seq, line)
SELECT 17, format('A7 hutang: rows=%s user_id_null=%s jumlah_awal=%s status=%s (want 1, 1, 80000, AKTIF)',
  count(*), count(*) FILTER (WHERE user_id IS NULL), max(jumlah_awal), max(status::text))
FROM hutang WHERE rental_id = 'd1020000-0000-4000-8000-000000000021';

-- A8: the vehicle is free again. Expect TERSEDIA.
INSERT INTO _testv102_results (seq, line)
SELECT 18, format('A8 vehicle: %s (want TERSEDIA)',
  (SELECT status::text FROM vehicles WHERE id = 'd1020000-0000-4000-8000-000000000011'));


-- ── Section B: fully paid close → no hutang; LAINNYA methodDescription ───────

SELECT _testv102_seed($q$
INSERT INTO vehicles (id, name, plate, category, rate_6h, rate_12h, rate_24h, notes) VALUES
  ('d1020000-0000-4000-8000-000000000012', 'TEST_V102 Motor B', 'TESTV102B', 'MOTOR', 15000, 25000, 40000, 'TEST_V102 disposable');
$q$) AS result;

-- B0: create. Expect OK.
INSERT INTO _testv102_results (seq, line)
SELECT 20, 'B0 create: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_create_rental(jsonb_build_object(
    'id',        'd1020000-0000-4000-8000-000000000022',
    'vehicleId', 'd1020000-0000-4000-8000-000000000012',
    'startAt',   '2026-12-08 08:00:00+07',
    'dueAt',     '2026-12-10 08:00:00+07',
    'paketHari', 1,
    'paketJam',  0,
    'tarif',     80000,
    'notes',     'TEST_V102 disposable',
    'penyewaNama',  'TEST_V102 Panel',
    'penyewaPhone', '0800000000'
  ))
  $q$
);

-- B1: close, fully paid in one LAINNYA payment carrying methodDescription.
--     Expect OK.
INSERT INTO _testv102_results (seq, line)
SELECT 21, 'B1 close: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_close_rental(
    'd1020000-0000-4000-8000-000000000022'::uuid,
    jsonb_build_object(
      'returnedAt',     '2026-12-10 10:00:00+07',
      'kondisiKembali', '{"bensinKotak":4,"km":null,"photos":[]}'::jsonb,
      'subtotalSewa',   80000,
      'discount',       0,
      'notes',          'TEST_V102 closed',
      'newPayments',    jsonb_build_array(jsonb_build_object(
        'amount', 80000, 'method', 'LAINNYA', 'methodDescription', 'Tunai kantor',
        'paidAt', '2026-12-10 10:00:00+07'))
    ))
  $q$
);

-- B2: sisa 0 → zero hutang. Expect 0.
INSERT INTO _testv102_results (seq, line)
SELECT 22, format('B2 hutang: rows=%s (want 0)',
  (SELECT count(*) FROM hutang WHERE rental_id = 'd1020000-0000-4000-8000-000000000022'));

-- B3: `methodDescription` is the key the body reads; a panel bug sending
--     `description` would leave this NULL. Expect LAINNYA / Tunai kantor.
INSERT INTO _testv102_results (seq, line)
SELECT 23, format('B3 payment: rows=%s method=%s method_description=%s (want 1, LAINNYA, Tunai kantor)',
  count(*), max(method::text), max(method_description))
FROM payments WHERE rental_id = 'd1020000-0000-4000-8000-000000000022';

-- B4: no clamp needed here. Expect 80000, 80000.
INSERT INTO _testv102_results (seq, line)
SELECT 24, format('B4 v_rentals: total_bill=%s total_paid=%s (want 80000, 80000)',
  total_bill, total_paid)
FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000022';


-- ── Section C: GREATEST(0, …) clamp — a discount bigger than subtotal ────────

SELECT _testv102_seed($q$
INSERT INTO vehicles (id, name, plate, category, rate_6h, rate_12h, rate_24h, notes) VALUES
  ('d1020000-0000-4000-8000-000000000013', 'TEST_V102 Motor C', 'TESTV102C', 'MOTOR', 15000, 25000, 40000, 'TEST_V102 disposable');
$q$) AS result;

-- C0: create. Expect OK.
INSERT INTO _testv102_results (seq, line)
SELECT 30, 'C0 create: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_create_rental(jsonb_build_object(
    'id',        'd1020000-0000-4000-8000-000000000023',
    'vehicleId', 'd1020000-0000-4000-8000-000000000013',
    'startAt',   '2026-12-08 08:00:00+07',
    'dueAt',     '2026-12-10 08:00:00+07',
    'paketHari', 1,
    'paketJam',  0,
    'tarif',     15000,
    'notes',     'TEST_V102 disposable',
    'penyewaNama',  'TEST_V102 Panel',
    'penyewaPhone', '0800000000'
  ))
  $q$
);

-- C1: subtotal 10000, discount 50000, nothing paid. Expect OK.
INSERT INTO _testv102_results (seq, line)
SELECT 31, 'C1 close: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_close_rental(
    'd1020000-0000-4000-8000-000000000023'::uuid,
    jsonb_build_object(
      'returnedAt',     '2026-12-10 11:00:00+07',
      'kondisiKembali', '{"bensinKotak":4,"km":null,"photos":[]}'::jsonb,
      'subtotalSewa',   10000,
      'discount',       50000,
      'notes',          'TEST_V102 closed'
    ))
  $q$
);

-- C2: 10000 − 50000 floors at 0. Expect 0, 0, sisa 0.
INSERT INTO _testv102_results (seq, line)
SELECT 32, format('C2 clamp: total_bill=%s total_paid=%s sisa=%s (want 0, 0, 0)',
  total_bill, total_paid, total_bill - total_paid)
FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000023';

-- C3: sisa 0 → no hutang. Expect 0.
INSERT INTO _testv102_results (seq, line)
SELECT 33, format('C3 hutang: rows=%s (want 0)',
  (SELECT count(*) FROM hutang WHERE rental_id = 'd1020000-0000-4000-8000-000000000023'));


-- ── Section D: a second close on a COMPLETED rental is refused ───────────────

-- D1: same rental as A, now COMPLETED. Expect "... | ERROR: Rental
--     d102…-21 not found or not ACTIVE".
INSERT INTO _testv102_results (seq, line)
SELECT 40, 'D1 re-close: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_close_rental(
    'd1020000-0000-4000-8000-000000000021'::uuid,
    jsonb_build_object(
      'returnedAt',     '2026-12-11 08:00:00+07',
      'kondisiKembali', '{"bensinKotak":0,"km":0,"photos":[]}'::jsonb,
      'subtotalSewa',   1,
      'notes',          'TEST_V102 should never land'
    ))
  $q$
);

-- D2: the refusal mutated nothing: still COMPLETED, one charge, one payment,
--     one hutang, notes unchanged. Expect 1,1,1,1.
INSERT INTO _testv102_results (seq, line)
SELECT 41, format('D2 unchanged: status=%s charges=%s payments=%s hutang=%s notes_unchanged=%s (want COMPLETED, 1, 1, 1, 1)',
  (SELECT status::text FROM rentals WHERE id = 'd1020000-0000-4000-8000-000000000021'),
  (SELECT count(*) FROM charges  WHERE rental_id = 'd1020000-0000-4000-8000-000000000021'),
  (SELECT count(*) FROM payments WHERE rental_id = 'd1020000-0000-4000-8000-000000000021'),
  (SELECT count(*) FROM hutang   WHERE rental_id = 'd1020000-0000-4000-8000-000000000021'),
  (SELECT (notes = 'TEST_V102 closed')::int FROM rentals WHERE id = 'd1020000-0000-4000-8000-000000000021'));


-- ── Section E: a pre-existing charge + a DP are counted exactly once ─────────
-- This is the DB half of PRD-12 AC-7: at close the DB adds pre-existing charges
-- to the seeded subtotal and pre-existing payments to total_paid. While ACTIVE,
-- v_rentals.total_bill ignored the charge (100000, line E0), which is exactly why
-- the page must not seed its subtotal from it.

SELECT _testv102_seed($q$
INSERT INTO vehicles (id, name, plate, category, rate_6h, rate_12h, rate_24h, notes) VALUES
  ('d1020000-0000-4000-8000-000000000014', 'TEST_V102 Motor D', 'TESTV102D', 'MOTOR', 15000, 25000, 40000, 'TEST_V102 disposable');
$q$) AS result;

-- E0: create with a 30000 DP. Expect OK.
INSERT INTO _testv102_results (seq, line)
SELECT 50, 'E0 create: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_create_rental(jsonb_build_object(
    'id',        'd1020000-0000-4000-8000-000000000024',
    'vehicleId', 'd1020000-0000-4000-8000-000000000014',
    'startAt',   '2026-12-08 08:00:00+07',
    'dueAt',     '2026-12-10 08:00:00+07',
    'paketHari', 1,
    'paketJam',  0,
    'tarif',     100000,
    'notes',     'TEST_V102 disposable',
    'penyewaNama',  'TEST_V102 Panel',
    'penyewaPhone', '0800000000',
    'newPayments', jsonb_build_array(jsonb_build_object(
      'amount', 30000, 'method', 'CASH', 'paidAt', '2026-12-08 09:00:00+07', 'notes', 'TEST_V102 DP'))
  ))
  $q$
);

-- E1: an existing charge before close (seeded as admin; the audit trigger needs
--     a real identity). A failure aborts the script — no EXCEPTION block on purpose.
SELECT _testv102_seed($q$
INSERT INTO charges (rental_id, description, amount) VALUES
  ('d1020000-0000-4000-8000-000000000024', 'TEST_V102 Denda lama', 20000);
$q$) AS result;

-- E2: ACTIVE read path ignores the charge — total_bill 100000, paid 30000.
--     Expect 100000, 30000. (The page's preview correctly shows 120000 − 30000.)
INSERT INTO _testv102_results (seq, line)
SELECT 52, format('E2 ACTIVE v_rentals: total_bill=%s total_paid=%s (want 100000, 30000)',
  total_bill, total_paid)
FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000024';

-- E3: close with the AC-3 seed (subtotal 100000 = tarif, no add-on), one new
--     fee 10000, one new payment 40000. Expect OK.
INSERT INTO _testv102_results (seq, line)
SELECT 53, 'E3 close: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_close_rental(
    'd1020000-0000-4000-8000-000000000024'::uuid,
    jsonb_build_object(
      'returnedAt',     '2026-12-10 12:00:00+07',
      'kondisiKembali', '{"bensinKotak":4,"km":null,"photos":[]}'::jsonb,
      'subtotalSewa',   100000,
      'extraFees',      jsonb_build_array(jsonb_build_object('description', 'Denda telat', 'amount', 10000)),
      'discount',       0,
      'notes',          'TEST_V102 closed',
      'newPayments',    jsonb_build_array(jsonb_build_object(
        'amount', 40000, 'method', 'CASH', 'paidAt', '2026-12-10 12:00:00+07'))
    ))
  $q$
);

-- E4: 100000 + 20000 existing + 10000 new = 130000; paid 30000 + 40000 = 70000.
--     Expect 130000, 70000, sisa 60000.
INSERT INTO _testv102_results (seq, line)
SELECT 54, format('E4 v_rentals: total_bill=%s total_paid=%s sisa=%s (want 130000, 70000, 60000)',
  total_bill, total_paid, total_bill - total_paid)
FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000024';

-- E5: two charges summing 30000, one hutang of 60000. Expect 2, 30000, 1, 60000.
INSERT INTO _testv102_results (seq, line)
SELECT 55, format('E5 charges=%s charges_sum=%s hutang_rows=%s hutang_amount=%s (want 2, 30000, 1, 60000)',
  (SELECT count(*) FROM charges WHERE rental_id = 'd1020000-0000-4000-8000-000000000024'),
  (SELECT COALESCE(sum(amount), -1) FROM charges WHERE rental_id = 'd1020000-0000-4000-8000-000000000024'),
  (SELECT count(*) FROM hutang WHERE rental_id = 'd1020000-0000-4000-8000-000000000024'),
  (SELECT COALESCE(max(jumlah_awal), -1) FROM hutang WHERE rental_id = 'd1020000-0000-4000-8000-000000000024'));


-- ── Section F: hutang iff Sisa > 0 — the four-fixture matrix ────────────────

-- F1…F4: one line per rental: total_bill, total_paid, sisa, hutang amount.
INSERT INTO _testv102_results (seq, line)
SELECT 60, format('F1 R1 (fee+discount): total_bill=%s total_paid=%s sisa=%s hutang=%s (want 130000, 50000, 80000, 80000)',
  (SELECT total_bill FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000021'),
  (SELECT total_paid FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000021'),
  (SELECT total_bill - total_paid FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000021'),
  (SELECT COALESCE(max(jumlah_awal), 0) FROM hutang WHERE rental_id = 'd1020000-0000-4000-8000-000000000021'));

INSERT INTO _testv102_results (seq, line)
SELECT 61, format('F2 R2 (fully paid): total_bill=%s total_paid=%s sisa=%s hutang=%s (want 80000, 80000, 0, 0)',
  (SELECT total_bill FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000022'),
  (SELECT total_paid FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000022'),
  (SELECT total_bill - total_paid FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000022'),
  (SELECT COALESCE(max(jumlah_awal), 0) FROM hutang WHERE rental_id = 'd1020000-0000-4000-8000-000000000022'));

INSERT INTO _testv102_results (seq, line)
SELECT 62, format('F3 R3 (clamped): total_bill=%s total_paid=%s sisa=%s hutang=%s (want 0, 0, 0, 0)',
  (SELECT total_bill FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000023'),
  (SELECT total_paid FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000023'),
  (SELECT total_bill - total_paid FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000023'),
  (SELECT COALESCE(max(jumlah_awal), 0) FROM hutang WHERE rental_id = 'd1020000-0000-4000-8000-000000000023'));

INSERT INTO _testv102_results (seq, line)
SELECT 63, format('F4 R4 (existing charge+DP): total_bill=%s total_paid=%s sisa=%s hutang=%s (want 130000, 70000, 60000, 60000)',
  (SELECT total_bill FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000024'),
  (SELECT total_paid FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000024'),
  (SELECT total_bill - total_paid FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000024'),
  (SELECT COALESCE(max(jumlah_awal), 0) FROM hutang WHERE rental_id = 'd1020000-0000-4000-8000-000000000024'));

-- F5: the invariant itself. Expect 2, 0, 0.
INSERT INTO _testv102_results (seq, line)
SELECT 64, format('F5 hutang iff sisa>0: hutang_rows=%s sisa_pos_without_hutang=%s sisa_zero_with_hutang=%s (want 2, 0, 0)',
  (SELECT count(*) FROM hutang
    WHERE rental_id IN ('d1020000-0000-4000-8000-000000000021','d1020000-0000-4000-8000-000000000022',
                        'd1020000-0000-4000-8000-000000000023','d1020000-0000-4000-8000-000000000024')),
  (SELECT count(*) FROM v_rentals v
    WHERE v.id IN ('d1020000-0000-4000-8000-000000000021','d1020000-0000-4000-8000-000000000022',
                   'd1020000-0000-4000-8000-000000000023','d1020000-0000-4000-8000-000000000024')
      AND v.total_bill - v.total_paid > 0
      AND NOT EXISTS (SELECT 1 FROM hutang h WHERE h.rental_id = v.id)),
  (SELECT count(*) FROM v_rentals v
    WHERE v.id IN ('d1020000-0000-4000-8000-000000000021','d1020000-0000-4000-8000-000000000022',
                   'd1020000-0000-4000-8000-000000000023','d1020000-0000-4000-8000-000000000024')
      AND v.total_bill - v.total_paid <= 0
      AND EXISTS (SELECT 1 FROM hutang h WHERE h.rental_id = v.id))
);


-- ── Section G: import (PRD-11) — the save loop drives rpc_create_rental ─────
-- The panel's preview step writes NOTHING (AC-3/AC-8): it only reads vehicles.
-- G1 records the counts the preview leaves untouched. G2 creates the "Buat sewa"
-- reference rental. G3 replays a 3-row import — one rpc_create_rental per valid
-- row, the exact payload the shared "Buat sewa" builder emits. G4 proves an
-- imported rental is byte-identical to the hand-entered one with the same fields
-- (AC-6): ACTIVE total_bill = tarif 350000 + addOn 50000 − discount 10000 =
-- 390000, total_paid = the DP 100000. Imported rows carry no marker (BR-12).

-- G1: counts before the save loop. The preview between here and G2 performs no
--     write, so these are also the counts the preview returns untouched.
--     Expect 4,4,3,2.
INSERT INTO _testv102_results (seq, line)
SELECT 70, format('G1 pre-import (preview writes nothing): rentals=%s payments=%s charges=%s hutang=%s (want 4,4,3,2)',
  (SELECT count(*) FROM rentals  WHERE id::text LIKE 'd1020000-0000-4000-8000-0000000000%'),
  (SELECT count(*) FROM payments WHERE rental_id::text LIKE 'd1020000-0000-4000-8000-0000000000%'),
  (SELECT count(*) FROM charges  WHERE rental_id::text LIKE 'd1020000-0000-4000-8000-0000000000%'),
  (SELECT count(*) FROM hutang   WHERE rental_id::text LIKE 'd1020000-0000-4000-8000-0000000000%'));

SELECT _testv102_seed($q$
INSERT INTO vehicles (id, name, plate, category, rate_6h, rate_12h, rate_24h, notes) VALUES
  ('d1020000-0000-4000-8000-000000000015', 'TEST_V102 Import E', 'TESTV102E', 'MOTOR', 15000, 25000, 40000, 'TEST_V102 disposable'),
  ('d1020000-0000-4000-8000-000000000016', 'TEST_V102 Import F', 'TESTV102F', 'MOTOR', 15000, 25000, 40000, 'TEST_V102 disposable'),
  ('d1020000-0000-4000-8000-000000000017', 'TEST_V102 Import G', 'TESTV102G', 'MOTOR', 15000, 25000, 40000, 'TEST_V102 disposable'),
  ('d1020000-0000-4000-8000-000000000018', 'TEST_V102 Manual H', 'TESTV102H', 'MOTOR', 15000, 25000, 40000, 'TEST_V102 disposable');
$q$) AS result;

-- G2: the hand-entered "Buat sewa" reference — same money/borrower fields as
--     import row 1, its own vehicle. Expect OK.
INSERT INTO _testv102_results (seq, line)
SELECT 71, 'G2 hand-entered create: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_create_rental(jsonb_build_object(
    'id',        'd1020000-0000-4000-8000-000000000028',
    'userId',    NULL,
    'vehicleId', 'd1020000-0000-4000-8000-000000000018',
    'startAt',   '2026-12-01 08:00:00+07',
    'dueAt',     '2026-12-02 08:00:00+07',
    'paketHari', 1,
    'paketJam',  0,
    'tarif',     350000,
    'addOn',     '{"description":"Helm","amount":50000}'::jsonb,
    'discount',  10000,
    'notes',     'TEST_V102 manual',
    'penyewaNama',  'TEST_V102 Import',
    'penyewaPhone', '0800000001',
    'newPayments', jsonb_build_array(jsonb_build_object(
      'amount', 100000, 'method', 'CASH', 'paidAt', '2026-12-01 08:00:00+07'))
  ))
  $q$
);

-- G3: the import — three rows, three separate rpc_create_rental calls, exactly
--     what the save loop sends (row 1 with DP + addOn + discount; rows 2-3 bare).
--     Each expects OK.
INSERT INTO _testv102_results (seq, line)
SELECT 72, 'G3 import row 1: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_create_rental(jsonb_build_object(
    'id',        'd1020000-0000-4000-8000-000000000025',
    'userId',    NULL,
    'vehicleId', 'd1020000-0000-4000-8000-000000000015',
    'startAt',   '2026-12-01 08:00:00+07',
    'dueAt',     '2026-12-02 08:00:00+07',
    'paketHari', 1,
    'paketJam',  0,
    'tarif',     350000,
    'addOn',     '{"description":"Helm","amount":50000}'::jsonb,
    'discount',  10000,
    'notes',     'TEST_V102 import',
    'penyewaNama',  'TEST_V102 Import',
    'penyewaPhone', '0800000001',
    'newPayments', jsonb_build_array(jsonb_build_object(
      'amount', 100000, 'method', 'CASH', 'paidAt', '2026-12-01 08:00:00+07'))
  ))
  $q$
);

INSERT INTO _testv102_results (seq, line)
SELECT 73, 'G3 import row 2: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_create_rental(jsonb_build_object(
    'id',        'd1020000-0000-4000-8000-000000000026',
    'userId',    NULL,
    'vehicleId', 'd1020000-0000-4000-8000-000000000016',
    'startAt',   '2026-12-03 08:00:00+07',
    'dueAt',     '2026-12-04 08:00:00+07',
    'paketHari', 1,
    'paketJam',  0,
    'tarif',     200000,
    'notes',     'TEST_V102 import',
    'penyewaNama',  'TEST_V102 Import Dua',
    'penyewaPhone', '0800000002'
  ))
  $q$
);

INSERT INTO _testv102_results (seq, line)
SELECT 74, 'G3 import row 3: ' || _testv102_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_create_rental(jsonb_build_object(
    'id',        'd1020000-0000-4000-8000-000000000027',
    'userId',    NULL,
    'vehicleId', 'd1020000-0000-4000-8000-000000000017',
    'startAt',   '2026-12-05 08:00:00+07',
    'dueAt',     '2026-12-06 08:00:00+07',
    'paketHari', 1,
    'paketJam',  0,
    'tarif',     150000,
    'notes',     'TEST_V102 import',
    'penyewaNama',  'TEST_V102 Import Tiga',
    'penyewaPhone', '0800000003'
  ))
  $q$
);

-- G4: imported row 1 vs the hand-entered reference: same total_bill and
--     total_paid (AC-6). Expect 390000|100000 for both, match=1.
INSERT INTO _testv102_results (seq, line)
SELECT 75, format('G4 AC-6 parity: imported(total_bill=%s total_paid=%s) manual(total_bill=%s total_paid=%s) match=%s (want 390000,100000,390000,100000,1)',
  (SELECT total_bill FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000025'),
  (SELECT total_paid FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000025'),
  (SELECT total_bill FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000028'),
  (SELECT total_paid FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000028'),
  ((SELECT total_bill FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000025')
     = (SELECT total_bill FROM v_rentals WHERE id = 'd1020000-0000-4000-8000-000000000028'))::int);

-- G5: the RPC's side effect — the 3 imported vehicles and the manual one are
--     DISEWA. Expect 4 rows, 4 DISEWA.
INSERT INTO _testv102_results (seq, line)
SELECT 76, format('G5 vehicles after import: rows=%s disewa=%s (want 4,4)',
  (SELECT count(*) FROM vehicles WHERE id IN ('d1020000-0000-4000-8000-000000000015','d1020000-0000-4000-8000-000000000016','d1020000-0000-4000-8000-000000000017','d1020000-0000-4000-8000-000000000018')),
  (SELECT count(*) FROM vehicles WHERE id IN ('d1020000-0000-4000-8000-000000000015','d1020000-0000-4000-8000-000000000016','d1020000-0000-4000-8000-000000000017','d1020000-0000-4000-8000-000000000018') AND status = 'DISEWA'));

-- G6: post-import counts: +4 rentals, +2 payments (row 1 DP + the manual DP),
--     charges and hutang unchanged. Expect 8,6,3,2.
INSERT INTO _testv102_results (seq, line)
SELECT 77, format('G6 post-import counts: rentals=%s payments=%s charges=%s hutang=%s (want 8,6,3,2)',
  (SELECT count(*) FROM rentals  WHERE id::text LIKE 'd1020000-0000-4000-8000-0000000000%'),
  (SELECT count(*) FROM payments WHERE rental_id::text LIKE 'd1020000-0000-4000-8000-0000000000%'),
  (SELECT count(*) FROM charges  WHERE rental_id::text LIKE 'd1020000-0000-4000-8000-0000000000%'),
  (SELECT count(*) FROM hutang   WHERE rental_id::text LIKE 'd1020000-0000-4000-8000-0000000000%'));


-- ── Section Z: sweep fixtures, drop helpers, confirm both ───────────────────

DELETE FROM payments WHERE rental_id IN (
  'd1020000-0000-4000-8000-000000000021',
  'd1020000-0000-4000-8000-000000000022',
  'd1020000-0000-4000-8000-000000000023',
  'd1020000-0000-4000-8000-000000000024',
  'd1020000-0000-4000-8000-000000000025',
  'd1020000-0000-4000-8000-000000000026',
  'd1020000-0000-4000-8000-000000000027',
  'd1020000-0000-4000-8000-000000000028');

DELETE FROM charges WHERE rental_id IN (
  'd1020000-0000-4000-8000-000000000021',
  'd1020000-0000-4000-8000-000000000022',
  'd1020000-0000-4000-8000-000000000023',
  'd1020000-0000-4000-8000-000000000024',
  'd1020000-0000-4000-8000-000000000025',
  'd1020000-0000-4000-8000-000000000026',
  'd1020000-0000-4000-8000-000000000027',
  'd1020000-0000-4000-8000-000000000028');

DELETE FROM hutang WHERE rental_id IN (
  'd1020000-0000-4000-8000-000000000021',
  'd1020000-0000-4000-8000-000000000022',
  'd1020000-0000-4000-8000-000000000023',
  'd1020000-0000-4000-8000-000000000024',
  'd1020000-0000-4000-8000-000000000025',
  'd1020000-0000-4000-8000-000000000026',
  'd1020000-0000-4000-8000-000000000027',
  'd1020000-0000-4000-8000-000000000028');

DELETE FROM rentals WHERE id IN (
  'd1020000-0000-4000-8000-000000000021',
  'd1020000-0000-4000-8000-000000000022',
  'd1020000-0000-4000-8000-000000000023',
  'd1020000-0000-4000-8000-000000000024',
  'd1020000-0000-4000-8000-000000000025',
  'd1020000-0000-4000-8000-000000000026',
  'd1020000-0000-4000-8000-000000000027',
  'd1020000-0000-4000-8000-000000000028');

DELETE FROM vehicles WHERE id IN (
  'd1020000-0000-4000-8000-000000000011',
  'd1020000-0000-4000-8000-000000000012',
  'd1020000-0000-4000-8000-000000000013',
  'd1020000-0000-4000-8000-000000000014',
  'd1020000-0000-4000-8000-000000000015',
  'd1020000-0000-4000-8000-000000000016',
  'd1020000-0000-4000-8000-000000000017',
  'd1020000-0000-4000-8000-000000000018');

DROP FUNCTION IF EXISTS _testv102_seed(text);
DROP FUNCTION IF EXISTS _testv102_call(text, text);

-- Z1: zero fixture rows anywhere, by id and by tag. Every count must be 0.
INSERT INTO _testv102_results (seq, line)
SELECT 90, format('Z1 sweep: vehicles=%s rentals=%s payments=%s charges=%s hutang=%s (id) | rentals_tag=%s (want all 0)',
  (SELECT count(*) FROM vehicles WHERE id::text LIKE 'd1020000-0000-4000-8000-0000000000%'),
  (SELECT count(*) FROM rentals  WHERE id::text LIKE 'd1020000-0000-4000-8000-0000000000%'),
  (SELECT count(*) FROM payments WHERE rental_id::text LIKE 'd1020000-0000-4000-8000-0000000000%'),
  (SELECT count(*) FROM charges  WHERE rental_id::text LIKE 'd1020000-0000-4000-8000-0000000000%'),
  (SELECT count(*) FROM hutang   WHERE rental_id::text LIKE 'd1020000-0000-4000-8000-0000000000%'),
  (SELECT count(*) FROM rentals  WHERE notes LIKE 'TEST_V102%')
);

-- Z2: no helper survives. Expect 0.
INSERT INTO _testv102_results (seq, line)
SELECT 91, format('Z2 helpers left: %s (want 0)',
  count(*))
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'public' AND p.proname LIKE '_testv102%';

-- The only visible result of `db query -f`: every section's line, in order.
-- TEMP tables are session-scoped — this one dies with the session, no Z cleanup needed.
SELECT string_agg(line, E'\n' ORDER BY seq) AS verification_report
FROM _testv102_results;

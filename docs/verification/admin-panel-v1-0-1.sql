-- ============================================================================
-- admin-panel-v1-0-1.sql
--
-- Verifies migration `20261209102217_admin_panel_v1_0_1.sql` — PRD-9 + PRD-10:
-- the vehicle_category column, the LEFT JOIN / snapshot user_name in all three
-- views, a userless `rpc_create_rental`, DP + helm money math, and a userless
-- auto-hutang from `rpc_close_rental`.
--
-- STATUS: NOT YET RUN. Written 2026-12-09 with the migration; Farrel runs it
--         after `npx supabase db push`:
--           npx supabase db query --linked -f docs/verification/admin-panel-v1-0-1.sql
--
-- PROVES, per section:
--   A  v_rental_list.vehicle_category present (last column) and non-null on every
--      row; all three views still expose user_name.
--   B  An `admin` identity can create a rental with no userId: user_id IS NULL,
--      the 7 snapshot columns stored, user_name = the snapshot name in
--      v_rental_list, and the rental shows in v_rentals_due_today (due today).
--   C  A DP of 200000 via newPayments = exactly one CASH payment row and
--      v_rentals.total_paid = 200000.
--   D  add_on {"description":"Sewa helm","amount":20000} on an ACTIVE rental
--      gives total_bill = tarif + 20000 - discount (50000 + 20000 - 5000).
--   E  rpc_close_rental on a userless rental with sisa > 0 creates a hutang with
--      user_id IS NULL, and v_hutang.user_name shows the snapshot name.
--   F  Control: a rental with a real user_id still renders its real user name in
--      all three views (no name regression).
--   Z  Fixtures swept to zero, helper dropped and confirmed absent.
--
-- Two rules from ./README.md are obeyed: impersonation + the RPC call happen
-- atomically inside one PL/pgSQL helper (session state does not survive pooling),
-- and every helper is dropped in Section Z. Every check appends a plain-text line to
-- a TEMP table; the final SELECT prints them all, in order (`db query -f` shows only
-- the last result set).
-- Fixtures are tagged TEST_V101 in notes/plates and are deleted by id in Section Z.
-- ============================================================================


-- `db query -f` prints only the LAST statement's result set. Every check below buffers
-- its line here, so the final SELECT emits the whole report. TEMP = session-scoped;
-- nothing is written to `public`, so Section Z owes it no cleanup.
DROP TABLE IF EXISTS _testv101_results;
CREATE TEMP TABLE _testv101_results (seq int, line text);


-- ── Section 0: helper ───────────────────────────────────────────────────────

CREATE OR REPLACE FUNCTION _testv101_call(p_uid text, p_sql text) RETURNS text AS $$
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

-- Sanity: must print the spoofed UUID, not NULL. An admin uid is expected below.
INSERT INTO _testv101_results (seq, line)
SELECT 0, 'sanity: ' || _testv101_call('99999999-9999-4999-8999-999999999999', 'SELECT 1');

-- Fixture inserts run under the real admin identity, resolved here in the same call.
-- Every audit trigger stamps created_by = auth.uid() on INSERT (0004_triggers.sql:19)
-- and created_by FKs to auth.users, so a fixture insert needs an identity that exists
-- there — the sanity id above does not, and the GUC it leaves behind would otherwise
-- leak into every later plain INSERT. No EXCEPTION block on purpose: a broken fixture
-- must abort the script loudly, as before.
CREATE OR REPLACE FUNCTION _testv101_seed(p_sql text) RETURNS text AS $$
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


-- ── Section A: view shape ───────────────────────────────────────────────────

-- A1: every v_rental_list row carries a valid category. Expect null=0 invalid=0, total>0.
INSERT INTO _testv101_results (seq, line)
SELECT 10, format('A1 vehicle_category: null=%s invalid=%s total=%s (want 0, 0, >0)',
  count(*) FILTER (WHERE vehicle_category IS NULL),
  count(*) FILTER (WHERE vehicle_category NOT IN ('MOTOR', 'MOBIL')),
  count(*))
FROM v_rental_list;

-- A2: all three views still expose user_name. Expect 1,1,1.
INSERT INTO _testv101_results (seq, line)
SELECT 11, format('A2 user_name columns: v_rental_list=%s v_hutang=%s v_rentals_due_today=%s (want 1,1,1)',
  (SELECT count(*) FROM information_schema.columns
    WHERE table_schema = 'public' AND table_name = 'v_rental_list'    AND column_name = 'user_name'),
  (SELECT count(*) FROM information_schema.columns
    WHERE table_schema = 'public' AND table_name = 'v_hutang'         AND column_name = 'user_name'),
  (SELECT count(*) FROM information_schema.columns
    WHERE table_schema = 'public' AND table_name = 'v_rentals_due_today' AND column_name = 'user_name')
);

-- A3: vehicle_category is the LAST column (CREATE OR REPLACE can only append). Expect 1.
INSERT INTO _testv101_results (seq, line)
SELECT 12, format('A3 vehicle_category is last column: %s (want 1)',
  (SELECT CASE WHEN c.ordinal_position = m.max_pos THEN 1 ELSE 0 END
     FROM information_schema.columns c
     JOIN (SELECT max(ordinal_position) AS max_pos
             FROM information_schema.columns
            WHERE table_schema = 'public' AND table_name = 'v_rental_list') m ON true
    WHERE c.table_schema = 'public' AND c.table_name = 'v_rental_list'
      AND c.column_name = 'vehicle_category')
);


-- ── Section B/C/D: userless create by an admin — snapshot, DP, helm ──────────
-- Rental A (…21) on vehicle A (…11): tarif 50000, discount 5000, helm 20000,
-- DP 200000 CASH, no userId key at all. One create serves B, C and D.

SELECT _testv101_seed($q$
INSERT INTO vehicles (id, name, plate, category, rate_6h, rate_12h, rate_24h, notes) VALUES
  ('d1010000-0000-4000-8000-000000000011', 'TEST_V101 Motor A', 'TESTV101A', 'MOTOR', 15000, 25000, 40000, 'TEST_V101 disposable');
$q$) AS result;

-- B1: the create itself. Expect "... | OK (no error raised)".
INSERT INTO _testv101_results (seq, line)
SELECT 20, 'B1 create: ' || _testv101_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_create_rental(jsonb_build_object(
    'id',          'd1010000-0000-4000-8000-000000000021',
    'vehicleId',   'd1010000-0000-4000-8000-000000000011',
    'startAt',     now() - interval '1 hour',
    'dueAt',       now(),
    'paketHari',   1,
    'paketJam',    0,
    'tarif',       50000,
    'discount',    5000,
    'addOn',       '{"description":"Sewa helm","amount":20000}'::jsonb,
    'notes',       'TEST_V101 disposable',
    'penyewaNama',   'Budi Santoso',
    'penyewaNim',    '12345678',
    'penyewaKampus', 'Universitas Test',
    'penyewaPhone',  '081234567890',
    'penyewaAlamat', 'Jl. Test 1',
    'temanNama',     'Siti Aminah',
    'temanPhone',    '089999999999',
    'newPayments', jsonb_build_array(jsonb_build_object(
      'amount', 200000, 'method', 'CASH', 'paidAt', now(), 'notes', 'TEST_V101 DP'))
  ))
  $q$
);

-- B2: the row itself. Expect rows=1 user_id_null=1 and the 7 snapshot values.
INSERT INTO _testv101_results (seq, line)
SELECT 21, format('B2 rental snapshot: rows=%s user_id_null=%s nama=%s nim=%s kampus=%s phone=%s alamat=%s teman=%s teman_phone=%s',
  count(*),
  count(*) FILTER (WHERE user_id IS NULL),
  COALESCE(max(penyewa_nama), '<null>'),
  COALESCE(max(penyewa_nim), '<null>'),
  COALESCE(max(penyewa_kampus), '<null>'),
  COALESCE(max(penyewa_phone), '<null>'),
  COALESCE(max(penyewa_alamat), '<null>'),
  COALESCE(max(teman_nama), '<null>'),
  COALESCE(max(teman_phone), '<null>'))
FROM rentals WHERE id = 'd1010000-0000-4000-8000-000000000021';

-- B3: the Sewa list view shows the snapshot name. Expect user_name='Budi Santoso'.
INSERT INTO _testv101_results (seq, line)
SELECT 22, format('B3 v_rental_list.user_name: %s (want Budi Santoso)',
  COALESCE(max(user_name), '<no row>'))
FROM v_rental_list WHERE id = 'd1010000-0000-4000-8000-000000000021';

-- B4: due today + ACTIVE → the Beranda widget sees it. Expect rows_present=1.
INSERT INTO _testv101_results (seq, line)
SELECT 23, format('B4 v_rentals_due_today: rows_present=%s user_name=%s (want 1, Budi Santoso)',
  count(*), COALESCE(max(user_name), '<no row>'))
FROM v_rentals_due_today WHERE id = 'd1010000-0000-4000-8000-000000000021';

-- C1: exactly one payment row, CASH 200000. Expect payment_rows=1 matching=1.
INSERT INTO _testv101_results (seq, line)
SELECT 30, format('C1 DP payment: payment_rows=%s cash_200000=%s (want 1,1)',
  count(*), count(*) FILTER (WHERE amount = 200000 AND method = 'CASH'))
FROM payments WHERE rental_id = 'd1010000-0000-4000-8000-000000000021';

-- C2: v_rentals.total_paid. Expect 200000.
INSERT INTO _testv101_results (seq, line)
SELECT 31, format('C2 v_rentals.total_paid: %s (want 200000)',
  COALESCE(max(total_paid), -1))
FROM v_rentals WHERE id = 'd1010000-0000-4000-8000-000000000021';

-- D1: the helm add-on shape survived the RPC. Expect Sewa helm / 20000.
INSERT INTO _testv101_results (seq, line)
SELECT 40, format('D1 add_on: description=%s amount=%s (want Sewa helm, 20000)',
  COALESCE(add_on->>'description', '<null>'),
  COALESCE(add_on->>'amount', '<null>'))
FROM rentals WHERE id = 'd1010000-0000-4000-8000-000000000021';

-- D2: ACTIVE total_bill = tarif + helm - discount. Expect 65000.
INSERT INTO _testv101_results (seq, line)
SELECT 41, format('D2 v_rentals.total_bill: %s (want 65000 = 50000 + 20000 - 5000)',
  COALESCE(max(total_bill), -1))
FROM v_rentals WHERE id = 'd1010000-0000-4000-8000-000000000021';


-- ── Section E: close a userless rental with sisa > 0 → hutang(user_id NULL) ──

SELECT _testv101_seed($q$
INSERT INTO vehicles (id, name, plate, category, rate_6h, rate_12h, rate_24h, notes) VALUES
  ('d1010000-0000-4000-8000-000000000012', 'TEST_V101 Motor B', 'TESTV101B', 'MOTOR', 15000, 25000, 40000, 'TEST_V101 disposable');
$q$) AS result;

-- E1: userless create, no payments. Expect OK.
INSERT INTO _testv101_results (seq, line)
SELECT 50, 'E1 create: ' || _testv101_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_create_rental(jsonb_build_object(
    'id',          'd1010000-0000-4000-8000-000000000022',
    'vehicleId',   'd1010000-0000-4000-8000-000000000012',
    'startAt',     now() - interval '1 hour',
    'dueAt',       now() + interval '1 day',
    'paketHari',   1,
    'paketJam',    0,
    'tarif',       50000,
    'notes',       'TEST_V101 disposable',
    'penyewaNama', 'TEST_V101 Userless Close'
  ))
  $q$
);

-- E2: close with subtotalSewa 50000, nothing paid → sisa 50000. Expect OK.
INSERT INTO _testv101_results (seq, line)
SELECT 51, 'E2 close: ' || _testv101_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_close_rental(
    'd1010000-0000-4000-8000-000000000022'::uuid,
    jsonb_build_object(
      'subtotalSewa', 50000,
      'discount',     0,
      'returnedAt',   now(),
      'notes',        'TEST_V101 closed'
    ))
  $q$
);

-- E3: the auto-debt row. Expect hutang_rows=1 user_id_null=1 jumlah_awal=50000.
INSERT INTO _testv101_results (seq, line)
SELECT 52, format('E3 hutang: hutang_rows=%s user_id_null=%s jumlah_awal=%s (want 1,1,50000)',
  count(*),
  count(*) FILTER (WHERE user_id IS NULL),
  COALESCE(max(jumlah_awal), -1))
FROM hutang WHERE rental_id = 'd1010000-0000-4000-8000-000000000022';

-- E4: the Hutang list shows the snapshot name, not NULL. Expect rows=1, name = TEST_V101 Userless Close, status AKTIF.
INSERT INTO _testv101_results (seq, line)
SELECT 53, format('E4 v_hutang: rows=%s user_name=%s jumlah_awal=%s status=%s (want 1, TEST_V101 Userless Close, 50000, AKTIF)',
  count(*),
  COALESCE(max(user_name), '<null>'),
  COALESCE(max(jumlah_awal), -1),
  COALESCE(max(status::text), '<null>'))
FROM v_hutang WHERE rental_id = 'd1010000-0000-4000-8000-000000000022';


-- ── Section F: control — a real user_id still renders its real name ──────────

SELECT _testv101_seed($q$
INSERT INTO users (id, name, phone, notes) VALUES
  ('d1010000-0000-4000-8000-000000000001', 'TEST_V101 User Backed', '0800000000', 'TEST_V101 disposable');
$q$) AS result;

SELECT _testv101_seed($q$
INSERT INTO vehicles (id, name, plate, category, rate_6h, rate_12h, rate_24h, notes) VALUES
  ('d1010000-0000-4000-8000-000000000013', 'TEST_V101 Motor C', 'TESTV101C', 'MOTOR', 15000, 25000, 40000, 'TEST_V101 disposable');
$q$) AS result;

-- F1: create with a real userId. Expect OK.
INSERT INTO _testv101_results (seq, line)
SELECT 60, 'F1 create: ' || _testv101_call(
  (SELECT user_id::text FROM app_config WHERE role = 'admin'),
  $q$
  SELECT rpc_create_rental(jsonb_build_object(
    'id',        'd1010000-0000-4000-8000-000000000023',
    'userId',    'd1010000-0000-4000-8000-000000000001',
    'vehicleId', 'd1010000-0000-4000-8000-000000000013',
    'startAt',   now() - interval '1 hour',
    'dueAt',     now(),
    'paketHari', 1,
    'paketJam',  0,
    'tarif',     40000,
    'notes',     'TEST_V101 disposable'
  ))
  $q$
);

-- F2: v_rental_list. Expect user_name='TEST_V101 User Backed' (u.name, not the snapshot).
INSERT INTO _testv101_results (seq, line)
SELECT 61, format('F2 v_rental_list: user_name=%s (want TEST_V101 User Backed)',
  COALESCE(max(user_name), '<no row>'))
FROM v_rental_list WHERE id = 'd1010000-0000-4000-8000-000000000023';

-- F3: v_rentals_due_today. Expect rows_present=1 and the same real name.
INSERT INTO _testv101_results (seq, line)
SELECT 62, format('F3 v_rentals_due_today: rows_present=%s user_name=%s (want 1, TEST_V101 User Backed)',
  count(*), COALESCE(max(user_name), '<no row>'))
FROM v_rentals_due_today WHERE id = 'd1010000-0000-4000-8000-000000000023';

-- F4: v_hutang with a real user_id. A manual hutang on the same rental is enough
--     for the display path (the close-path hutang is covered by E). Expect the real name.
SELECT _testv101_seed($q$
INSERT INTO hutang (id, user_id, rental_id, jumlah_awal, notes) VALUES
  ('d1010000-0000-4000-8000-000000000031',
   'd1010000-0000-4000-8000-000000000001',
   'd1010000-0000-4000-8000-000000000023', 25000, 'TEST_V101 disposable');
$q$) AS result;

INSERT INTO _testv101_results (seq, line)
SELECT 63, format('F4 v_hutang: rows=%s user_name=%s (want 1, TEST_V101 User Backed)',
  count(*), COALESCE(max(user_name), '<no row>'))
FROM v_hutang WHERE id = 'd1010000-0000-4000-8000-000000000031';


-- ── Section Z: sweep fixtures, drop the helper, confirm both ─────────────────

DELETE FROM payments WHERE rental_id IN (
  'd1010000-0000-4000-8000-000000000021',
  'd1010000-0000-4000-8000-000000000022',
  'd1010000-0000-4000-8000-000000000023')
  OR hutang_id IN ('d1010000-0000-4000-8000-000000000031');

DELETE FROM charges WHERE rental_id IN (
  'd1010000-0000-4000-8000-000000000021',
  'd1010000-0000-4000-8000-000000000022',
  'd1010000-0000-4000-8000-000000000023');

DELETE FROM hutang WHERE id = 'd1010000-0000-4000-8000-000000000031'
  OR rental_id IN (
    'd1010000-0000-4000-8000-000000000021',
    'd1010000-0000-4000-8000-000000000022',
    'd1010000-0000-4000-8000-000000000023');

DELETE FROM rentals WHERE id IN (
  'd1010000-0000-4000-8000-000000000021',
  'd1010000-0000-4000-8000-000000000022',
  'd1010000-0000-4000-8000-000000000023');

DELETE FROM users WHERE id = 'd1010000-0000-4000-8000-000000000001';

DELETE FROM vehicles WHERE id IN (
  'd1010000-0000-4000-8000-000000000011',
  'd1010000-0000-4000-8000-000000000012',
  'd1010000-0000-4000-8000-000000000013');

DROP FUNCTION IF EXISTS _testv101_seed(text);
DROP FUNCTION IF EXISTS _testv101_call(text, text);

-- Z1: zero fixture rows anywhere. Every count must be 0.
INSERT INTO _testv101_results (seq, line)
SELECT 90, format('Z1 sweep: users=%s vehicles=%s rentals=%s hutang=%s payments=%s charges=%s (want all 0)',
  (SELECT count(*) FROM users    WHERE name  LIKE 'TEST_V101%'),
  (SELECT count(*) FROM vehicles WHERE plate LIKE 'TESTV101%'),
  (SELECT count(*) FROM rentals  WHERE notes LIKE 'TEST_V101%'),
  (SELECT count(*) FROM hutang   WHERE notes LIKE 'TEST_V101%'),
  (SELECT count(*) FROM payments WHERE notes LIKE 'TEST_V101%'),
  (SELECT count(*) FROM charges  WHERE description LIKE 'TEST_V101%')
);

-- Z2: no helper survives. Expect 0.
INSERT INTO _testv101_results (seq, line)
SELECT 91, format('Z2 helpers left: %s (want 0)',
  count(*))
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'public' AND p.proname LIKE '_testv101%';

-- The only visible result of `db query -f`: every section's line, in order.
-- TEMP tables are session-scoped — this one dies with the session, no Z cleanup needed.
SELECT string_agg(line, E'\n' ORDER BY seq) AS verification_report
FROM _testv101_results;

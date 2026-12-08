-- ============================================================================
-- G-1 probe — admin-panel v0 access check
-- docs/reports/admin-panel-v0.md decisions D-1…D-10: the Laravel/Filament panel
-- will be an HTTP client to this same Supabase project (GoTrue login → PostgREST
-- rpc() with the admin user's JWT), never a direct table writer and never
-- service_role. Before panel code is written, this proves a real `admin`
-- identity (app_config.role = 'admin') can (A) read the four views, (B) call the
-- read RPC, and (C) call every write RPC — and that (D) a non-admin `ops`
-- identity is still rejected where the RPC gates on admin.
--
-- RUN (from apps/lavender-ops-mobile):
--   npx supabase db query --linked -f ../../docs/verification/admin-panel-v0-access.sql
--
-- HOW THIS DIFFERS FROM THE OTHER SCRIPTS HERE (important):
--   `supabase db query` runs as `postgres`, which has BYPASSRLS. RPCs are
--   SECURITY DEFINER and gate on auth.uid(), so the other scripts' jwt-claim
--   impersonation suffices for them. But a *view read* as table-owner postgres
--   bypasses both RLS and grants, so it would pass trivially. Sections A and B
--   therefore also `SET ROLE authenticated` (or anon) inside the helper — the
--   same role PostgREST switches to — so the read path is exercised the way the
--   panel will actually use it.
--
-- OUTPUT: only the LAST statement's result set is returned by `db query -f`, so
-- every assertion is accumulated into the temp table _testv0_results (same
-- session/transaction, verified) and the final SELECT prints all of them.
-- Paste section-by-section into the SQL editor and each SELECT also prints its
-- own row.
--
-- FIXTURES: tagged TEST_V0AP (name/notes), disposable, swept in Section E.
-- HELPERS: prefix _testv0_, dropped in Section E; a leftover helper that spoofs
-- auth.uid() would be a full authorization bypass (docs/verification/README.md).
-- ============================================================================

DROP TABLE IF EXISTS _testv0_results;
CREATE TEMP TABLE _testv0_results (seq int, section text, test text, result text);


-- ── Section 0: helpers ─────────────────────────────────────────────────────
-- Impersonate a *role* and a *jwt sub* atomically inside one function call
-- (docs/verification/README.md rule 1: session SET does not survive PgBouncer
-- transaction pooling). Role + claims are reset on both the success and the
-- exception path so the pooled backend is never left as authenticated/anon.

CREATE OR REPLACE FUNCTION _testv0_uid(p_role text) RETURNS text AS $$
  SELECT user_id::text FROM app_config WHERE role = p_role;
$$ LANGUAGE sql STABLE;

CREATE OR REPLACE FUNCTION _testv0_scalar(p_role text, p_uid text, p_sql text) RETURNS text AS $$
DECLARE
  v_uid text;
  v_out text;
BEGIN
  IF p_uid IS NULL THEN
    PERFORM set_config('request.jwt.claim.sub', '', true);
    PERFORM set_config('request.jwt.claims', '{}', true);
  ELSE
    PERFORM set_config('request.jwt.claim.sub', p_uid, true);
    PERFORM set_config('request.jwt.claims', json_build_object('sub', p_uid)::text, true);
  END IF;
  EXECUTE format('SET ROLE %I', p_role);
  v_uid := auth.uid()::text;
  EXECUTE p_sql INTO v_out;
  EXECUTE 'RESET ROLE';
  RETURN format('role=%s uid=%s | value=%s', p_role, COALESCE(v_uid, 'NULL'), COALESCE(v_out, 'NULL'));
EXCEPTION WHEN OTHERS THEN
  EXECUTE 'RESET ROLE';
  RETURN format('role=%s uid=%s | ERROR: %s', p_role, COALESCE(v_uid, 'NULL'), SQLERRM);
END;
$$ LANGUAGE plpgsql;

CREATE OR REPLACE FUNCTION _testv0_call(p_role text, p_uid text, p_sql text) RETURNS text AS $$
DECLARE
  v_uid text;
BEGIN
  IF p_uid IS NULL THEN
    PERFORM set_config('request.jwt.claim.sub', '', true);
    PERFORM set_config('request.jwt.claims', '{}', true);
  ELSE
    PERFORM set_config('request.jwt.claim.sub', p_uid, true);
    PERFORM set_config('request.jwt.claims', json_build_object('sub', p_uid)::text, true);
  END IF;
  EXECUTE format('SET ROLE %I', p_role);
  v_uid := auth.uid()::text;
  EXECUTE p_sql;
  EXECUTE 'RESET ROLE';
  RETURN format('role=%s uid=%s | OK (no error raised)', p_role, COALESCE(v_uid, 'NULL'));
EXCEPTION WHEN OTHERS THEN
  EXECUTE 'RESET ROLE';
  RETURN format('role=%s uid=%s | ERROR: %s', p_role, COALESCE(v_uid, 'NULL'), SQLERRM);
END;
$$ LANGUAGE plpgsql;

-- Sanity: impersonation actually resolves auth.uid() (must equal admin uid, not NULL).
INSERT INTO _testv0_results
VALUES (1, '0', 'sanity: SET ROLE authenticated + jwt claim resolves auth.uid()',
        _testv0_scalar('authenticated', _testv0_uid('admin'), $q$SELECT auth.uid()::text$q$));

INSERT INTO _testv0_results
VALUES (2, '0', 'app_config admin uid',
        COALESCE(_testv0_uid('admin'), 'MISSING'));
INSERT INTO _testv0_results
VALUES (3, '0', 'app_config ops uid',
        COALESCE(_testv0_uid('ops'), 'MISSING'));


-- ── Section A: READ SURFACE — which mechanism grants view SELECT? ───────────
-- Catalogue truth, not guesswork. reloptions NULL ⇒ the view is NOT
-- security_invoker, so its base relations are read with the VIEW OWNER's
-- privileges. If that owner has BYPASSRLS (postgres does), base-table RLS is
-- not applied to the reader. The GRANT then decides who may read at all.

INSERT INTO _testv0_results
SELECT 100 + row_number() OVER (ORDER BY c.relname),
       'A',
       'catalogue: ' || c.relname,
       format('owner=%s | view_options=%s | owner_bypassrls=%s | authenticated_SELECT=%s | anon_SELECT=%s | mechanism=%s | relacl=%s',
              pg_get_userbyid(c.relowner),
              COALESCE(array_to_string(c.reloptions, ','), 'NULL (not security_invoker)'),
              (SELECT rolbypassrls FROM pg_roles WHERE rolname = pg_get_userbyid(c.relowner)),
              has_table_privilege('authenticated', c.oid, 'SELECT'),
              has_table_privilege('anon', c.oid, 'SELECT'),
              CASE WHEN c.reloptions IS NOT NULL AND 'security_invoker=true' = ANY(c.reloptions)
                   THEN 'security_invoker=true → base-table RLS applies to caller'
                   ELSE 'view owner privileges (not security_invoker) → base-table RLS NOT applied; only view GRANT gates access' END,
              COALESCE(c.relacl::text, 'NULL'))
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public'
  AND c.relname IN ('v_rentals','v_user_summaries','v_vehicle_summaries','v_rentals_due_today');

-- Functional read as the real admin identity (SET ROLE authenticated).
INSERT INTO _testv0_results VALUES (201,'A','admin SELECT v_rentals',
  _testv0_scalar('authenticated', _testv0_uid('admin'), $q$SELECT count(*)::text FROM v_rentals$q$));
INSERT INTO _testv0_results VALUES (202,'A','admin SELECT v_user_summaries',
  _testv0_scalar('authenticated', _testv0_uid('admin'), $q$SELECT count(*)::text FROM v_user_summaries$q$));
INSERT INTO _testv0_results VALUES (203,'A','admin SELECT v_vehicle_summaries',
  _testv0_scalar('authenticated', _testv0_uid('admin'), $q$SELECT count(*)::text FROM v_vehicle_summaries$q$));
INSERT INTO _testv0_results VALUES (204,'A','admin SELECT v_rentals_due_today',
  _testv0_scalar('authenticated', _testv0_uid('admin'), $q$SELECT count(*)::text FROM v_rentals_due_today$q$));

-- Mechanism discriminator: an `authenticated` identity that is NOT in
-- app_config (so every RLS policy is false) reads v_rentals. If this returns the
-- same count as the admin row above, base-table RLS is being bypassed through
-- the view — the mechanism above is confirmed functionally, not just read off
-- the catalogue.
INSERT INTO _testv0_results VALUES (210,'A',
  'non-operator authenticated (not in app_config) SELECT v_rentals — RLS-bypass discriminator',
  _testv0_scalar('authenticated', '99999999-9999-4999-8999-999999999999', $q$SELECT count(*)::text FROM v_rentals$q$));

-- Security observation (read-only): anon has SELECT on 3 of 4 views. If this
-- returns a count, an unauthenticated PostgREST caller (anon key) can read it.
-- v_user_summaries must ERROR (no anon grant).
INSERT INTO _testv0_results VALUES (220,'A','anon (no JWT) SELECT v_rentals',
  _testv0_scalar('anon', NULL, $q$SELECT count(*)::text FROM v_rentals$q$));
INSERT INTO _testv0_results VALUES (221,'A','anon (no JWT) SELECT v_vehicle_summaries',
  _testv0_scalar('anon', NULL, $q$SELECT count(*)::text FROM v_vehicle_summaries$q$));
INSERT INTO _testv0_results VALUES (222,'A','anon (no JWT) SELECT v_rentals_due_today',
  _testv0_scalar('anon', NULL, $q$SELECT count(*)::text FROM v_rentals_due_today$q$));
INSERT INTO _testv0_results VALUES (223,'A','anon (no JWT) SELECT v_user_summaries (expect ERROR permission denied)',
  _testv0_scalar('anon', NULL, $q$SELECT count(*)::text FROM v_user_summaries$q$));


-- ── Section B: READ RPC — rpc_get_dashboard_summary() as admin ─────────────
INSERT INTO _testv0_results VALUES (300,'B','admin call rpc_get_dashboard_summary() (expect value=true)',
  _testv0_scalar('authenticated', _testv0_uid('admin'),
    $q$SELECT (length(rpc_get_dashboard_summary()::text) > 2)::text$q$));


-- ── Section C: WRITE RPCs callable as admin (disposable fixtures) ──────────
-- FK-safe inserts, all tagged TEST_V0AP.
INSERT INTO users (id, name, phone, is_mahasiswa, notes) VALUES
  ('aaaaaaaa-0a00-4a00-8a00-000000000001', 'TEST_V0AP User1', '0800000v01', true, 'TEST_V0AP disposable'),
  ('aaaaaaaa-0a00-4a00-8a00-000000000002', 'TEST_V0AP User2 (admin_delete_user target)', '0800000v02', true, 'TEST_V0AP disposable');

INSERT INTO vehicles (id, name, plate, category, rate_6h, rate_12h, rate_24h, status, notes) VALUES
  ('bbbbbbbb-0a00-4a00-8a00-000000000001', 'TEST_V0AP Vehicle1', 'TESTV0AP1', 'MOTOR', 15000, 25000, 40000, 'DISEWA', 'TEST_V0AP disposable'),
  ('bbbbbbbb-0a00-4a00-8a00-000000000002', 'TEST_V0AP Vehicle2 (admin_delete_vehicle target)', 'TESTV0AP2', 'MOTOR', 15000, 25000, 40000, 'TERSEDIA', 'TEST_V0AP disposable'),
  ('bbbbbbbb-0a00-4a00-8a00-000000000003', 'TEST_V0AP Vehicle3 (admin_delete_rental target)', 'TESTV0AP3', 'MOTOR', 15000, 25000, 40000, 'DISEWA', 'TEST_V0AP disposable');

-- R1: ACTIVE, hosts P1 (update_payment) and P2 (delete_payment); notes patched by update_rental.
INSERT INTO rentals (id, user_id, vehicle_id, start_at, due_at, status, paket_hari, paket_jam, tarif, notes) VALUES
  ('cccccccc-0a00-4a00-8a00-000000000001',
   'aaaaaaaa-0a00-4a00-8a00-000000000001', 'bbbbbbbb-0a00-4a00-8a00-000000000001',
   now(), now() + interval '1 day', 'ACTIVE', 1, 0, 40000, 'TEST_V0AP disposable — R1 ACTIVE');

-- R2: COMPLETED, used for the admin-only notes branch (D positive then D negative).
INSERT INTO rentals (id, user_id, vehicle_id, start_at, due_at, returned_at, status, paket_hari, paket_jam, tarif, subtotal_sewa, notes) VALUES
  ('cccccccc-0a00-4a00-8a00-000000000002',
   'aaaaaaaa-0a00-4a00-8a00-000000000001', 'bbbbbbbb-0a00-4a00-8a00-000000000001',
   now() - interval '1 day', now(), now(), 'COMPLETED', 1, 0, 40000, 10000, 'TEST_V0AP disposable — R2 COMPLETED');

-- R3: ACTIVE, deleted by rpc_admin_delete_rental (must also release V3 → TERSEDIA).
INSERT INTO rentals (id, user_id, vehicle_id, start_at, due_at, status, paket_hari, paket_jam, tarif, notes) VALUES
  ('cccccccc-0a00-4a00-8a00-000000000003',
   'aaaaaaaa-0a00-4a00-8a00-000000000001', 'bbbbbbbb-0a00-4a00-8a00-000000000003',
   now(), now() + interval '1 day', 'ACTIVE', 1, 0, 40000, 'TEST_V0AP disposable — R3 ACTIVE');

INSERT INTO payments (id, rental_id, amount, method, paid_at, notes) VALUES
  ('dddddddd-0a00-4a00-8a00-000000000001', 'cccccccc-0a00-4a00-8a00-000000000001', 10000, 'CASH', now(), 'TEST_V0AP disposable — P1 update target'),
  ('dddddddd-0a00-4a00-8a00-000000000002', 'cccccccc-0a00-4a00-8a00-000000000001', 5000,  'CASH', now(), 'TEST_V0AP disposable — P2 delete target');

INSERT INTO hutang (id, user_id, jumlah_awal, notes) VALUES
  ('eeeeeeee-0a00-4a00-8a00-000000000001', 'aaaaaaaa-0a00-4a00-8a00-000000000001', 20000, 'TEST_V0AP disposable — H1 admin_delete_hutang target'),
  ('eeeeeeee-0a00-4a00-8a00-000000000002', 'aaaaaaaa-0a00-4a00-8a00-000000000001', 5000,  'TEST_V0AP disposable — H2 ops-negative target');

-- Pre-state: expect users=2, vehicles=3, rentals=3, payments=2, hutang=2.
INSERT INTO _testv0_results VALUES (400,'C','fixtures present (expect 2/3/3/2/2)',
  format('users=%s vehicles=%s rentals=%s payments=%s hutang=%s',
    (SELECT count(*) FROM users    WHERE name  LIKE 'TEST_V0AP%'),
    (SELECT count(*) FROM vehicles WHERE name  LIKE 'TEST_V0AP%'),
    (SELECT count(*) FROM rentals  WHERE notes LIKE 'TEST_V0AP%'),
    (SELECT count(*) FROM payments WHERE notes LIKE 'TEST_V0AP%'),
    (SELECT count(*) FROM hutang   WHERE notes LIKE 'TEST_V0AP%')));

-- C1: rpc_update_rental — notes-only patch, admin. Patch key is `patch`.
INSERT INTO _testv0_results VALUES (410,'C','admin rpc_update_rental(R1, {notes})',
  _testv0_call('authenticated', _testv0_uid('admin'),
    $q$SELECT rpc_update_rental('cccccccc-0a00-4a00-8a00-000000000001'::uuid,
                                '{"notes":"TEST_V0AP patched by admin via rpc_update_rental"}'::jsonb)$q$));
INSERT INTO _testv0_results
SELECT 411,'C','verify R1 notes patched',
       CASE WHEN notes LIKE 'TEST_V0AP patched by admin%' THEN 'PASS' ELSE 'FAIL: '||notes END
FROM rentals WHERE id = 'cccccccc-0a00-4a00-8a00-000000000001';

-- C2: rpc_update_payment (ACTIVE-rental branch), admin.
INSERT INTO _testv0_results VALUES (420,'C','admin rpc_update_payment(P1, patch)',
  _testv0_call('authenticated', _testv0_uid('admin'),
    $q$SELECT rpc_update_payment('dddddddd-0a00-4a00-8a00-000000000001'::uuid,
      jsonb_build_object('amount', 12000, 'method', 'CASH', 'methodDescription', null,
                         'paidAt', now(), 'notes', 'TEST_V0AP updated by admin via rpc_update_payment'))$q$));
INSERT INTO _testv0_results
SELECT 421,'C','verify P1 amount/notes updated',
       CASE WHEN amount = 12000 AND notes LIKE 'TEST_V0AP updated by admin%' THEN 'PASS'
            ELSE format('FAIL: amount=%s notes=%s', amount, notes) END
FROM payments WHERE id = 'dddddddd-0a00-4a00-8a00-000000000001';

-- C3: rpc_delete_payment (soft delete), admin.
INSERT INTO _testv0_results VALUES (430,'C','admin rpc_delete_payment(P2)',
  _testv0_call('authenticated', _testv0_uid('admin'),
    $q$SELECT rpc_delete_payment('dddddddd-0a00-4a00-8a00-000000000002'::uuid)$q$));
INSERT INTO _testv0_results
SELECT 431,'C','verify P2 soft-deleted',
       CASE WHEN deleted_at IS NOT NULL THEN 'PASS' ELSE 'FAIL: deleted_at is NULL' END
FROM payments WHERE id = 'dddddddd-0a00-4a00-8a00-000000000002';

-- C4: rpc_admin_delete_rental (ACTIVE → also releases V3), admin.
INSERT INTO _testv0_results VALUES (440,'C','admin rpc_admin_delete_rental(R3)',
  _testv0_call('authenticated', _testv0_uid('admin'),
    $q$SELECT rpc_admin_delete_rental('cccccccc-0a00-4a00-8a00-000000000003'::uuid)$q$));
INSERT INTO _testv0_results VALUES (441,'C','verify R3 gone + V3 released',
  format('rentals_left=%s v3_status=%s',
    (SELECT count(*) FROM rentals  WHERE id = 'cccccccc-0a00-4a00-8a00-000000000003'),
    (SELECT status   FROM vehicles WHERE id = 'bbbbbbbb-0a00-4a00-8a00-000000000003')));

-- C5: rpc_admin_delete_hutang(H1), admin.
INSERT INTO _testv0_results VALUES (450,'C','admin rpc_admin_delete_hutang(H1)',
  _testv0_call('authenticated', _testv0_uid('admin'),
    $q$SELECT rpc_admin_delete_hutang('eeeeeeee-0a00-4a00-8a00-000000000001'::uuid)$q$));
INSERT INTO _testv0_results VALUES (451,'C','verify H1 gone',
  (SELECT count(*)::text FROM hutang WHERE id = 'eeeeeeee-0a00-4a00-8a00-000000000001'));

-- C6: rpc_admin_delete_user(U2), admin (U2 has no rentals/hutang).
INSERT INTO _testv0_results VALUES (460,'C','admin rpc_admin_delete_user(U2)',
  _testv0_call('authenticated', _testv0_uid('admin'),
    $q$SELECT rpc_admin_delete_user('aaaaaaaa-0a00-4a00-8a00-000000000002'::uuid)$q$));
INSERT INTO _testv0_results VALUES (461,'C','verify U2 gone',
  (SELECT count(*)::text FROM users WHERE id = 'aaaaaaaa-0a00-4a00-8a00-000000000002'));

-- C7: rpc_admin_delete_vehicle(V2), admin (V2 has no rentals).
INSERT INTO _testv0_results VALUES (470,'C','admin rpc_admin_delete_vehicle(V2)',
  _testv0_call('authenticated', _testv0_uid('admin'),
    $q$SELECT rpc_admin_delete_vehicle('bbbbbbbb-0a00-4a00-8a00-000000000002'::uuid)$q$));
INSERT INTO _testv0_results VALUES (471,'C','verify V2 gone',
  (SELECT count(*)::text FROM vehicles WHERE id = 'bbbbbbbb-0a00-4a00-8a00-000000000002'));


-- ── Section D: NEGATIVE CONTROL — non-admin (ops) must still be rejected ───
-- D1 first proves the admin-only branch is reachable at all (not vacuously
-- always-erroring): admin edits notes on COMPLETED R2 → OK.
INSERT INTO _testv0_results VALUES (500,'D','admin rpc_update_rental(R2 COMPLETED, {notes}) — positive control',
  _testv0_call('authenticated', _testv0_uid('admin'),
    $q$SELECT rpc_update_rental('cccccccc-0a00-4a00-8a00-000000000002'::uuid,
                                '{"notes":"TEST_V0AP completed-rental notes edited by ADMIN"}'::jsonb)$q$));

-- D2: same call as ops → must ERROR unauthorized (admin-only branch).
INSERT INTO _testv0_results VALUES (510,'D','ops rpc_update_rental(R2 COMPLETED, {notes}) — expect ERROR unauthorized',
  _testv0_call('authenticated', _testv0_uid('ops'),
    $q$SELECT rpc_update_rental('cccccccc-0a00-4a00-8a00-000000000002'::uuid,
                                '{"notes":"TEST_V0AP MUST-NOT-APPLY ops edit"}'::jsonb)$q$));
INSERT INTO _testv0_results
SELECT 511,'D','verify ops edit did NOT apply (notes still ADMIN text)',
       CASE WHEN notes LIKE '%ADMIN%' AND notes NOT LIKE '%MUST-NOT-APPLY%' THEN 'PASS'
            ELSE 'FAIL: '||notes END
FROM rentals WHERE id = 'cccccccc-0a00-4a00-8a00-000000000002';

-- D3: ops rpc_admin_delete_hutang(H2) → must ERROR unauthorized, H2 survives.
INSERT INTO _testv0_results VALUES (520,'D','ops rpc_admin_delete_hutang(H2) — expect ERROR unauthorized',
  _testv0_call('authenticated', _testv0_uid('ops'),
    $q$SELECT rpc_admin_delete_hutang('eeeeeeee-0a00-4a00-8a00-000000000002'::uuid)$q$));
INSERT INTO _testv0_results VALUES (521,'D','verify H2 survived ops delete',
  (SELECT count(*)::text FROM hutang WHERE id = 'eeeeeeee-0a00-4a00-8a00-000000000002'));


-- ── Section E: cleanup + zero-residue confirmation ─────────────────────────
-- Children before parents; every delete bounded by the TEST_V0AP marker.
DELETE FROM payments WHERE notes LIKE 'TEST_V0AP%';
DELETE FROM hutang
  WHERE notes LIKE 'TEST_V0AP%'
     OR rental_id IN (SELECT id FROM rentals WHERE notes LIKE 'TEST_V0AP%')
     OR user_id   IN (SELECT id FROM users   WHERE name  LIKE 'TEST_V0AP%');
DELETE FROM charges  WHERE rental_id IN (SELECT id FROM rentals WHERE notes LIKE 'TEST_V0AP%');
DELETE FROM rentals  WHERE notes LIKE 'TEST_V0AP%';
DELETE FROM vehicles WHERE name  LIKE 'TEST_V0AP%';
DELETE FROM users    WHERE name  LIKE 'TEST_V0AP%';

DROP FUNCTION IF EXISTS _testv0_call(text, text, text);
DROP FUNCTION IF EXISTS _testv0_scalar(text, text, text);
DROP FUNCTION IF EXISTS _testv0_uid(text);

-- Append the final sweep rows so the single result set carries A–E plus this.
INSERT INTO _testv0_results
SELECT 900, 'E', 'leftover TEST_V0AP rows (expect 0 each)', format('%s=%s', tbl, n)
FROM (
  SELECT 'users' tbl, count(*) n FROM users WHERE name LIKE 'TEST_V0AP%'
  UNION ALL SELECT 'vehicles', count(*) FROM vehicles WHERE name LIKE 'TEST_V0AP%'
  UNION ALL SELECT 'rentals',  count(*) FROM rentals  WHERE notes LIKE 'TEST_V0AP%'
  UNION ALL SELECT 'payments', count(*) FROM payments WHERE notes LIKE 'TEST_V0AP%'
  UNION ALL SELECT 'hutang',   count(*) FROM hutang   WHERE notes LIKE 'TEST_V0AP%'
  UNION ALL SELECT 'charges',  count(*) FROM charges  WHERE description LIKE 'TEST_V0AP%'
) s
ORDER BY tbl;

INSERT INTO _testv0_results VALUES (940, 'E', 'leftover _testv0* helper functions in public (expect 0)',
  (SELECT count(*)::text FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
    WHERE n.nspname = 'public' AND p.proname LIKE '_testv0%'));
INSERT INTO _testv0_results VALUES (941, 'E', 'leftover _testv0* relations in public (expect 0)',
  (SELECT count(*)::text FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
    WHERE n.nspname = 'public' AND c.relname LIKE '_testv0%'));

-- LAST STATEMENT — its result set is what `db query -f` prints.
SELECT seq, section, test, result FROM _testv0_results ORDER BY seq;

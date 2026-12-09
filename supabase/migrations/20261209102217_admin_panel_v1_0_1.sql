-- 20261209102217_admin_panel_v1_0_1.sql
-- Admin panel v1.0.1 — PRD-9 (find a sewa row) + PRD-10 (Buat sewa from the paper form).
--
-- ONE file on purpose: PRD-9 appends vehicle_category to v_rental_list and PRD-10 rewrites that
-- same view, so a second file would have to both carry the column and run after the first — any
-- ordering slip is an error at push time (`cannot drop columns from view`), not a silent loss.
-- Additive and mobile-safe. Local dev only — Farrel runs `npx supabase db push`. This migration
-- cannot execute locally (no Postgres) and stays UNVERIFIED until that push.
--
-- ── What changes (exhaustive behavioural list — debt #9 interim rule) ────────────
--   1. rentals gains 7 nullable TEXT snapshot columns (PRD-10 BR-3 / D-1):
--      penyewa_nama, penyewa_nim, penyewa_kampus, penyewa_phone, penyewa_alamat,
--      teman_nama, teman_phone.
--   2. rentals.user_id and hutang.user_id drop NOT NULL — a panel rental has no users row.
--   3. v_rental_list  (:0010 body): `JOIN users` → `LEFT JOIN users`;
--      user_name = COALESCE(u.name, r.penyewa_nama); vehicle_category appended LAST.
--      Every other column, name and position unchanged.
--   4. v_hutang       (:94 body of 0014): `JOIN users` → `LEFT JOIN users`;
--      user_name = COALESCE(u.name, r.penyewa_nama). A hutang row reaches the snapshot only
--      through its rental, so a `LEFT JOIN rentals r ON r.id = h.rental_id` is added. Every
--      other column, name and position unchanged; the soft-delete payment filter is preserved.
--   5. v_rentals_due_today (:162 body of 0005): `JOIN users` → `LEFT JOIN users`;
--      user_name = COALESCE(u.name, r.penyewa_nama). user_phone / user_nickname stay `u.*`
--      (NULL for a userless rental) — same columns, same order.
--   6. rpc_create_rental(payload jsonb) — full-body rewrite from its CURRENT body,
--      20260720103317_rpc_auth_gate_hardening.sql:124. Additive only:
--        · the INSERT column list gains the 7 snapshot columns above;
--        · the VALUES list gains `payload->>'penyewaNama'` … `payload->>'temanPhone'`
--          (absent key → NULL, same `->>` style the body already uses for `tujuan`).
--      NOTHING else changed: the NULL-safe `(auth.uid() IN …) IS NOT TRUE` guard, the
--      'ACTIVE' insert, the TERSEDIA→DISEWA flip, newPayments, jaminan, kondisiKeluar,
--      addOn, discount, notes and tujuan handling are byte-identical to :124-181.
--      CREATE OR REPLACE preserves the function's ACL, so that file's
--      REVOKE/GRANT at :183-184 still holds. No grant statement is re-issued here.
--
-- ── Rollback (one transaction; reverse order of the changes above) ──────────────
-- BEGIN;
--   -- 1. Restore the previous rpc_create_rental body VERBATIM (20260720103317:124-181):
--   CREATE OR REPLACE FUNCTION rpc_create_rental(payload jsonb)
--   RETURNS jsonb
--   LANGUAGE plpgsql
--   SECURITY DEFINER
--   SET search_path = public
--   AS $$
--   DECLARE
--     v_rental_id  UUID;
--     v_payment    jsonb;
--   BEGIN
--     IF (auth.uid() IN (SELECT user_id FROM app_config WHERE role IN ('ops', 'admin'))) IS NOT TRUE THEN
--       RAISE EXCEPTION 'unauthorized';
--     END IF;
--
--     v_rental_id := (payload->>'id')::uuid;
--
--     INSERT INTO rentals (
--       id, user_id, vehicle_id,
--       start_at, due_at, status,
--       paket_hari, paket_jam, tarif,
--       add_on, jaminan, kondisi_keluar,
--       discount, notes, tujuan
--     ) VALUES (
--       v_rental_id,
--       (payload->>'userId')::uuid,
--       (payload->>'vehicleId')::uuid,
--       (payload->>'startAt')::timestamptz,
--       (payload->>'dueAt')::timestamptz,
--       'ACTIVE',
--       (payload->>'paketHari')::smallint,
--       (payload->>'paketJam')::smallint,
--       (payload->>'tarif')::int,
--       COALESCE(payload->'addOn',          '{"description":"","amount":0}'::jsonb),
--       COALESCE(payload->'jaminan',        '{"items":[]}'::jsonb),
--       COALESCE(payload->'kondisiKeluar',  '{"bensinKotak":4,"km":null,"photos":[]}'::jsonb),
--       COALESCE((payload->>'discount')::int, 0),
--       COALESCE(payload->>'notes', ''),
--       payload->>'tujuan'
--     );
--
--     FOR v_payment IN SELECT * FROM jsonb_array_elements(COALESCE(payload->'newPayments', '[]'::jsonb))
--     LOOP
--       INSERT INTO payments (rental_id, amount, method, method_description, paid_at, notes)
--       VALUES (
--         v_rental_id,
--         (v_payment->>'amount')::int,
--         (v_payment->>'method')::payment_method,
--         v_payment->>'methodDescription',
--         COALESCE((v_payment->>'paidAt')::timestamptz, now()),
--         v_payment->>'notes'
--       );
--     END LOOP;
--
--     UPDATE vehicles SET status = 'DISEWA' WHERE id = (payload->>'vehicleId')::uuid;
--
--     RETURN jsonb_build_object('rentalId', v_rental_id);
--   END;
--   $$;
--
--   -- 2. Restore v_hutang (0014:94-120) and v_rentals_due_today (0005:162-178) VERBATIM.
--   --    Same column lists, so CREATE OR REPLACE reverts them and their grants survive.
--   CREATE OR REPLACE VIEW v_hutang AS
--   SELECT
--     h.id,
--     h.user_id,
--     u.name        AS user_name,
--     h.rental_id,
--     h.jumlah_awal,
--     h.status,
--     h.notes,
--     h.created_at,
--     COALESCE(
--       (SELECT jsonb_agg(
--          jsonb_build_object(
--            'id', p.id,
--            'amount', p.amount,
--            'method', p.method,
--            'method_description', p.method_description,
--            'paid_at', p.paid_at,
--            'notes', p.notes
--          ) ORDER BY p.paid_at
--        )
--        FROM payments p
--        WHERE p.hutang_id = h.id AND p.deleted_at IS NULL),
--       '[]'::jsonb
--     ) AS payments
--   FROM hutang h
--   JOIN users u ON u.id = h.user_id;
--
--   CREATE OR REPLACE VIEW v_rentals_due_today AS
--   SELECT
--     r.id,
--     r.user_id,
--     r.vehicle_id,
--     r.due_at,
--     r.start_at,
--     u.name  AS user_name,
--     u.phone AS user_phone,
--     u.nickname AS user_nickname,
--     v.name  AS vehicle_name,
--     v.plate AS vehicle_plate
--   FROM rentals r
--   JOIN users    u ON u.id = r.user_id
--   JOIN vehicles v ON v.id = r.vehicle_id
--   WHERE r.due_at::date = CURRENT_DATE
--     AND r.status = 'ACTIVE';
--
--   -- 3. v_rental_list: CREATE OR REPLACE cannot remove the appended vehicle_category
--   --    column, so this view must be recreated — and DROP loses its grant. Re-run
--   --    0011_view_grants.sql:12 (`GRANT SELECT ON v_rental_list TO authenticated;`).
--   DROP VIEW v_rental_list;
--   CREATE VIEW v_rental_list AS
--   SELECT
--     r.id,
--     u.name        AS user_name,
--     v.name        AS vehicle_name,
--     v.plate       AS vehicle_plate,
--     r.start_at,
--     r.due_at,
--     r.returned_at,
--     r.status,
--     vr.total_bill,
--     vr.total_paid
--   FROM rentals r
--   JOIN users u ON u.id = r.user_id
--   JOIN vehicles v ON v.id = r.vehicle_id
--   JOIN v_rentals vr ON vr.id = r.id;
--   GRANT SELECT ON v_rental_list TO authenticated;
--
--   -- 4. Restore the constraints ONLY after proving no NULL rows remain:
--   --      SELECT count(*) FROM rentals WHERE user_id IS NULL;  -- must be 0
--   --      SELECT count(*) FROM hutang  WHERE user_id IS NULL;  -- must be 0
--   --    Any NULL defeats the rollback: the original constraints cannot be re-added.
--   ALTER TABLE rentals ALTER COLUMN user_id SET NOT NULL;
--   ALTER TABLE hutang  ALTER COLUMN user_id SET NOT NULL;
--
--   -- 5. Drop the snapshot columns LAST — the only place a userless borrower's identity lives.
--   ALTER TABLE rentals
--     DROP COLUMN penyewa_nama, DROP COLUMN penyewa_nim, DROP COLUMN penyewa_kampus,
--     DROP COLUMN penyewa_phone, DROP COLUMN penyewa_alamat,
--     DROP COLUMN teman_nama, DROP COLUMN teman_phone;
-- COMMIT;

-- ─── 1. Borrower snapshot on rentals (PRD-10 BR-3) ─────────────────────────────

ALTER TABLE rentals ADD COLUMN IF NOT EXISTS penyewa_nama   TEXT;
ALTER TABLE rentals ADD COLUMN IF NOT EXISTS penyewa_nim    TEXT;
ALTER TABLE rentals ADD COLUMN IF NOT EXISTS penyewa_kampus TEXT;
ALTER TABLE rentals ADD COLUMN IF NOT EXISTS penyewa_phone  TEXT;
ALTER TABLE rentals ADD COLUMN IF NOT EXISTS penyewa_alamat TEXT;
ALTER TABLE rentals ADD COLUMN IF NOT EXISTS teman_nama     TEXT;
ALTER TABLE rentals ADD COLUMN IF NOT EXISTS teman_phone    TEXT;

-- ─── 2. user_id nullable on both money-path tables (PRD-10 D-1) ────────────────

ALTER TABLE rentals ALTER COLUMN user_id DROP NOT NULL;
ALTER TABLE hutang  ALTER COLUMN user_id DROP NOT NULL;

-- ─── 3. v_rental_list — LEFT JOIN + snapshot name + vehicle_category last ──────
-- From 0010_rental_list_view.sql. CREATE OR REPLACE keeps the 0011 grant (no DROP VIEW).

CREATE OR REPLACE VIEW v_rental_list AS
SELECT
  r.id,
  COALESCE(u.name, r.penyewa_nama) AS user_name,
  v.name        AS vehicle_name,
  v.plate       AS vehicle_plate,
  r.start_at,
  r.due_at,
  r.returned_at,
  r.status,
  vr.total_bill,
  vr.total_paid,
  v.category    AS vehicle_category
FROM rentals r
LEFT JOIN users u ON u.id = r.user_id
JOIN vehicles v ON v.id = r.vehicle_id
JOIN v_rentals vr ON vr.id = r.id;

-- ─── 4. v_hutang — LEFT JOIN + snapshot name ───────────────────────────────────
-- From 0014_payment_edit_delete.sql:94 (carries the soft-delete payment filter).
-- rentals is LEFT JOINed because a userless hutang's name lives on its rental row.

CREATE OR REPLACE VIEW v_hutang AS
SELECT
  h.id,
  h.user_id,
  COALESCE(u.name, r.penyewa_nama) AS user_name,
  h.rental_id,
  h.jumlah_awal,
  h.status,
  h.notes,
  h.created_at,
  COALESCE(
    (SELECT jsonb_agg(
       jsonb_build_object(
         'id', p.id,
         'amount', p.amount,
         'method', p.method,
         'method_description', p.method_description,
         'paid_at', p.paid_at,
         'notes', p.notes
       ) ORDER BY p.paid_at
     )
     FROM payments p
     WHERE p.hutang_id = h.id AND p.deleted_at IS NULL),
    '[]'::jsonb
  ) AS payments
FROM hutang h
LEFT JOIN users u ON u.id = h.user_id
LEFT JOIN rentals r ON r.id = h.rental_id;

-- ─── 5. v_rentals_due_today — LEFT JOIN + snapshot name ────────────────────────
-- From 0005_views_rpcs.sql:162. Same columns and order otherwise.

CREATE OR REPLACE VIEW v_rentals_due_today AS
SELECT
  r.id,
  r.user_id,
  r.vehicle_id,
  r.due_at,
  r.start_at,
  COALESCE(u.name, r.penyewa_nama) AS user_name,
  u.phone AS user_phone,
  u.nickname AS user_nickname,
  v.name  AS vehicle_name,
  v.plate AS vehicle_plate
FROM rentals r
LEFT JOIN users    u ON u.id = r.user_id
JOIN vehicles v ON v.id = r.vehicle_id
WHERE r.due_at::date = CURRENT_DATE
  AND r.status = 'ACTIVE';

-- ─── 6. rpc_create_rental — additive snapshot columns only ─────────────────────
-- Full-body rewrite from the LIVE body (20260720103317_rpc_auth_gate_hardening.sql:124),
-- NOT 0005:229, which predates the NULL-safe auth gate. The only diff: the 7 new
-- columns in the INSERT list and 7 new `->>` reads in VALUES. See header.

CREATE OR REPLACE FUNCTION rpc_create_rental(payload jsonb)
RETURNS jsonb
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = public
AS $$
DECLARE
  v_rental_id  UUID;
  v_payment    jsonb;
BEGIN
  IF (auth.uid() IN (SELECT user_id FROM app_config WHERE role IN ('ops', 'admin'))) IS NOT TRUE THEN
    RAISE EXCEPTION 'unauthorized';
  END IF;

  v_rental_id := (payload->>'id')::uuid;

  INSERT INTO rentals (
    id, user_id, vehicle_id,
    start_at, due_at, status,
    paket_hari, paket_jam, tarif,
    add_on, jaminan, kondisi_keluar,
    discount, notes, tujuan,
    penyewa_nama, penyewa_nim, penyewa_kampus,
    penyewa_phone, penyewa_alamat, teman_nama, teman_phone
  ) VALUES (
    v_rental_id,
    (payload->>'userId')::uuid,
    (payload->>'vehicleId')::uuid,
    (payload->>'startAt')::timestamptz,
    (payload->>'dueAt')::timestamptz,
    'ACTIVE',
    (payload->>'paketHari')::smallint,
    (payload->>'paketJam')::smallint,
    (payload->>'tarif')::int,
    COALESCE(payload->'addOn',          '{"description":"","amount":0}'::jsonb),
    COALESCE(payload->'jaminan',        '{"items":[]}'::jsonb),
    COALESCE(payload->'kondisiKeluar',  '{"bensinKotak":4,"km":null,"photos":[]}'::jsonb),
    COALESCE((payload->>'discount')::int, 0),
    COALESCE(payload->>'notes', ''),
    payload->>'tujuan',
    payload->>'penyewaNama',
    payload->>'penyewaNim',
    payload->>'penyewaKampus',
    payload->>'penyewaPhone',
    payload->>'penyewaAlamat',
    payload->>'temanNama',
    payload->>'temanPhone'
  );

  FOR v_payment IN SELECT * FROM jsonb_array_elements(COALESCE(payload->'newPayments', '[]'::jsonb))
  LOOP
    INSERT INTO payments (rental_id, amount, method, method_description, paid_at, notes)
    VALUES (
      v_rental_id,
      (v_payment->>'amount')::int,
      (v_payment->>'method')::payment_method,
      v_payment->>'methodDescription',
      COALESCE((v_payment->>'paidAt')::timestamptz, now()),
      v_payment->>'notes'
    );
  END LOOP;

  UPDATE vehicles SET status = 'DISEWA' WHERE id = (payload->>'vehicleId')::uuid;

  RETURN jsonb_build_object('rentalId', v_rental_id);
END;
$$;

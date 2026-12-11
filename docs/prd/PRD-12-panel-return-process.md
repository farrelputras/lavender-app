# PRD-12 — Sewa bisa dikembalikan dari panel

- **PRD:** 12 — rujuk sebagai **PRD-12**. PRD keempat untuk `apps/lavender-admin/`.
- **Status:** ⏳ **DELIVERED — code complete 2026-12-11**, admin-panel v1.0.2 (`docs/releases/admin-panel-v1-0-2.md`; report `docs/reports/admin-panel-v1-0-2.md`). Reviewer signed off on the close payload; the DB half of AC-4/5/6/7 awaits the live verification SQL + `LIVE_ACCEPTANCE=1`. **BR-7's text omits the preview clamp the body applies** — Product amendment owed (D-41).
- **Author:** Product · 2026-12-09 (permintaan Farrel; panel v1 delivered 2026-12-08). **Priority:**
  tinggi — panel bisa membuat sewa tapi tidak bisa menutupnya; satu-satunya jalan tutup adalah HP Mom.
- **Related:** `docs/prd/PRD-9-sewa-table-findability.md` · `docs/prd/PRD-10-buat-sewa-form.md` ·
  `docs/prd/PRD-11-sewa-bulk-import.md` · `docs/agents/components/admin-panel.md` ·
  `docs/reports/admin-panel-v1.md` (D-18/D-19/D-20) · `docs/02-demo-development.md` §6.
- **Detail file:** `docs/prd/PRD-12-panel-return-process-notes.md` — evidence, line map, divergensi HP.

## Keputusan (Farrel, 2026-12-09)

| D-n | Keputusan |
|---|---|
| D-1 | Form pengembalian **tanpa upload foto** dan **tanpa saran bensin** di PHP. `kondisiKembali.photos` dikirim `[]`. |
| D-2 | Proses pengembalian dibuka sebagai **halaman sendiri**, bukan modal. |
| D-3 | **Kolom aksi pertama** berisi tombol *Proses pengembalian*; *Ubah catatan* dan *Hapus* tetap di kolom terakhir, tapi jadi tombol. |
| D-4 | Pembayaran **boleh dicatat sekalian** saat menutup sewa, satu panggilan `rpc_close_rental`. |

## Problem statement

Panel bisa membuat sewa dan mengubah catatannya, tapi tidak bisa menutupnya. Penutupan — subtotal akhir,
biaya tambahan, pembayaran terakhir, hutang otomatis — hanya ada di HP Mom. v1 mencatat ini sebagai gap
yang disengaja karena *"the return calc lives in the mobile flow; duplicated logic is a §6 risk"*
(`admin-panel-v1.md:66`). Solusinya bukan menduplikasi hitungan: `rpc_close_rental` sudah memilikinya.

## Affected users

- **Farrel** — satu-satunya pengguna panel; menutup sewa sambil di depan keyboard.
- **Mom / Penyewa** — Mom tidak membuka panel, efeknya satu telepon lebih sedikit; penyewa tidak melihat apa pun.

## Current behavior (verified 2026-12-09)

| Where | Today |
|---|---|
| `apps/lavender-admin/app/Filament/Pages/RentalsList.php:99-127` | row action = `update_rental` (catatan saja) + `delete_rental`; tidak ada pengembalian |
| `docs/reports/admin-panel-v1.md:66` | close/return lewat panel tercatat sebagai known gap |
| `20260721150806_close_rental_exclude_deleted_payments.sql:48-141` | `rpc_close_rental(p_rental_id, payload)` — satu-satunya penulis `returned_at`, `kondisi_kembali`, `subtotal_sewa`, `status`, charges, payments, hutang otomatis, pelepasan kendaraan. `:67` gate-nya menerima `ops` **dan** `admin`, jadi JWT panel lolos |
| `0014_payment_edit_delete.sql:20-52` | `v_rentals` memuat `tarif`, `add_on`, `discount`, `kondisi_keluar`, `payments[]`, `charges[]`, `total_bill`, `total_paid` — satu baris cukup untuk seluruh form |
| `tests/Live/LiveRpcAcceptanceTest.php:300` | panel sudah memanggil `rpc_close_rental` terhadap project produksi, sukses |

## Behavioural requirements

| ID | Requirement |
|---|---|
| **BR-1** | Sewa table mendapat **kolom pertama** berisi tombol **Proses pengembalian**. Tombol tampil hanya pada baris `ACTIVE`. |
| **BR-2** | Tombol membuka **halaman** pengembalian untuk sewa itu (bukan modal, bukan tabel tulis langsung). |
| **BR-3** | Halaman membaca baris dari `v_rentals` dan menampilkan konteks: penyewa, kendaraan · plat, mulai, jatuh tempo, bensin keluar. Nilai konteks dibaca, tidak bisa diubah di sini. |
| **BR-4** | Field yang diisi: waktu kembali (default sekarang, bisa diubah), bensin kembali (integer **0–8**, prefill dari `kondisi_keluar.bensinKotak`), KM kembali (opsional), subtotal sewa (prefill `tarif + add_on.amount`), diskon (prefill `discount`), biaya tambahan (baris bebas: deskripsi + jumlah), pembayaran baru (jumlah, metode, deskripsi bila metode `LAINNYA`, tanggal default hari ini, catatan), tujuan, catatan. |
| **BR-5** | Subtotal boleh diketik ulang bebas; tidak ada nilai yang berubah otomatis saat field lain berubah. |
| **BR-6** | **Tidak ada perhitungan uang yang ditulis dari PHP.** Panel hanya mengirim angka yang diketik; `total_bill`, `Sisa`, dan hutang dihitung `rpc_close_rental`. |
| **BR-7** | Panel menampilkan pratinjau `Sisa` live = (subtotal + Σbiaya tambahan + Σ`charges` yang ada − diskon) − (`total_paid` + Σpembayaran baru), berlabel *pratinjau*. Angka pratinjau tidak dikirim ke server. |
| **BR-8** | Simpan dinonaktifkan selama request berjalan (tak bisa dobel). Gagal → pesan Postgres asli sampai ke layar, halaman tetap terbuka dengan nilai terisi. |
| **BR-9** | Sukses → notifikasi sukses dan kembali ke daftar Sewa. Pesan tidak mengklaim apakah hutang dibuat; pratinjau `Sisa` (BR-7) sudah jadi sinyalnya. |
| **BR-10** | Halaman menolak sewa yang tidak `ACTIVE` saat dibuka (RPC juga menolaknya — dua lapis, bukan satu). |
| **BR-11** | `update_rental` dan `delete_rental` tampil sebagai **tombol** berlabel + ikon; perilaku dan konfirmasi tidak berubah. |
| **BR-12** | Tanpa migration, tanpa RPC baru, tanpa `SupabaseClient` method baru. `v_rentals` dibaca lewat `view()` yang sudah ada. |
| **BR-13** | Baris `COMPLETED`/`CANCELLED` tidak menampilkan tombol pengembalian; tidak ada jalur penutupan kedua untuk sewa yang sudah tutup. |

## Acceptance criteria

| ID | Criterion |
|---|---|
| **AC-1** | Kolom pertama tabel Sewa menampilkan tombol Proses pengembalian pada baris ACTIVE, tidak pada dua status lain. |
| **AC-2** | Klik tombol membuka halaman yang menampilkan konteks sewa itu dari `v_rentals`; sewa lain tidak ikut tampil. |
| **AC-3** | Prefill: waktu kembali = sekarang, bensin kembali = bensin keluar, subtotal = `tarif + add_on.amount`, diskon = `discount`, KM kosong, biaya tambahan kosong. |
| **AC-4** | Menyimpan dengan Sisa > 0 membuat **tepat satu** `hutang` dengan `jumlah_awal` = Sisa; Sisa ≤ 0 membuat **nol**. Dibuktikan langsung di DB. |
| **AC-5** | Setelah simpan: `status` = `COMPLETED`, `returned_at` = waktu yang diketik, `kondisi_kembali` = `{bensinKotak, km, photos: []}`, kendaraan kembali `TERSEDIA`. |
| **AC-6** | Biaya tambahan masuk `charges`; subtotal dan diskon tercermin di `total_bill`; pembayaran baru masuk `payments`. |
| **AC-7** | `total_bill` dan `Sisa` di DB sama dengan pratinjau pada input yang sama (selisih 0 rupiah). |
| **AC-8** | Tombol simpan tidak bisa dobel; request gagal menampilkan pesan Postgres asli dan halaman tetap terbuka. |
| **AC-9** | Sewa COMPLETED dan CANCELLED tidak menawarkan pengembalian; membuka URL halaman langsung untuk sewa itu ditolak. |
| **AC-10** | *Ubah catatan* dan *Hapus* terender sebagai tombol berlabel; konfirmasi hapus dan efek hapus sama seperti sebelum PRD ini. |
| **AC-11** | Tidak ada migration baru, RPC baru, atau method `SupabaseClient` baru; 59 test panel tetap hijau, ditambah test untuk AC-1, AC-4, AC-7, AC-9. |

## Scope

**In scope**

1. `RentalsList.php`: kolom aksi pertama + `button()` pada dua action lama.
2. Satu page Filament baru (halaman pengembalian) + view blade-nya.
3. Test untuk AC-1, AC-4, AC-7, AC-9; AC-5/AC-6 memakai pola live test yang sudah ada.

**Out of scope (non-goals)**

- Upload/hapus foto pengembalian, kamera, storage (D-1). Sewa yang ditutup dari panel akan punya **nol**
  foto kembali.
- Saran penyesuaian bensin dan harga-per-kotak (D-1) — rumus §6 tetap hanya di layar HP.
- Full rental edit, hutang `jumlah_awal` edit, pembayaran pada sewa COMPLETED (butuh `rpc_create_payment`,
  D-20).
- Mengubah tarif, tanggal, kendaraan, atau `add_on` sewa yang sedang berjalan.
- Hosting, APK, perubahan pada app mobile.

## Known exceptions — dicatat, tidak dibangun

- **Pesan sukses tidak menyebut id hutang.** `rpc_close_rental` mengembalikan `{rentalId, hutangId}`, tapi
  `SupabaseClient::rpc()` bertipe `void` dan membuang body. Membacanya berarti method baru (BR-12).
  Pratinjau Sisa sudah memberi tahu hasilnya.
- **Pratinjau = duplikat tampilan, bukan duplikat otoritas.** Rumusnya menyalin `v_rentals.total_bill`;
  kalau keduanya menyimpang, DB yang benar dan itu bug tampilan.

## Open questions

- **OQ-1 (Farrel, open).** `PengembalianScreen.tsx:219` prefill subtotal dari `tarif` saja dan `:186`
  diskon kosong, sedangkan panel prefill `tarif + add_on.amount` dan `discount`. Disengaja sebagai
  "harga akhir", atau hutang teknis yang perlu PRD sendiri? Panel memakai prefill yang tidak membuang
  keduanya.
- **OQ-2** ✅ Dijawab oleh urutan: PRD-9 sudah selesai di v1.0.1, tidak perlu digabung — panel menambah
  kolom aksi pertama saja.
- **OQ-3 (Lead, v1.0.2)** koreksi `docs/agents/components/admin-panel.md:41` saat implementasi; jangan
  tambah method client.

## What this costs

| Item | Size |
|---|---|
| Schema · Release | nol migration · tidak ada release, local dev saja |
| Panel · Tests | 1 kolom + `button()` di `RentalsList.php`, 1 page baru (~150 baris) + blade · 1 file test, ~4 kasus |

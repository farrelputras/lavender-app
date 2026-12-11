# PRD-11 — Sewa bisa diisi banyak sekaligus dari satu file

- **PRD:** 11 — refer to this as **PRD-11**. Third PRD for `apps/lavender-admin/`.
- **Status:** ⏳ **DELIVERED — code complete 2026-12-11**, admin-panel v1.0.2
  (`docs/releases/admin-panel-v1-0-2.md`; report `docs/reports/admin-panel-v1-0-2.md`). All ACs closed at
  the panel surface; the DB half of AC-3/6/8 awaits the live verification SQL. Product amended BR-3/BR-5/
  AC-2/AC-10 to the 22-column template `(A-1)`, 2026-12-09.
- **Author:** Product · 2026-12-09 (request from Farrel).
- **Priority:** medium. Today each sewa is typed into a modal, one at a time.
- **Related:** **PRD-10** (`docs/prd/PRD-10-buat-sewa-form.md`, approved 2026-12-09) — decides whether a
  borrower is free text; BR-4 below carries both states · hard rules
  `docs/agents/components/admin-panel.md` · D-22 (tarif diketik, §6 stays in SQL) · D-26 (WIB wall
  time) · `docs/reports/admin-panel-v1.md` (v1 create/edit this extends).

## Problem statement

Sewa baru hari ini hanya lewat modal "Buat sewa": satu penyewa, satu kendaraan, satu tarif, diketik
manual per sewa. Saat sewa masuk beruntun, Farrel mengulang modal yang sama belasan kali — dan
kesalahan ketik tarif atau tanggal baru ketahuan setelah tersimpan, karena tidak ada langkah melihat
isi sebelum eksekusi.

## Affected users

- **Farrel** — satu-satunya pengguna panel; yang mengetik, dan yang mengimpor.
- **Mom** — tidak langsung: sewa yang salah input berarti tagihan salah di HP-nya.

## Current behavior (verified 2026-12-09)

| Where | Today |
|---|---|
| `RentalsList.php:35-88` | satu header action `Buat sewa`, satu RPC per submit |
| `RentalsList.php:65` | `callRpc('rpc_create_rental', ['payload' => [...]])`, payload disusun di PHP |
| `SupabaseListPage.php:15-18` | `Table::records()` atas view; **tidak ada Eloquent model** untuk sewa |
| `vendor/filament/actions/src/ImportAction.php` | ada, tapi `Importer` butuh `Model` + tabel lokal `imports` + queue, CSV-only, dan tanpa langkah preview |

## Behavioural requirements

| ID | Requirement |
|---|---|
| **BR-1** | Sewa page punya header action kedua, **Impor sewa**, di samping **Buat sewa**. Tombol **Unduh template** ada di dalam modal impor, bukan tombol header ketiga. |
| **BR-2** | Modal impor = dua langkah dalam satu modal: (1) `FileUpload` CSV + link unduh template, (2) setelah file dipilih, **tabel preview** baris-per-baris dengan verdict valid/invalid + alasannya, lalu tombol **Simpan N baris**. Tidak ada tulisan ke DB sebelum tombol itu ditekan. |
| **BR-3** | Template CSV: satu header row, tanpa contoh baris data, UTF-8, kolom persis berurutan — 14 kolom lama (`penyewa_nama, kendaraan, mulai, jatuh_tempo, paket_hari, paket_jam, tarif, bensin_kotak, km, add_on, add_on_amount, diskon, tujuan, catatan`) lalu 8 kolom snapshot PRD-10 (`penyewa_nim, penyewa_kampus, penyewa_phone, penyewa_alamat, teman_nama, teman_phone, jaminan, dp`) — **(A-1)** 22 kolom; `penyewa` kini bernama `penyewa_nama`. Tanggal `YYYY-MM-DD HH:mm`. Nama file `template-sewa.csv`. |
| **BR-4** | `penyewa` **sebelum PRD-10**: dicocokkan ke `users.name` — trimmed, case-insensitive; tidak ketemu atau cocok ke lebih dari satu = baris invalid. **Setelah PRD-10** (berlaku sekarang — PRD-10 shipped di v1.0.1): nilai CSV diteruskan apa adanya sebagai `penyewa_nama`, tanpa lookup, karena penyewa boleh tidak terdaftar. `kendaraan` selalu dicocokkan ke `vehicles.plate` (trimmed, case-insensitive, tidak ketemu = invalid). Panel tidak pernah meminta UUID. |
| **BR-5** | Validasi preview mencerminkan form "Buat sewa" **(A-1)**: `penyewa_nama` & `penyewa_phone` wajib terisi — free text, tanpa lookup; kendaraan ada & `TERSEDIA`; `jatuh_tempo` > `mulai`; `paket_hari` ≥ 0; `paket_jam` ∈ {0, 6, 12}; `tarif` ≥ 0 wajib; `bensin_kotak` ≥ 0 wajib; `dp` ≥ 0; angka lain integer; `diskon`/`add_on_amount` kosong = 0; `km`/`tujuan`/`catatan`/`add_on`/`jaminan` dan snapshot lain kosong = null/`''`. |
| **BR-6** | Plat yang sama muncul dua kali dalam satu file = kemunculan kedua invalid ("kendaraan sudah dipakai baris N"), karena baris pertama akan membuatnya `DISEWA`. Cermin dari perilaku `rpc_create_rental`, bukan aturan baru. |
| **BR-7** | Simpan = satu `rpc_create_rental` **per baris valid**, berurutan. Baris invalid tidak pernah dikirim. RPC gagal di tengah (mis. kendaraan sudah diambil orang lain) menandai baris itu gagal dan lanjut ke baris berikutnya. Modal ditutup dengan ringkasan "N disimpan · M gagal" plus daftar alasan gagal. |
| **BR-8** | `tarif` dari CSV diteruskan apa adanya ke RPC. Panel tidak menghitung komposisi tarif, tidak membaca tarif kendaraan, tidak menyentuh §6 (D-22). |
| **BR-9** | Tanggal CSV adalah wall time WIB tanpa offset, di-`Carbon::parse` apa adanya — sama seperti `DateTimePicker` (D-26). Tidak ada konversi zona waktu. |
| **BR-10** | Tidak ada RPC baru, tidak ada migration Supabase, tidak ada Eloquent model, tidak ada tabel lokal `imports`, tidak ada dependency baru. CSV dibaca dengan fungsi native PHP. |
| **BR-11** | Batas file 500 baris data; di atas itu preview menolak dengan pesan, tidak memotong diam-diam. |
| **BR-12** | Baris hasil impor **tidak** diberi penanda apa pun (`notes` apa adanya dari CSV). Hasil impor dan input manual tidak bisa dibedakan. |
| **BR-13** | Halaman lain (Kendaraan, Penyewa, Hutang, Pembayaran), form "Buat sewa", mobile app, dan semua write path lain tidak berubah. |

## Acceptance criteria

| ID | Criterion |
|---|---|
| **AC-1** | Sewa page menampilkan "Impor sewa" di samping "Buat sewa"; modalnya punya `FileUpload` CSV dan link unduh template. |
| **AC-2** | Unduh template menghasilkan `template-sewa.csv` berisi tepat satu header row dengan 22 kolom BR-3 **(A-1)**, terbuka di Excel sebagai 22 kolom terpisah. |
| **AC-3** | Upload file 3 baris valid → preview menampilkan 3 baris valid; jumlah baris di DB sebelum dan sesudah langkah preview identik. |
| **AC-4** | Penyewa tidak dikenal (hanya berlaku sebelum PRD-10), plat tidak dikenal, kendaraan tidak `TERSEDIA`, `jatuh_tempo` sebelum `mulai`, atau `tarif` bukan angka — masing-masing menandai **hanya** baris itu invalid dengan alasan spesifik; baris lain tetap valid. |
| **AC-5** | Dua baris dengan plat sama → baris pertama valid, kedua invalid dengan alasan menyebut nomor baris pertama. |
| **AC-6** | Simpan file campuran membuat sewa hanya untuk baris valid lewat `rpc_create_rental`; kendaraan terkait menjadi `DISEWA`; notifikasi melaporkan jumlah tersimpan/gagal. `total_bill` tiap sewa sama dengan sewa yang dibuat lewat "Buat sewa" dengan field identik (dibanding dari DB, bukan dari hitungan panel). |
| **AC-7** | Satu baris gagal di level RPC saat simpan tidak membatalkan baris lain; baris yang sudah tersimpan tetap tersimpan, dan ringkasan menyebut baris gagal. |
| **AC-8** | Preview dan validasi tidak menulis apa pun; impor tidak mengubah `users`/`payments`/`hutang`, dan `vehicles` hanya berubah status karena RPC. |
| **AC-9** | File 501 baris ditolak dengan pesan sebelum ada RPC dipanggil; file 500 baris diterima. |
| **AC-10** | Baris tanpa `penyewa_nama`/`penyewa_phone`/`kendaraan`/`mulai`/`jatuh_tempo`/`tarif`/`bensin_kotak` ditolak sebagai invalid, bukan diisi default diam-diam **(A-1)**. |
| **AC-11** | Panel suite (59 test) tetap hijau, plus test baru: validasi preview, satu panggilan RPC per baris valid, nol panggilan sebelum konfirmasi. |

## Scope

**In scope**

1. `RentalsList.php`: satu `Action` header "Impor sewa" (upload → preview → simpan) + `StreamedResponse` template.
2. Parser CSV + validator baris + resolver penyewa/plat, satu class kecil di `app/Support/` atau di samping page.
3. Test untuk AC-3 … AC-10.

**Out of scope (non-goals)**

- XLSX/Excel asli (butuh dependency baru — approval terpisah), multi-sheet, kolom bebas.
- Edit/hapus massal, undo, atau batch-id yang mengikat hasil impor jadi satu grup.
- Filament `ImportAction`/`Importer` native (BR-10: memaksa model Eloquent + tabel lokal, tanpa langkah preview).
- Pagination, search, filter pada tabel (PRD-9).
- Import ke halaman selain Sewa.

## Known exceptions — record these, or they read as drift

- **Impor tidak atomik** (BR-7): file setengah jadi tetap masuk sebagian. Pilihan sadar — 95 sewa masuk
  lebih baik daripada 0, dan `rpc_create_rental` tidak punya rollback lintas baris.
- **Preview di dalam modal, bukan section permanen di atas tabel.** Semua komponennya Filament native;
  section terpisah akan jadi blade custom tanpa keuntungan.
- **Template tanpa contoh baris.** Satu baris contoh akan ikut tervalidasi dan bisa tersimpan tak sengaja.
- **Tidak ada jejak "ini hasil impor"** (BR-12). Farrel memilih tidak perlu.

## Open questions

- **OQ-1** ✅ Answered `[by-Farrel]` 2026-12-09 — template diperlebar; lihat BR-3 / BR-5 / AC-2 / AC-10
  **(A-1)**.
- **OQ-2** ✅ Dijawab oleh urutan: PRD-10 shipped di v1.0.1, jadi `penyewa` lewat apa adanya sebagai
  `penyewa_nama` (BR-4).
- **OQ-3 (Lead).** Tabel preview 100+ baris di dalam modal: `RepeatableEntry` vs komponen tabel ringan —
  pilih saat implementasi, ukur dengan file 100 baris.
- **OQ-4 (Farrel, deferred).** Excel asli → `PhpSpreadsheet` butuh approval terpisah
  (`apps/lavender-admin/AGENTS.md`).
- **OQ-5** ✅ PM: terima request blokir — 500 RPC berurutan tanpa queue; dicatat sebagai ceiling di plan,
  bukan dipotong diam-diam.

## What this costs

| Item | Size |
|---|---|
| Schema | none — no migration, no RPC |
| Panel | `RentalsList.php` + 1 parser/validator class, ~120 lines |
| Tests | ~8 cases (preview validity, save loop, no-write-before-confirm) |
| Release | none — local dev only |

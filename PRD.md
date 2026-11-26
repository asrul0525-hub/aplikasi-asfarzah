# Product Requirements Document (PRD) — Aplikasi Asfarzah

- **Versi:** 1.0 (Fase 1 / MVP)
- **Tanggal:** 2026-11-26
- **Status:** Siap untuk Perencanaan Teknis & Implementasi
- **Dokumen Rujukan:** [brainstrom.md](file:///d:/aplikasi-asfarzah/brainstrom.md)

---

## 1. Ringkasan Produk & Tujuan Bisnis

### 1.1 Latar Belakang
**Aplikasi Asfarzah** adalah aplikasi web terpadu untuk pemesanan mandiri berbasis QR Code, kasir dengan pencetakan antrian dapur, dan pembukuan harian untuk **satu tempat makan *dine-in* milik sendiri**. Pada alur operasional manual sebelumnya (pelanggan mengambil menu dan menulis pesanan di kertas di kasir atau dicatat pelayan, lalu membayar setelah selesai makan), muncul tiga masalah utama:
1. **Gesekan pelayanan:** Beberapa pelayan dinilai kurang ramah terhadap pelanggan.
2. **Keterlambatan pengantaran:** Pesanan sering terlambat diantar ke meja karena tidak ada pencatatan dan pantauan waktu tunggu di kasir.
3. **Urutan penyajian tertukar (menyelak):** Tidak adanya nomor antrian membuat pelanggan A yang memesan lebih awal sering disajikan lebih lambat dibandingkan pelanggan B yang memesan belakangan.

### 1.2 Objektif Fase 1
1. Mengganti pencatatan kertas di meja/kasir dengan pemesanan mandiri via QR Code tanpa login dan tanpa install aplikasi.
2. Menerapkan alur **bayar di awal (*pay-first*)** — QRIS otomatis Midtrans atau tunai di kasir — sehingga hanya pesanan yang sah dan lunas yang mendapat **nomor antrian harian berurutan** dan dicetak ke dapur.
3. Memusatkan pemantauan keterlambatan dan validasi status **"Sudah Diantar"** di **1 tablet Android kasir** dengan **1 printer thermal 58mm via RawBT**.
4. Menyediakan pembukuan harian yang rapi dan akurat bagi **Owner**, mencakup pemisahan pemasukan per metode bayar, pengeluaran terpadu (termasuk kas keluar laci kasir), refund penuh/parsial, tutup kasir harian, dan estimasi untung-rugi sederhana.

### 1.3 Success Metrics / KPI
| Metrik | Target Fase 1 | Cara Mengukur |
|---|---|---|
| Integritas nomor antrian | **0** nomor antrian ganda atau meloncat saat transaksi paralel | Pengujian konkurensi DB & log `daily_queue_counters` / `orders` |
| Akurasi antrian bayar di awal | **0** pesanan belum lunas yang mendapat nomor antrian atau tercetak ke dapur | Pemeriksaan status sebelum cetak & query `orders` |
| Keterukuran kecepatan antar | **100%** pesanan selesai memiliki catatan `paid_at` dan `served_at` | Laporan rata-rata waktu antar Owner |
| Kepatuhan tutup kasir & audit | **100%** refund, kas keluar laci, dan pergantian kasir jaga tercatat dengan `cashier_name_snapshot` | Rekonsiliasi `cashier_closings`, `expenses`, & `order_audit_logs` |
| Kesiapan adopsi perangkat kasir | Cetak dapur selesai **1 ketukan** lewat RawBT tanpa popup dialog print Android | Uji cetak pada tablet Android + printer 58mm |

---

## 2. Ruang Lingkup (Scope)

### 2.1 Termasuk dalam Fase 1 (In-Scope)
- Pemesanan QR pelanggan tanpa login: QR unik per meja (*dine-in*) dan 1 QR khusus *Takeaway* (Bungkus) di meja kasir.
- Input pesanan manual di layar kasir untuk pelanggan tanpa HP atau bingung scan QR.
- Metode pembayaran normal: **Tunai (`cash`)** di kasir dan **QRIS Otomatis Midtrans (`qris_midtrans`)**, ditambah jalur darurat **Non-Tunai Cadangan (`manual_non_cash`)** saat jaringan/Midtrans terganggu.
- Nomor antrian harian atomik (`#001`, `#002`, ...) reset per tanggal kalender (jam operasional **10:00–22:00**, tidak melewati `00:00`).
- Cetak kertas dapur thermal 58mm (lebar 32 karakter) via RawBT, cetak ulang `[CETAK ULANG]`, slip koreksi `[KOREKSI / BATAL ITEM]`, dan struk pelanggan opsional.
- Validasi pengantaran terpusat di kasir, timer keterlambatan (`< 15m` normal, `>= 15m` kuning, `>= 25m` merah), halaman status pelanggan (`/pesanan/{token}`), serta tombol pelengkap *"Pesanan Sudah Diterima"* & *"Pesanan Belum Datang"*.
- 1 akun login Kasir dengan input/ganti **Nama Kasir Jaga** tanpa logout + log pergantian jaga.
- Pembatalan pesanan lunas (penuh maupun sebagian item) langsung oleh kasir dengan alasan wajib dan pilihan refund (`cash_drawer` atau `owner_transfer`).
- Pencatatan **Kas Keluar Laci** oleh kasir, **1 kali Tutup Kasir Harian** per hari, toggle 1-klik menu Habis/Tersedia, serta modul Pembukuan, Audit Log, CRUD Master, Generator QR, dan Ekspor CSV/Excel untuk Owner.

### 2.2 Di Luar Cakupan Fase 1 (Out-of-Scope / Ditunda)
- **Perhitungan stok bahan baku, kartu stok, resep per menu, dan HPP otomatis** → *Ditunda ke Fase 2* (struktur database Fase 1 disiapkan agar tabel stok dapat ditambahkan tanpa mengubah tabel transaksi inti).
- **Varian menu berbeda harga, pilihan wajib, dan *topping*/add-on berbayar** → Setiap menu hanya memiliki **1 harga tetap**; penyesuaian (mis. tidak pedas) lewat catatan teks bebas.
- **Diskon, promo, voucher, pajak/PB1/*service charge* otomatis, dan pesanan gratis (`Rp 0`)** → Harga menu dihitung bersih dan murni sesuai katalog.
- **Multi-cabang / multi-tenant**, sistem **bayar belakangan (*open bill*)**, **layar dapur (KDS)**, **aplikasi HP khusus pengantar/pelayan**, **pemisahan printer makanan vs minuman**, **aplikasi kasir Android native (APK)**, integrasi **ojek online**, serta **akuntansi jurnal ganda**.

---

## 3. Persona Pengguna & Matriks Hak Akses (RBAC)

### 3.1 Deskripsi Persona
1. **Pelanggan (Tanpa Login):** Pengunjung yang makan di tempat (*dine-in*) via scan QR meja atau membeli bungkus (*takeaway*) via scan QR di meja kasir.
2. **Kasir (1 Akun Login + Nama Kasir Jaga):** Petugas meja kasir yang memproses pembayaran tunai/manual, mencetak kertas dapur ke printer 58mm, menyerahkan kertas ke dapur, memvalidasi pesanan diantar, mencatat kas keluar laci, menangani pembatalan/refund, dan menutup kasir harian. Dapat berganti nama kasir jaga saat dibantu karyawan *backup*.
3. **Owner / Admin (Login Penuh):** Pemilik/pengelola usaha yang memantau pembukuan pemasukan-pengeluaran, estimasi untung-rugi, daftar refund transfer manual, log audit, serta mengelola master menu, meja/QR, pengguna, dan pengaturan toko/Midtrans.

### 3.2 Matriks Hak Akses (RBAC)
| Kemampuan / Rute | Pelanggan (Publik) | Kasir (`cashier`) | Owner (`owner`) |
|---|---|---|---|
| Scan QR meja/takeaway, lihat menu aktif, checkout | Ya | Ya (via input manual) | Ya (visibilitas penuh) |
| Lihat halaman status pesanan (`/pesanan/{token}`) | Ya (hanya token sendiri) | Ya | Ya |
| Klik *"Pesanan Sudah Diterima"* / *"Belum Datang"* | Ya | Tidak | Tidak |
| Input / ganti **Nama Kasir Jaga** | Tidak | Ya | Ya (bila bertugas) |
| Konfirmasi Tunai, Input Manual, Alihkan ke Non-Tunai Cadangan | Tidak | Ya | Ya |
| Cetak dapur RawBT, Cetak Ulang, Slip Koreksi, Struk Pelanggan | Tidak | Ya | Ya |
| Klik **"Sudah Diantar"** & Toggle Menu **"Habis / Tersedia"** | Tidak | Ya | Ya |
| Pembatalan pesanan lunas & refund (penuh / parsial) | Tidak | Ya (wajib alasan + log) | Ya (wajib alasan + log) |
| Input **Kas Keluar Laci** (`cashier_drawer`) & **Tutup Kasir Harian** | Tidak | Ya | Ya |
| Hapus permanen transaksi lunas | **Tidak (Dilarang)** | **Tidak (Dilarang)** | **Tidak (Dilarang)** |
| Rekap Pemasukan, Pengeluaran Owner, Estimasi Untung-Rugi, Ekspor | Tidak | **Tidak (HTTP 403)** | Ya |
| Tandai Refund `owner_transfer` sudah ditransfer | Tidak | **Tidak (HTTP 403)** | Ya |
| CRUD Menu/Kategori/Meja/QR, Kelola Akun, Pengaturan Midtrans, Log Audit | Tidak | **Tidak (HTTP 403)** | Ya |

---

## 4. Persyaratan Fungsional (`FR-01` s/d `FR-12`)

### `FR-01` — Pemesanan QR per Meja & QR Khusus Takeaway
- **Deskripsi:** Sistem menyediakan rute publik `/order/meja/{kode}` untuk setiap meja *dine-in* aktif dan 1 rute khusus `/order/takeaway` untuk stiker QR di meja kasir.
- **Acceptance Criteria:**
  - Memindai `/order/meja/{kode}` otomatis mengunci `order_type = dine_in` dan `dining_table_id` sesuai `{kode}`; meja tidak dapat diganti bebas oleh pelanggan.
  - Memindai `/order/takeaway` otomatis mengunci `order_type = takeaway` pada entitas lokasi Takeaway kasir.
  - Memindai `{kode}` meja yang tidak ditemukan atau berstatus non-aktif menampilkan halaman informasi ramah (bukan error sistem 500) dan melarang checkout.

### `FR-02` — Katalog Menu Harga Tetap, Catatan Item, & Proteksi Menu Habis
- **Deskripsi:** Pelanggan melihat menu terkelompok per kategori dengan 1 harga tetap, mengisi catatan teks per item, dan opsional mengisi nama pelanggan.
- **Acceptance Criteria:**
  - Menu yang tidak aktif (`is_active = false`) tidak tampil; menu aktif dengan `is_available = false` tampil dengan label **"Habis"** dan tombol tambah ke keranjang dinonaktifkan.
  - Setiap item di keranjang mendukung jumlah (`quantity >= 1`) dan catatan teks bebas opsional (`notes`).
  - Field `customer_name` bersifat opsional saat checkout (dengan petunjuk anjuran pengisian untuk pesanan Takeaway).
  - Server menolak checkout jika ada item yang saat submit sudah menjadi `is_available = false` atau `is_active = false` dan mengembalikan pesan item mana yang habis.

### `FR-03` — Checkout Bayar di Awal & Halaman Status Publik (`/pesanan/{token}`)
- **Deskripsi:** Pelanggan memilih metode bayar **QRIS Otomatis (Midtrans)** atau **Tunai di Kasir**, lalu diarahkan ke halaman status bertoken acak.
- **Acceptance Criteria:**
  - Total pesanan dihitung di sisi server murni dari `SUM(menu_items.harga * quantity)` tanpa pajak/diskon/item `Rp 0`.
  - Memilih **QRIS Otomatis** membuat order `MENUNGGU_BAYAR`, memanggil Midtrans untuk mendapatkan QRIS dinamis + waktu kedaluwarsa (`15 menit` default), dan menampilkan kode QRIS + countdown di layar pelanggan.
  - Memilih **Tunai di Kasir** membuat order `MENUNGGU_TUNAI` dengan `order_code` singkat untuk ditunjukkan ke kasir.
  - Halaman `/pesanan/{token}` (tanpa login, polling `5–10 detik`) menampilkan nomor antrian (setelah `DIBAYAR`), rincian item (termasuk jumlah dibatalkan bila ada refund parsial), status terkini, tombol **"Pesanan Sudah Diterima"** (`customer_confirmed_at`), serta tombol **"Pesanan Belum Datang"** (`customer_delayed_flag_at`) yang hanya aktif jika pesanan sudah berstatus lunas (`DIBAYAR` / `DICETAK_DAPUR`) melewati ambang kuning (`>= 15 menit` default).

### `FR-04` — Penerbitan Nomor Antrian Harian Atomik & Kedaluwarsa Otomatis
- **Deskripsi:** Nomor antrian harian (`#001`, `#002`, ...) diterbitkan tepat saat pembayaran menjadi lunas (`DIBAYAR`), mengikuti tanggal kalender jam operasional `10:00–22:00`.
- **Acceptance Criteria:**
  - Pesanan berstatus `MENUNGGU_BAYAR`, `MENUNGGU_TUNAI`, dan `KEDALUWARSA` **wajib** memiliki `queue_number = NULL`.
  - Transisi menuju `DIBAYAR` memanggil mekanisme atomik (`DB::transaction` + `lockForUpdate` pada `daily_queue_counters`) sehingga transaksi paralel menghasilkan nomor urut berurutan tanpa duplikasi atau celah.
  - Webhook Midtrans memverifikasi `signature_key` (`SHA512(order_id + status_code + gross_amount + server_key)`), bersifat idempoten untuk notifikasi `settlement` berulang, dan menolak nominal yang tidak cocok.
  - Command terjadwal (`orders:expire-unpaid`) mengubah pesanan `MENUNGGU_BAYAR` / `MENUNGGU_TUNAI` yang melewati batas menit kedaluwarsa (`15 menit` default) menjadi `KEDALUWARSA` tanpa menerbitkan nomor antrian.

### `FR-05` — Identitas Kasir Jaga Aktif (1 Akun Kasir + Input Nama Kasir Jaga)
- **Deskripsi:** Akun tunggal kasir wajib memiliki nama kasir jaga aktif yang dapat diganti langsung di layar kasir saat karyawan *backup* bertugas sementara.
- **Acceptance Criteria:**
  - Jika belum ada nama kasir jaga aktif di sesi/database, kasir diminta mengisi nama kasir jaga terlebih dahulu sebelum melakukan aksi operasional.
  - Mengganti nama kasir jaga tidak melakukan logout, langsung menutup entri aktif sebelumnya pada `cashier_duty_logs` (`ended_at`), membuat baris log baru (`started_at`), dan dicatat pada `order_audit_logs` / `cashier_duty_logs`.
  - Seluruh aksi operasional kasir (konfirmasi lunas, input manual, cetak, refund, kas keluar laci, tutup kasir) menyimpan `cashier_name_snapshot` sesuai nama kasir jaga yang aktif saat aksi terjadi.

### `FR-06` — Layar Kasir: Konfirmasi Tunai, Input Manual, & Non-Tunai Cadangan
- **Deskripsi:** Kasir menangani pesanan QR tunai, membuat pesanan manual, dan memakai jalur darurat Non-Tunai Cadangan saat gangguan jaringan/Midtrans.
- **Acceptance Criteria:**
  - Tab **Menunggu Tunai** menampilkan semua order `MENUNGGU_TUNAI`; kasir menginput `cash_received >= total_amount`, melihat kembalian otomatis, dan klik **Konfirmasi Lunas** → order berpindah ke `DIBAYAR` + terbit `queue_number`.
  - Form **Pesanan Manual Kasir** memungkinkan memilih meja *dine-in* atau *takeaway*, memilih menu + catatan item, nama pelanggan opsional, dan 3 opsi bayar:
    1. **Tunai:** langsung `DIBAYAR` + terbit `queue_number`.
    2. **QRIS Midtrans:** menampilkan modal QRIS dinamis Midtrans di layar tablet kasir (`MENUNGGU_BAYAR`) sampai webhook `settlement` tiba.
    3. **Non-Tunai Cadangan (`manual_non_cash`):** wajib mengisi kanal/referensi (`fallback_channel`, mis. *Transfer BCA*, *EDC*, *QRIS Statis*), langsung `DIBAYAR` + terbit `queue_number`.
  - Pesanan QR pelanggan yang berstatus `MENUNGGU_BAYAR` juga dapat dialihkan kasir ke `manual_non_cash` bila terjadi gangguan Midtrans/jaringan.

### `FR-07` — Cetak Thermal 58mm via RawBT & Kunci Anti-Cetak Ganda
- **Deskripsi:** Kasir mencetak kertas pesanan dapur dan struk opsional ke printer 58mm via RawBT dengan format lebar 32 karakter/baris.
- **Acceptance Criteria:**
  - Payload cetakan dapur (32 kolom) memuat: `ANTRIAN #XXX` (besar & tebal), `MEJA XX` atau `BUNGKUS / TAKEAWAY` (besar & tebal), tanggal & jam lunas, nama pelanggan (jika ada), daftar `Qty x Nama Menu`, serta baris catatan item.
  - Tombol **"Cetak ke Dapur"** mengirim payload ke RawBT di tablet Android tanpa popup dialog cetak bawaan dan memindahkan status `DIBAYAR -> DICETAK_DAPUR` secara atomik di server (`printed_at` terisi).
  - Klik bersamaan dari dua tab/permintaan pada order `DIBAYAR` hanya berhasil mengubah status satu kali (permintaan kedua tidak mengeksekusi cetak awal ganda).
  - Tombol **"Cetak Ulang"** mencetak ulang slip dapur dengan header tegas `[CETAK ULANG]` dan menulis entri `order_audit_logs`.
  - Tombol **"Cetak Struk Pelanggan"** tersedia opsional untuk mencetak nota harga & metode bayar.
  - Web kasir menyediakan pratinjau isi kertas sebagai cadangan bila koneksi Bluetooth ke printer terganggu.

### `FR-08` — Validasi Pengantaran Terpusat, Timer Keterlambatan, Polling, & Toggle Menu
- **Deskripsi:** Kasir memantau urutan antrian aktif, mendeteksi pesanan terlambat, menandai "Sudah Diantar", dan mengontrol ketersediaan menu.
- **Acceptance Criteria:**
  - Layar kasir melakukan auto-polling tiap `3–5 detik` dan memutar audio notifikasi ketika jumlah/ID order berstatus `DIBAYAR` bertambah.
  - Antrian aktif (`DIBAYAR` & `DICETAK_DAPUR`) terurut kronologis dari `paid_at` / `queue_number` paling kecil di posisi teratas dengan timer menit berjalan sejak `paid_at`.
  - Warna status keterlambatan mengikuti pengaturan (default: `< 15m` normal, `>= 15m` kuning, `>= 25m` merah), disertai lencana mencolok jika `customer_delayed_flag_at` terisi ("Pelanggan lapor belum datang") atau tanda informasi jika `customer_confirmed_at` terisi.
  - Tombol **"Sudah Diantar"** mengubah status ke `SELESAI_DIANTAR` dan mengisi `served_at`.
  - Panel kontrol cepat menu mengizinkan toggle `is_available` (Habis/Tersedia) dalam 1 klik tanpa izin mengubah harga atau menghapus menu.

### `FR-09` — Pembatalan Pesanan Lunas (Penuh & Parsial) & Refund oleh Kasir
- **Deskripsi:** Kasir langsung membatalkan seluruh pesanan atau sebagian item pada transaksi yang sudah `DIBAYAR` / `DICETAK_DAPUR` / `SELESAI_DIANTAR` bila terjadi kondisi lapangan (mis. item habis).
- **Acceptance Criteria:**
  - Wajib mengisi `reason` (alasan pembatalan) dan memilih `refund_method`: `cash_drawer` (tunai dari laci kasir) atau `owner_transfer` (transfer manual oleh Owner).
  - **Batal Sebagian Item (*Partial*):** Kasir memilih item dan jumlah batal (`1 <= qty_batal <= quantity - cancelled_quantity`). Sistem memblokir input jika melebihi sisa item, menambah `order_items.cancelled_quantity`, menambah `orders.refunded_amount`, mempertahankan status order berjalan (jika masih ada sisa item aktif), dan menyediakan cetak slip koreksi dapur `[KOREKSI / BATAL ITEM]` bila order sudah berstatus `DICETAK_DAPUR`.
  - **Batal Penuh (*Full*):** Jika seluruh sisa item dibatalkan (atau memilih batal penuh), seluruh sisa `cancelled_quantity` ditandai batal, `refunded_amount = total_amount`, dan status order menjadi `DIBATALKAN`.
  - Setiap refund membuat record `order_refunds` + `order_refund_items` + `order_audit_logs` dengan `cashier_name_snapshot`. Data `orders` tidak pernah dihapus.

### `FR-10` — Kas Keluar Laci (*Petty Cash*) Terhubung ke Pembukuan Owner
- **Deskripsi:** Kasir mencatat pengeluaran tunai mendadak yang diambil langsung dari uang laci kasir.
- **Acceptance Criteria:**
  - Form **Kas Keluar Laci** di layar kasir menerima `expense_category_id`, `amount > 0`, dan `description` wajib, lalu menyimpan ke tabel `expenses` dengan `source = 'cashier_drawer'`, `expense_date = hari ini`, dan `cashier_name_snapshot`.
  - Kasir hanya dapat melihat daftar transaksi **Kas Keluar Laci** pada tanggal berjalan untuk pengecekan laci, dan tetap terblokir (`403`) dari menu pembukuan/laporan pengeluaran Owner.
  - Entri tersebut otomatis tampil di laporan pengeluaran Owner tanpa perlu input ulang oleh Owner.

### `FR-11` — Tutup Kasir Harian (1 Kali per Hari)
- **Deskripsi:** Di akhir hari operasional (sekitar 22:00), kasir melakukan tutup kasir harian untuk merekonsiliasi kas laci dan menutup pembukuan kasir hari itu.
- **Acceptance Criteria:**
  - Sistem hanya mengizinkan 1 rekap tutup kasir per `closing_date` (`unique`).
  - Sistem menghitung otomatis untuk `closing_date` tersebut:
    - `expected_qris_midtrans_total`: total pembayaran lunas `qris_midtrans`
    - `expected_manual_non_cash_total`: total pembayaran lunas `manual_non_cash`
    - `expected_cash_sales`: total pembayaran lunas `cash`
    - `total_cash_drawer_refunds`: total `order_refunds.refund_amount` dengan `refund_method = 'cash_drawer'`
    - `total_cash_drawer_expenses`: total `expenses.amount` dengan `source = 'cashier_drawer'`
    - `expected_cash_total = opening_cash (default 0) + expected_cash_sales - total_cash_drawer_refunds - total_cash_drawer_expenses`
  - Kasir menginput `opening_cash` (opsional, default `0`), `actual_cash_counted`, dan `notes` opsional; sistem menyimpan `difference_amount = actual_cash_counted - expected_cash_total` serta `cashier_name_snapshot`.

### `FR-12` — Pembukuan, Audit, Master Data, & Pengaturan Owner
- **Deskripsi:** Dashboard lengkap bagi Owner untuk memantau kesehatan keuangan, operasional, master data, dan ekspor laporan.
- **Acceptance Criteria:**
  - **Rekap Pemasukan (filter harian / rentang tanggal):** menampilkan Omzet Kotor, Total Refund (`cash_drawer` vs `owner_transfer`), **Omzet Bersih**, rincian per metode (`Tunai`, `QRIS Midtrans`, `Non-Tunai Cadangan`), menu terlaris, jumlah transaksi selesai, dan rata-rata waktu antar (`served_at - paid_at`).
  - **Daftar Refund Transfer Owner:** menampilkan semua refund bertipe `owner_transfer` dengan status `pending` / `transferred` dan tombol Owner untuk menandai **"Sudah Ditransfer"** + waktu transfer.
  - **Pengeluaran Terpadu:** menampilkan seluruh entri `cashier_drawer` (read/review) dan form tambah/kelola pengeluaran langsung `owner_direct` (dengan kategori yang bisa dikelola Owner dan unggah foto nota opsional).
  - **Ringkasan Arus Kas / Estimasi Untung-Rugi:** menampilkan `Omzet Bersih - Total Pengeluaran` per periode, dilengkapi tombol **Ekspor CSV/Excel** (pemasukan, pengeluaran, refund, dan tutup kasir).
  - **Log Audit:** menampilkan riwayat `cashier_duty_logs` dan `order_audit_logs` (cetak ulang, pembatalan/refund, pengalihan metode fallback).
  - **Master & Pengaturan:** CRUD `menu_categories`, `menu_items`, `dining_tables`, halaman siap cetak QR Code tiap meja + 1 QR Takeaway kasir, manajemen akun/password, dan `settings` (nama toko, footer struk, menit kedaluwarsa, ambang kuning/merah, kredensial & mode Midtrans).

---

## 5. Persyaratan Non-Fungsional (NFR)

1. **Keamanan & Otorisasi:**
   - Autentikasi berbasis session Laravel untuk rute `/kasir/*` dan `/owner/*`.
   - Middleware peran ketat: rute `/owner/*` wajib menolak akun `cashier` dengan HTTP `403`.
   - Webhook Midtrans hanya diakses melalui endpoint terverifikasi SHA-512 `signature_key` (dikecualikan dari CSRF dengan pengecekan signature ketat).
   - Halaman publik `/pesanan/{token}` menggunakan token acak tidak terurut (*unguessable*, minimal 32 karakter/UUID) agar pelanggan tidak dapat mengintip pesanan orang lain.
2. **Konsistensi Data & Konkurensi:**
   - Semua mutasi kritis (penerbitan `queue_number`, pencetakan awal `DIBAYAR -> DICETAK_DAPUR`, pencatatan refund parsial/penuh) berjalan dalam `DB::transaction()` dengan `lockForUpdate()` untuk mencegah *race condition*.
   - Seluruh angka uang disimpan sebagai integer Rupiah (`BIGINT`/`UNSIGNED INT` tanpa desimal float) untuk menghindari galat pembulatan.
3. **Kompatibilitas Perangkat & UX:**
   - Menu QR pelanggan dioptimalkan untuk layar *mobile portrait* (HP pelanggan), ringan dimuat di jaringan seluler.
   - Layar kasir dioptimalkan untuk *tablet Android landscape* dengan tombol sentuh berukuran besar (ramah jari saat jam ramai) dan terintegrasi langsung ke RawBT (`rawbt:base64,...`).
4. **Pemeliharaan & Ekstensi Fase 2:**
   - Kode terorganisir per service domain (`OrderCreationService`, `QueueNumberService`, `MidtransService`, `OrderRefundService`, `CashierClosingService`, `ThermalReceiptFormatter`).
   - Penambahan tabel Fase 2 (`ingredients`, `stock_movements`, `menu_recipes`) tidak memerlukan perubahan struktur tabel `orders`, `order_items`, atau `payments`.

---

## 6. Aturan Bisnis & Penanganan Kasus Tepi (*Edge Cases*)

| Kasus Tepi | Perilaku yang Diharapkan |
|---|---|
| Dua pembayaran (QRIS + Tunai) masuk bersamaan | `lockForUpdate()` pada `daily_queue_counters` memastikan antrian terbit berurutan `#001` lalu `#002` tanpa duplikasi. |
| Midtrans mengirim webhook `settlement` 2 kali | Pengecekan idempoten di transaksi DB melihat status sudah lunas/terbit antrian, tidak menerbitkan antrian kedua, mengembalikan `200 OK`. |
| Pelanggan ubah harga di request checkout browser | Server mengabaikan harga dari request dan menghitung total dari `menu_items.harga` di database. |
| Menu ditandai "Habis" saat pelanggan masih di keranjang | Saat submit checkout, server menolak pesanan dengan pesan jelas nama item yang baru saja habis. |
| Kasir klik cetak 2 kali atau dari 2 tab bersamaan | Update kondisional atomik (`WHERE status = 'DIBAYAR'`) hanya meloloskan klik pertama ke `DICETAK_DAPUR`; klik kedua menolak cetak awal dan mengarahkan memakai `[CETAK ULANG]`. |
| Batal sebagian item melebihi qty tersisa | Validasi server menolak permintaan jika `qty_batal > (quantity - cancelled_quantity)`. |
| Internet/Midtrans gangguan saat pelanggan di kasir | Kasir membuat atau mengalihkan pesanan ke `manual_non_cash` (`Transfer`/`EDC`/`QRIS Statis`) sehingga nomor antrian dan pembukuan tetap jalan. |
| Koneksi Bluetooth ke printer 58mm terputus sementara | Layar kasir menampilkan modal pratinjau teks kertas dapur agar pesanan tetap bisa dicatat/dibaca manual sambil menghubungkan ulang printer. |

---

## 7. Ringkasan Model Data & Peta Rute Utama

### 7.1 Daftar 16 Entitas Inti Fase 1
1. `users` — Akun `owner` dan akun tunggal `cashier`.
2. `cashier_duty_logs` — Riwayat nama kasir jaga aktif & karyawan *backup*.
3. `dining_tables` — Data meja *dine-in* & titik *takeaway* kasir beserta `kode_unik`.
4. `menu_categories` — Kategori menu.
5. `menu_items` — Item menu harga tunggal (`harga`, `is_available`, `is_active`).
6. `orders` — Header transaksi, token publik, nomor antrian harian, status, total, total refund, `cashier_name_snapshot`, timestamp operasional.
7. `order_items` — Snapshot nama & harga menu saat transaksi, qty, `cancelled_quantity`, subtotal, catatan teks.
8. `payments` — Catatan pembayaran (`qris_midtrans`, `cash`, `manual_non_cash`), `fallback_channel`, tunai diterima/kembalian, referensi gateway.
9. `order_refunds` — Header pembatalan/refund (`full` / `partial`, `cash_drawer` / `owner_transfer`, alasan, status transfer owner, `cashier_name_snapshot`).
10. `order_refund_items` — Rincian item & jumlah yang dibatalkan pada setiap refund.
11. `daily_queue_counters` — Penghitung nomor antrian harian atomik per `queue_date`.
12. `cashier_closings` — Rekap 1 kali tutup kasir per tanggal operasional.
13. `expense_categories` — Kategori pengeluaran.
14. `expenses` — Catatan pengeluaran terpadu (`source`: `cashier_drawer` | `owner_direct`).
15. `order_audit_logs` — Jejak audit cetak ulang, pembatalan/refund, fallback non-tunai, dan aksi penting kasir.
16. `settings` — Pengaturan dinamis toko, ambang keterlambatan, batas kedaluwarsa, dan Midtrans.

### 7.2 Peta Grup Rute Utama
- **Publik Pelanggan:** `GET /order/meja/{kode}`, `GET /order/takeaway`, `POST /order/checkout`, `GET /pesanan/{token}`, `GET /pesanan/{token}/status`, `POST /pesanan/{token}/confirm-received`, `POST /pesanan/{token}/flag-delayed`.
- **Webhook:** `POST /webhooks/midtrans`.
- **Kasir (`/kasir/*` — role `cashier` atau `owner`):** Halaman utama antrian & tab konfirmasi, polling JSON antrian, update nama kasir jaga, pesanan manual, konfirmasi tunai/fallback, cetak RawBT / cetak ulang / slip koreksi / struk pelanggan, tandai sudah diantar, refund penuh/parsial, toggle menu habis, kas keluar laci, tutup kasir harian.
- **Owner (`/owner/*` — role `owner` saja):** Dashboard & laporan pemasukan/untung-rugi, konfirmasi refund transfer manual, kelola pengeluaran, ekspor CSV/Excel, log audit, CRUD kategori/menu/meja + unduh QR cetak, manajemen akun, dan pengaturan toko/Midtrans.

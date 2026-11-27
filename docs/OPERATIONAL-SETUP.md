# Panduan Setup & Operasional — Aplikasi Pemesanan & Kasir Warung Asfarzah

Panduan praktis untuk menyiapkan server, keamanan awal, pembayaran QRIS Midtrans, scheduler otomatis, printer thermal Bluetooth 58mm (RawBT), stiker QR meja, hingga SOP operasional harian (`10:00–22:00 WIB`).

---

## 1. Prasyarat & Instalasi Awal

### Kebutuhan Lingkungan
- **PHP 8.3+** dengan ekstensi standar Laravel aktif (`pdo_mysql`, `mbstring`, `openssl`, `ctype`, `json`, `tokenizer`, `xml`, `fileinfo`, dan `intl` direkomendasikan).
- **Composer 2.x**
- **Node.js 20+** & **npm**
- **MySQL 8.4** (mesin penyimpanan `InnoDB` wajib aktif untuk penguncian antrian atomik).

### Langkah Instalasi Server
1. Masuk ke direktori proyek dan pasang dependensi PHP:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
   *(Untuk pengujian lokal/staging, cukup `composer install`.)*

2. Salin konfigurasi contoh dan buat `APP_KEY`:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Pasang dependensi frontend dan bangun aset produksi Vite:
   ```bash
   npm ci && npm run build
   ```

4. Buat database MySQL kosong (mis. `aplikasi_asfarzah`), sesuaikan kredensial di `.env`, lalu jalankan migrasi & seeder awal:
   ```bash
   php artisan migrate --seed
   ```

5. Buat *symbolic link* penyimpanan publik agar foto menu dan foto bukti pengeluaran owner dapat diakses browser:
   ```bash
   php artisan storage:link
   ```

---

## 2. Konfigurasi `.env` Produksi & Keamanan Awal

### Parameter Penting `.env`
Pastikan nilai berikut terpasang sebelum warung beroperasi:

```dotenv
APP_NAME="Warung Asfarzah"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domain-warung-anda.id
APP_TIMEZONE=Asia/Jakarta

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=aplikasi_asfarzah
DB_USERNAME=user_mysql_anda
DB_PASSWORD=sandi_mysql_kuat

SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database

MIDTRANS_SERVER_KEY=
MIDTRANS_CLIENT_KEY=
MIDTRANS_IS_PRODUCTION=false
```

> **Catatan:**
> - **HTTPS sangat disarankan** (`APP_URL=https://...`) agar fitur salin kode QRIS/order di browser HP (`navigator.clipboard`) serta cookie sesi berjalan optimal.
> - **`APP_TIMEZONE=Asia/Jakarta`** wajib tetap WIB agar reset nomor antrian harian pukul `00:00 WIB`, stempel jam struk thermal, dan batas Tutup Kasir Harian akurat.

### Akun Default Seeder & Wajib Ganti Kata Sandi
Seeder awal (`DatabaseSeeder`) membuat dua akun staf aktif:

| Peran | Email | Kata Sandi Awal |
|---|---|---|
| **Owner** | `owner@asfarzah.local` | `password` |
| **Kasir** | `kasir@asfarzah.local` | `password` |

**Wajib dilakukan saat pertama kali login:**
1. Login sebagai **Owner** di `/login`.
2. Buka menu **`/owner/accounts`**.
3. Ubah kata sandi akun **Owner** dan **Kasir** (minimal 8 karakter) menggunakan kata sandi produksi yang kuat sebelum sistem dipakai pelanggan.

---

## 3. Konfigurasi Midtrans QRIS Otomatis & SOP Gangguan

### Pengaturan Kredensial di Panel Owner
1. Masuk ke **`/owner/settings`**.
2. Pada bagian identitas & timer:
   - Pastikan **Nama Warung / Toko** (`store_name`) dan **Footer Struk** (`receipt_footer`) sudah sesuai.
   - Atur batas kedaluwarsa pesanan belum dibayar (`unpaid_expiry_minutes`, bawaan `15` menit) serta ambang peringatan keterlambatan antrian (`warning_yellow_minutes = 15` menit, `warning_red_minutes = 25` menit).
3. Pada bagian Midtrans:
   - Pilih mode **Sandbox** (untuk uji coba) atau **Production** (untuk menerima pembayaran QRIS asli).
   - Masukkan **Server Key** dan **Client Key** dari Midtrans Merchant Portal, lalu klik **Simpan**.
   - Kunci Midtrans disimpan terenkripsi di database dan tidak pernah dikirim utuh ke browser pelanggan.

### Daftarkan Webhook di Midtrans Dashboard
Agar status pesanan otomatis berubah menjadi **DIBAYAR** dan nomor antrian `#001, #002, ...` langsung terbit setelah pelanggan membayar QRIS:
1. Login ke **Midtrans Merchant Portal (MAP)**.
2. Buka **Settings → Payment → Notification URL**.
3. Daftarkan alamat berikut:
   ```text
   https://<domain-anda>/webhooks/midtrans
   ```
4. Endpoint `/webhooks/midtrans` sudah dikecualikan dari CSRF dan memverifikasi tanda tangan SHA-512 dari Midtrans secara otomatis serta bersifat idempoten (webhook ulang tidak menerbitkan antrian ganda).

### SOP Darurat Gangguan Jaringan / Midtrans
Jika layanan QRIS otomatis Midtrans sedang lambat, gagal membuat QR, atau pelanggan gagal bayar otomatis namun sudah membayar melalui kanal lain:
1. Buka dashboard kasir **`/kasir`** → tab **Menunggu Bayar** → kolom **Menunggu QRIS** (atau klik **Lihat QRIS** untuk membuka modal **Kode QRIS Pesanan**).
2. Pastikan dana pelanggan sudah masuk ke rekening/EDC/QRIS statis warung.
3. Klik **Alihkan ke Non-Tunai Cadangan**.
4. Pilih kanal cadangan (`Transfer BCA`, `EDC`, `QRIS Statis`, atau ketik kanal khusus), lalu klik **Konfirmasi Non-Tunai Cadangan**.
5. Sistem langsung menerbitkan nomor antrian ke dapur, mencatat jejak audit `fallback_non_cash_confirmed`, dan mengelompokkan pemasukan ke metode **Non-Tunai Cadangan** (terpisah dari uang tunai laci).

---

## 4. Aktivasi Cron Scheduler Laravel (`orders:expire-unpaid`)

Perintah `orders:expire-unpaid` terdaftar berjalan tiap menit di `routes/console.php` untuk menandai pesanan `MENUNGGU_BAYAR` atau `MENUNGGU_TUNAI` yang melewati batas waktu sebagai **KEDALUWARSA** (tanpa menerbitkan nomor antrian).

### Server Linux (Produksi)
Tambahkan satu baris crontab (`crontab -e`):
```cron
* * * * * cd /path/to/aplikasi-asfarzah && php artisan schedule:run >> /dev/null 2>&1
```

### Alternatif Windows Task Scheduler (Pengujian Lokal / Laragon)
1. Buka **Task Scheduler** → **Create Task**.
2. Pada tab **Triggers**, buat jadwal berulang setiap **1 minute**.
3. Pada tab **Actions**, pilih **Start a program**:
   - **Program/script:** `C:\laragon\bin\php\php-8.3.x\php.exe` *(sesuaikan path PHP Anda)*
   - **Add arguments:** `artisan schedule:run`
   - **Start in:** `D:\aplikasi-asfarzah`

### Verifikasi Scheduler
Jalankan perintah berikut untuk memastikan jadwal terbaca aktif:
```bash
php artisan schedule:list
```
Untuk uji langsung pembersihan pesanan kedaluwarsa secara manual:
```bash
php artisan orders:expire-unpaid
```

---

## 5. Instalasi & Pairing Printer Thermal 58mm Bluetooth + RawBT (Tablet Android)

Aplikasi mengirim payload ESC/POS 7-bit ASCII selebar **32 karakter (58mm)** melalui deep-link `rawbt:base64,...`.

### Langkah Pairing & Pengaturan RawBT
1. **Pairing Bluetooth:**
   - Nyalakan printer thermal 58mm.
   - Di tablet Android kasir, buka **Setelan → Bluetooth**, pindai dan pasangkan printer (PIN bawaan umumnya `0000` atau `1234`).
2. **Konfigurasi RawBT Print Service:**
   - Pasang **RawBT Print Service** dari Google Play Store dan buka aplikasinya.
   - Masuk ke **Settings → Connection → Bluetooth** lalu pilih perangkat printer 58mm yang sudah terpasang.
   - Atur **Paper Width** ke **58mm** dan **Characters per line / Columns** ke **32**.
   - Biarkan encoding/profil ESC/POS pada standar **Default / ASCII** (pemotong kertas `GS V A 0` dikirim otomatis oleh sistem).
   - Di **Setelan Android → Aplikasi → RawBT → Baterai**, pilih **Tidak dibatasi (Unrestricted)** dan aktifkan izin cetak otomatis tanpa popup konfirmasi di dalam RawBT agar satu ketukan di `/kasir` langsung mencetak.

### Uji Cetak & Fallback Pratinjau Slip
1. Login ke **`/kasir`** di tablet Android, isi **Nama Kasir Jaga**.
2. Pada pesanan berstatus `DIBAYAR`, tekan **Cetak ke Dapur** (atau tekan **Struk** untuk melihat struk pelanggan).
3. Jika Bluetooth printer mendadak terputus atau RawBT tidak terbuka, buka **Pratinjau Slip** (dari banner konfirmasi atau tombol **Struk**), lalu tekan **Salin Teks** atau **Kirim ke RawBT** ulang setelah printer tersambung kembali.

---

## 6. Cetak Stiker QR Meja & Poster QR Takeaway Kasir

1. Login sebagai Owner dan buka **`/owner/tables`**.
2. Tambah meja makan di tempat baru lewat tombol **+ Tambah Meja Baru** (misal `Meja 01` → slug `meja-01`, URL `/order/meja/meja-01`).
   - Lokasi **`Kasir - Bungkus`** (`/order/takeaway`) sudah tersedia bawaan untuk pesanan bawa pulang.
3. Klik **Cetak Semua Stiker QR** (membuka halaman cetak A4 **`/owner/tables/qr-sheet`**), atau cetak satu meja tertentu lewat tautan `/owner/tables/qr-sheet?table=<ID>`.
4. Gunakan dialog cetak browser (`Ctrl+P` / cetak PDF), cetak pada kertas stiker/art carton, lalu tempel stiker QR di setiap meja dan pasang poster/standee **QR Bungkus** di meja kasir.

---

## 7. SOP Operasional Harian (`10:00–22:00 WIB`)

1. **Buka Shift Pagi (`10:00`):**
   - Kasir login di `/kasir`, lalu klik **Isi Nama Kasir Jaga** (misal `"Rina"`). Tombol transaksi dan cetak terkunci bila Nama Kasir Jaga belum diisi.
2. **Pergantian Shift Tanpa Logout:**
   - Saat petugas berganti (misal `"Rina"` → `"Sari"`), klik **Ganti Nama** di header `/kasir`. Akun kasir tetap login tanpa memutus sesi tablet; shift lama otomatis ditutup dan dicatat di log audit.
3. **Alur Pesanan & Antrian Dapur:**
   - Pesanan pelanggan masuk setelah scan QR meja (`/order/meja/...`) atau Takeaway (`/order/takeaway`).
   - **Tunai:** Pelanggan membawa kode tagihan; kasir memilih pesanan di tab **Menunggu Bayar → Menunggu Tunai**, memasukkan uang diterima, cek kembalian, lalu klik **Konfirmasi Lunas**.
   - **QRIS Otomatis:** Berubah otomatis menjadi `DIBAYAR` saat webhook Midtrans masuk.
   - **Pesanan Manual:** Untuk pelanggan yang memesan langsung di meja kasir, klik **Pesanan Manual** di header `/kasir`.
   - **Cetak Dapur & Anti-Duplikat:** Klik **Cetak ke Dapur** pada kolom **Siap Cetak / Baru Lunas** (`DIBAYAR` → `DICETAK_DAPUR`). Cetak awal terkunci otomatis (`409 Conflict`) agar dapur tidak masak ganda; gunakan **Cetak Ulang** hanya jika slip hilang/rusak (tercatat di audit).
   - **Alarm Terlambat & Pengantaran:** Awasi indikator waktu (`Kuning ≥ 15 menit`, `Merah ≥ 25 menit`, serta lencana merah **Pelanggan lapor belum datang**). Setelah diantar ke pelanggan, klik **Sudah Diantar** (`SELESAI_DIANTAR`).
4. **Menu Habis 1-Klik:**
   - Bila bahan menu habis di tengah hari, klik **Menu Habis** di header `/kasir` untuk menonaktifkan ketersediaan item secara instan di halaman menu pelanggan.
5. **Pembatalan / Refund & Slip Koreksi Dapur:**
   - Klik **Batalkan / Refund** pada pesanan lunas/dimasak/selesai, pilih item dan porsi batal, isi alasan, lalu pilih metode:
     - **Tunai dari Laci Kasir (`cash_drawer`):** langsung mengurangi estimasi uang fisik laci saat tutup kasir.
     - **Transfer Manual oleh Owner (`owner_transfer`):** masuk ke antrian **`/owner/refunds`** agar Owner memproses transfer dan menandai lunas.
   - Jika pesanan sudah berstatus `DICETAK_DAPUR`, cetak **Slip Koreksi Dapur** (`[KOREKSI / BATAL ITEM]`) agar dapur menghentikan item yang dibatalkan.
6. **Kas Keluar Laci:**
   - Pengeluaran tunai mendadak yang diambil dari laci kasir (es batu, plastik, dll.) wajib dicatat di **`/kasir/expenses`** (`Kas Keluar Laci`) agar saldo laci tetap cocok dan tercatat di pengeluaran terpadu tanpa duplikasi.
7. **Tutup Kasir Harian (`22:00`, Maksimal 1x/Hari):**
   - Buka **`/kasir/closing`**, masukkan **Modal Awal Laci** (jika ada) dan **Uang Fisik di Laci** hasil hitung aktual.
   - Verifikasi rumus `Tunai Seharusnya = Modal Awal + Penjualan Tunai - Refund Laci - Kas Keluar Laci`, isi catatan bila ada selisih, lalu simpan tutup kasir.
8. **Pembukuan, Audit & Ekspor CSV Owner:**
   - Owner mencatat biaya langsung (listrik, belanja besar, gaji) di **`/owner/expenses`**.
   - Pantau omzet bersih, pengeluaran terpadu, estimasi laba-rugi, performa waktu antar, dan rekap tutup kasir di **`/owner/dashboard`**.
   - Periksa riwayat aktivitas staf di **`/owner/audit-logs`** dan unduh laporan **CSV Pemasukan**, **CSV Pengeluaran**, **CSV Refund**, serta **CSV Tutup Kasir** langsung dari header `/owner/dashboard`.

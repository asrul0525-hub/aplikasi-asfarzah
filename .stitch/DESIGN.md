# Design System & UI/UX Blueprint — Aplikasi Asfarzah

- **Versi:** 1.0 (Fase 1 / MVP)
- **Arah Visual:** *Warm Culinary — Operate Mode* (Terang Hangat, Fokus Operasional Cepat)
- **Dokumen Rujukan:** [brainstrom.md](file:///d:/aplikasi-asfarzah/brainstrom.md), [PRD.md](file:///d:/aplikasi-asfarzah/PRD.md), [TASK-LIST.md](file:///d:/aplikasi-asfarzah/TASK-LIST.md)

---

## 1. Arah Desain & Karakter Visual (*Warm Culinary — Operate Mode*)

Aplikasi Asfarzah melayani tiga suasana penggunaan sekaligus: pelanggan di meja yang memesan cepat dari HP, kasir di tablet Android selama jam operasional **10:00 – 22:00** yang harus memproses antrian tanpa salah tekan saat jam ramai, serta Owner yang memeriksa pembukuan harian dengan tenang.

### 1.1 Prinsip Visual & Operasional
1. **Latar Terang Hangat Bebas Silau:** Menggunakan kanvas krem hangat (`#FAF7F2`) dengan permukaan putih bersih (`#FFFFFF`) agar nyaman dipandang dari siang hingga malam, foto makanan terlihat menggugah selera, dan badge status keterlambatan menonjol seketika.
2. **Kecepatan Pindai (*Scanability*) di Atas Dekorasi:** Pada layar kasir dan pelanggan, informasi paling menentukan — **Nomor Antrian**, **Lokasi Meja/Takeaway**, **Timer Keterlambatan**, dan **Total Bayar** — langsung terbaca dalam kurang dari 1 detik.
3. **Konsistensi Antar-Layar:** Tombol primer, pill status, kontrol input, dan tata bahasa tombol selalu seragam antara layar Pelanggan, Kasir, dan Owner (satu kosa kata komponen).
4. **Aturan Kebersihan Antarmuka (*Craft Floor*):**
   - **Ikonografi seragam:** Gunakan **Lucide Icons** dengan ketebalan garis seragam `1.75px` — dilarang memakai emoji atau simbol teks sebagai ikon antarmuka.
   - **Tanpa dekorasi menipu:** Tidak ada teks gradien, tidak ada *eyebrow/kicker* di atas judul halaman, tidak ada nomor seksi dekoratif, tidak ada kartu bersarang (*nested card*), dan tidak ada garis aksen satu sisi (*left-border stripe*) pada kotak membulat — penekanan status menggunakan border penuh 1px, tint latar semantik, atau ikon/badge di depan teks.

---

## 2. Design Tokens

### 2.1 Palet Warna (Terverifikasi Kontras WCAG AA >= 4.5:1)

| Kategori | Token | Nilai Hex | Kontras & Pemakaian Utama |
|---|---|---|---|
| **Surfaces** | `canvas` | `#FAF7F2` | Latar utama seluruh halaman (krem hangat) |
| | `surface` | `#FFFFFF` | Kartu menu, kartu antrian, tabel, modal |
| | `surface-subtle` | `#F2ECE2` | Sidebar Owner, top bar kasir, area ringkasan/table header |
| | `border` | `#E5DDD0` | Garis pemisah & border kartu standar (`1px solid`) |
| | `border-strong` | `#CFC3B1` | Border input aktif/hover & pemisah utama |
| **Ink (Teks)** | `ink-primary` | `#1F1A17` | Judul, nama menu, angka uang, nomor antrian (kontras > 14:1 di putih/krem) |
| | `ink-secondary` | `#5C5147` | Label pendukung, catatan item, deskripsi |
| | `ink-muted` | `#6E6256` | Timestamp sekunder, placeholder input, teks bantuan (tetap lolos AA di `#FFFFFF`/`#FAF7F2`) |
| **Brand** | `brand-primary` | `#BA421D` | Aksi utama (Checkout, Konfirmasi Lunas, Cetak ke Dapur, Simpan) — teks `#FFFFFF` (>= 5.3:1) |
| | `brand-primary-hover` | `#9E3515` | Hover/pressed tombol utama |
| | `brand-primary-soft` | `#FBEAE4` | Highlight kategori aktif, banner informasi lembut (teks `#8C2D11`) |
| | `brand-amber` | `#D97706` | Aksen pendukung hangat (tint `#FEF3C7`, teks `#92400E`) |
| **Semantik: Sukses / Tunai** | `success-text` | `#166534` | Teks status Selesai Diantar, Tunai, Menu Tersedia, Selisih Laci `Rp 0` |
| | `success-tint` | `#DCFCE7` | Latar pill status sukses & metode Tunai |
| | `success-solid` | `#15803D` | Tombol *"Sudah Diantar"* & *"Konfirmasi Lunas"* (teks putih) |
| **Semantik: Peringatan** | `warning-text` | `#92400E` | Teks timer kuning (`>= 15 mnt`), Menunggu Bayar, Refund `Pending` |
| | `warning-tint` | `#FEF3C7` | Latar kartu/pill peringatan kuning |
| | `warning-border` | `#F59E0B` | Border kartu antrian memasuki peringatan kuning |
| **Semantik: Kritis / Batal** | `danger-text` | `#991B1B` | Teks timer merah (`>= 25 mnt`), *"Belum Datang"*, Habis, Batal/Refund, Selisih Minus |
| | `danger-tint` | `#FEE2E2` | Latar peringatan kritis & badge Habis |
| | `danger-solid` | `#DC2626` | Tombol Batalkan/Refund & banner alarm terlambat |
| **Semantik: Info / QRIS** | `info-text` | `#1E40AF` | Teks status Sedang Dimasak (`DICETAK_DAPUR`) & metode **QRIS Midtrans** |
| | `info-tint` | `#DBEAFE` | Latar pill status dapur & badge QRIS Midtrans |
| **Semantik: Cadangan** | `fallback-text` | `#0F766E` | Teks metode **Non-Tunai Cadangan** (`manual_non_cash`) |
| | `fallback-tint` | `#CCFBF1` | Latar badge Non-Tunai Cadangan |

### 2.2 Tipografi (Fixed Rem Scale + Tabular Numerals)
- **Font Utama (`--font-sans`):** `Plus Jakarta Sans` (weights `400`, `500`, `600`, `700`, `800`). Satu keluarga huruf untuk seluruh UI, judul, tombol, label, dan angka agar konsisten dan cepat terbaca.
- **Font Monospace (`--font-mono`):** `JetBrains Mono` — **hanya** untuk nomor antrian (`#014`), kode pesanan singkat (`TUNAI-14`), dan pratinjau struk thermal 58mm (lebar 32 karakter).
- **Wajib `font-variant-numeric: tabular-nums`:** Pada seluruh nominal Rupiah, hitungan mundur QRIS, timer menit antrian, jam masuk, dan angka tabel pembukuan.

| Peran Teks | Ukuran (`rem` / `px`) | Weight | Line Height | Pemakaian |
|---|---|---|---|---|
| **Queue Hero** | `2.25rem` / `36px` | `800` | `1.1` | Nomor antrian besar di Status Pelanggan (`#014`) & kartu utama kasir |
| **H1 (Page Title)** | `1.5rem` / `24px` | `700` | `1.25` | Judul layar Owner/Kasir, nama lokasi (`MEJA 04`) |
| **H2 (Section Title)** | `1.125rem` / `18px` | `700` | `1.3` | Judul kolom antrian, judul modal, ringkasan panel |
| **H3 / Card Title** | `0.9375rem` / `15px` | `600` | `1.35` | Nama menu, judul KPI pembukuan, header grup |
| **Body & Control** | `0.875rem` / `14px` | `400 / 600` | `1.5` | Teks isi, tombol, input form, baris tabel (prosa maks `65–75ch`) |
| **Caption / Meta** | `0.75rem` / `12px` | `500` | `1.4` | Jam lunas, badge status, keterangan bantu |

### 2.3 Spasi, Target Sentuh, Radius, Elevasi, & Motion
- **Grid Spasi (kelipatan 4px):** `4px`, `8px`, `12px`, `16px`, `20px`, `24px`, `32px`. Lebih renggang di atas judul daripada di bawahnya.
- **Target Sentuh Minimal:**
  - **HP Pelanggan:** minimal `44 × 44 px` untuk tombol `+ / -`, kategori, dan CTA keranjang.
  - **Tablet Kasir:** minimal `48 × 48 px` (disarankan tinggi `48–52 px` untuk tombol aksi utama seperti *Cetak ke Dapur*, *Sudah Diantar*, *Konfirmasi Lunas*) agar tidak salah pencet saat jam ramai.
- **Radius Sudut:**
  - `8px` (`rounded-lg`): Tombol aksi, field input, filter tanggal.
  - `12px` (`rounded-xl`): Kartu menu, kartu antrian, panel ringkasan, modal.
  - `9999px` (`rounded-full`): Pill status pesanan, chip kategori, pill timer keterlambatan, pill metode bayar.
- **Elevasi & Bayangan:**
  - Default seluruh kartu bersifat datar dengan border `1px solid #E5DDD0` tanpa bayangan berat.
  - Bayangan lembut hangat (`0 8px 24px -4px rgba(31, 26, 23, 0.10)`) hanya dipakai pada elemen mengambang (**Floating Cart Bar** di HP pelanggan dan **Modal/Drawer**).
- **Motion (Gerak Terkendali):**
  - Durasi `150–200ms cubic-bezier(0.16, 1, 0.3, 1)` hanya untuk perubahan status, buka/tutup modal, dan sorotan antrian baru yang masuk saat polling (tanpa animasi masuk berulang di setiap elemen).

---

## 3. Spesifikasi Komponen Inti & States

Seluruh komponen interaktif wajib mendukung **8 state standar**: `default`, `hover`, `focus` (ring `2px solid #BA421D` dengan offset `2px`), `active`, `disabled` (opasitas `0.48`, kursor `not-allowed`), `loading` (skeleton atau label progres jelas), `error` (border `#DC2626` + pesan perbaikan di bawah kontrol), dan `empty` (pesan informatif + langkah lanjutan).

### 3.1 Tombol Aksi
- **Primary (`#BA421D`):** Untuk alur utama (*Pesan & Bayar*, *Konfirmasi Lunas*, *Cetak ke Dapur*, *Simpan*).
- **Success Solid (`#15803D`):** Khusus aksi penyelesaian pengantaran (*Sudah Diantar*) dan konfirmasi tunai masuk.
- **Secondary (`#FFFFFF` + border `#CFC3B1`):** Untuk aksi pendamping (*Cetak Ulang*, *Struk Pelanggan*, *Ekspor CSV*, *Tutup*).
- **Danger (`#DC2626` atau tint `#FEE2E2` teks `#991B1B`):** Khusus aksi berisiko (*Batalkan / Refund*, *Tandai Habis*).
- **Ghost (`transparent` hover `#F2ECE2`):** Untuk tombol edit ringan, tutup modal, dan navigasi sekunder.

### 3.2 Pill Status Pesanan, Timer, & Metode Bayar
- **Status Pesanan:**
  - `MENUNGGU_BAYAR` / `MENUNGGU_TUNAI` → Latar `#FEF3C7`, teks `#92400E`
  - `DIBAYAR` (Siap Cetak) → Latar `#FBEAE4`, teks `#8C2D11`, border `#BA421D`
  - `DICETAK_DAPUR` (Sedang Dimasak) → Latar `#DBEAFE`, teks `#1E40AF`
  - `SELESAI_DIANTAR` → Latar `#DCFCE7`, teks `#166534`
  - `DIBATALKAN` / `KEDALUWARSA` → Latar `#FEE2E2`, teks `#991B1B`
- **Timer Keterlambatan (di kartu kasir):**
  - `< 15 menit` → Pill `#F2ECE2`, teks `#5C5147`
  - `>= 15 menit` → Pill `#FEF3C7`, teks `#92400E`, border kartu `#F59E0B`
  - `>= 25 menit` atau flag *"Pesanan Belum Datang"* → Pill `#DC2626` teks putih, border kartu `#DC2626`
- **Metode Bayar & Sumber Pengeluaran:**
  - `Tunai` → `#DCFCE7` / `#166534`
  - `QRIS Midtrans` → `#DBEAFE` / `#1E40AF`
  - `Non-Tunai Cadangan` → `#CCFBF1` / `#0F766E`
  - Sumber Pengeluaran: `Laci Kasir` (`#FEF3C7` / `#92400E`) vs `Langsung Owner` (`#F2ECE2` / `#5C5147`)

### 3.3 Komponen Khusus Operasional
1. **Kartu Menu Pelanggan:** Foto rasio `1:1` (radius `8px`, placeholder hangat jika tanpa foto), nama menu, harga tunggal tebal (`tabular-nums`), deskripsi singkat maks 2 baris, tombol `+ Tambah` (atau stepper `- 1 +` dan tautan `+ Catatan` saat sudah di keranjang). Jika `is_available = false`: foto agak redup, pill merah **Habis**, kontrol tambah terkunci.
2. **Banner Kasir Jaga Aktif (Top Bar Tablet Kasir):** Menampilkan label *"Kasir Jaga:"*, nama petugas aktif (mis. **Rina**), tombol **`[Ganti Nama]`** yang membuka input cepat tanpa logout, serta indikator suara notifikasi (`Aktif` / `Bisukan`). Jika belum ada nama jaga saat mulai, banner menyorot ajakan isi nama sebelum konfirmasi pesanan dibuka.
3. **Pratinjau Kertas Thermal 58mm (32 Karakter — `JetBrains Mono`):** Digunakan sebagai modal cadangan di layar kasir bila koneksi printer terputus serta referensi visual untuk `ThermalReceiptFormatter`:

```text
================================
        ANTRIAN  #014
           MEJA 04
================================
Tgl : 26/11/2026  Jam : 12:14
Nama: Andi
--------------------------------
2x Nasi Goreng Spesial
   * tidak pedas
1x Es Teh Manis
   * es sedikit
--------------------------------
Dikonfirmasi: Rina (QRIS)
================================
```
*(Untuk cetak ulang baris paling atas ditambah `[CETAK ULANG]`; untuk batal sebagian item setelah dicetak memakai header `[KOREKSI / BATAL ITEM]` berisi daftar item dan qty yang dibatalkan; struk pelanggan memakai lebar 32 karakter yang sama dengan rincian harga, total bersih, metode bayar, dan footer toko).*

---

## 4. Arsitektur Halaman & Blueprint 11 Frame Figma (4 Halaman)

Seluruh rancangan UI/UX dibagi ke dalam **4 halaman Figma** dengan total **11 frame terstruktur** yang siap digambar menggunakan `figma-mcp-go`:

### Page 1 — `01 — Design System & Components`
- **Frame `DS1 — Fondasi & Komponen Inti` (1440 × 1200):**
  - Swatch palet warna (Surfaces, Ink, Brand, Semantik 5 status + 3 metode bayar).
  - Skala tipografi `Plus Jakarta Sans` + `JetBrains Mono` lengkap dengan contoh angka `tabular-nums`.
  - Galeri komponen: Tombol (4 varian × state), Badge Status & Timer, Kartu Menu (Normal, Terpilih + Catatan, Habis), Banner Kasir Jaga, dan Pratinjau Struk 58mm (Dapur, `[CETAK ULANG]`, `[KOREKSI / BATAL ITEM]`, Struk Pelanggan).

### Page 2 — `02 — Pelanggan (Mobile 390×844)`
1. **Frame `C1 — Katalog Menu QR`:**
   - **Header lengket:** Nama warung/restoran + pill lokasi terkunci (`MEJA 04` atau `BUNGKUS — KASIR`) + kolom cari menu.
   - **Tab kategori horizontal:** *Semua*, *Makanan*, *Minuman*, *Camilan* (klik langsung gulir/filter).
   - **Daftar menu:** Kartu menu harga tunggal vertikal, dengan 1 contoh item bertanda **Habis** (terkunci) dan 1 item aktif dengan stepper qty + ringkasan catatan teks (`"tidak pedas"`).
   - **Floating Cart Bar (bawah):** Menampilkan `"3 Item · Rp 55.000"` dan tombol penuh `"Lanjut Bayar"`.
2. **Frame `C2 — Checkout & Pembayaran`:**
   - **Ringkasan pesanan:** Daftar item + catatan per item + tombol ubah kembali ke menu, nama pelanggan opsional (dengan catatan *"Disarankan untuk pesanan Bungkus"*), total bersih tanpa baris diskon/pajak.
   - **Pemilih Metode Bayar (2 kartu pilihan jelas):** **QRIS Otomatis** (instan, langsung antri) dan **Bayar Tunai di Kasir**.
   - **Panel Pembayaran Aktif:** Menampilkan kartu kode QRIS dinamis Midtrans + nominal pasti + hitung mundur `14:52` (atau panel kode tagihan `TUNAI-14` untuk ditunjukkan ke kasir jika memilih Tunai).
3. **Frame `C3 — Status Antrian (/pesanan/{token})`:**
   - **Kartu Nomor Antrian Utama:** Angka besar `#014` (`36px` JetBrains Mono), lokasi `MEJA 04`, pill status terkini (`Sedang Diproses Dapur`), dan jam lunas.
   - **Stepper 3 Langkah:** *Pembayaran Lunas* → *Diproses Dapur* → *Sudah Diantar*.
   - **Rincian Item:** Menampilkan item aktif beserta penanda jelas jika ada item yang dibatalkan/di-refund sebagian.
   - **Aksi Pelengkap Pelanggan:** Tombol *"Pesanan Sudah Diterima"* (sekunder) dan tombol *"Pesanan Belum Datang"* (muncul/aktif setelah `>= 15 menit` sejak lunas).

### Page 3 — `03 — Kasir (Tablet 1280×800)`
1. **Frame `K1 — Layar Utama Antrian Aktif`:**
   - **Top Bar (`64px`):** Logo/Nama Toko, Banner **Kasir Jaga: Rina `[Ganti]`**, Indikator Audio Notifikasi (`Nyala`), dan 4 tombol cepat berukuran nyaman: **`+ Pesanan Manual`**, **`Kas Keluar Laci`**, **`Menu Habis`**, **`Tutup Kasir`**.
   - **Sub-Navigasi Tab Status:** `Antrian Aktif (5)` · `Menunggu Tunai (2)` · `Selesai Hari Ini (28)`.
   - **Grid 2 Kolom Kerja Antrian Aktif (terurut terlama di paling atas):**
     - **Kolom Kiri — Siap Cetak (`DIBAYAR`):** Kartu pesanan dengan nomor antrian `#016`, lokasi besar `MEJA 02`, badge metode bayar (`QRIS` / `Tunai`), daftar item + catatan, timer (`01 mnt`), dan tombol besar **`Cetak ke Dapur`**.
     - **Kolom Kanan — Sedang Diproses (`DICETAK_DAPUR`):** Kartu pesanan `#014` dengan timer kuning (`17 mnt`), kartu `#012` dengan timer merah (`26 mnt` + lencana *"Pelanggan lapor belum datang"*), tombol utama **`Sudah Diantar`** (`#15803D`), serta menu opsi sekunder (`Cetak Ulang`, `Struk`, `Batalkan / Refund`).
2. **Frame `K2 — Konfirmasi Tunai & Modal Pesanan Manual`:**
   - Menunjukkan tab **Menunggu Tunai** (`TUNAI-18`, total `Rp 45.000`, input uang diterima `Rp 50.000`, kembalian otomatis `Rp 5.000`, tombol `Konfirmasi Lunas` + opsi darurat `Alihkan ke Non-Tunai Cadangan`).
   - Di sebelahnya: desain **Modal Pesanan Manual Kasir** (pilih Meja / Takeaway, grid menu harga tunggal cepat klik, pilih 3 metode bayar: **Tunai**, **QRIS Midtrans di Layar Tablet**, dan **Non-Tunai Cadangan** dengan kolom kanal `Transfer/EDC/QRIS Statis`).
3. **Frame `K3 — Modal Pembatalan & Refund (Penuh / Parsial)`:**
   - Memilih item & stepper jumlah yang dibatalkan (`1 dari 2` untuk batal parsial, atau tombol `Pilih Semua / Batal Penuh`).
   - Kolom alasan wajib (mis. *"Stok nasi goreng habis"*).
   - Pilihan metode pengembalian dana: **Tunai dari Laci Kasir** (menampilkan catatan *"Otomatis mengurangi saldo laci"*) vs **Transfer Manual oleh Owner** (*"Masuk antrian transfer Owner"*).
   - Tampilan hasil konfirmasi: langsung memunculkan tombol cetak slip `[KOREKSI / BATAL ITEM]` bila pesanan sudah sempat dicetak ke dapur.
4. **Frame `K4 — Kas Keluar Laci & Tutup Kasir Harian`:**
   - **Sisi Kiri — Kas Keluar Laci:** Form ringkas (Kategori, Nominal, Keterangan, Otomatis tercatat atas nama kasir jaga *Rina*) + tabel riwayat kas keluar hari ini saja (tanpa akses laporan Owner).
   - **Sisi Kanan — Tutup Kasir Harian:** Ringkasan 3 metode masuk (`Tunai`, `QRIS Midtrans`, `Non-Tunai Cadangan`), pengurang laci (`Refund Tunai Laci` & `Kas Keluar Laci`), baris kalkulasi **`Tunai Seharusnya = Modal Awal + Penjualan Tunai - Refund Laci - Kas Keluar`**, input **Uang Fisik Dihitung**, selisih otomatis (warna hijau bila `Rp 0`, merah bila minus), dan tombol **`Simpan Tutup Kasir`**.

### Page 4 — `04 — Owner (Desktop 1440×900)`
1. **Frame `O1 — Dashboard Pembukuan & Arus Kas`:**
   - **Sidebar Kiri (`240px`, latar `#F2ECE2`):** Navigasi (*Dashboard & Laporan*, *Pengeluaran*, *Refund Transfer*, *Menu & Kategori*, *Meja & QR Code*, *Log Audit*, *Akun & Pengaturan*).
   - **Area Utama:** Filter tanggal cepat (*Hari Ini*, *7 Hari*, *Bulan Ini*, *Rentang Custom*) + tombol **`Ekspor CSV`**.
   - **Ringkasan Keuangan (2 baris terstruktur rapi):** Omzet Kotor, Total Refund, **Omzet Bersih**, Total Pengeluaran, **Estimasi Untung-Rugi (Arus Kas)**, serta Metrik Pelayanan (**Rata-rata Waktu Antar** & jumlah pesanan terlambat).
   - **Panel Bawah:** Rincian pemasukan per metode (**Tunai**, **QRIS Midtrans**, **Non-Tunai Cadangan**), grafik batang harian pemasukan vs pengeluaran, dan daftar **Menu Terlaris**.
2. **Frame `O2 — Pengeluaran Terpadu & Refund Transfer Owner`:**
   - **Panel Atas — Antrian Refund Transfer Manual:** Daftar pembatalan bertipe `owner_transfer` (No. Order, Nama Pelanggan, Alasan, Nominal, Kasir Jaga, Status `Menunggu Transfer` / `Sudah Ditransfer`) dengan tombol **`Tandai Sudah Ditransfer`**.
   - **Panel Bawah — Pengeluaran Terpadu (Bebas Duplikasi):** Filter sumber (*Semua*, *Laci Kasir*, *Langsung Owner*), tombol **`+ Catat Pengeluaran Owner`** (dengan unggah foto nota opsional), dan tabel pengeluaran ber-badge sumber (`Laci Kasir · Rina` vs `Langsung Owner`).
3. **Frame `O3 — Master Menu, Lembar Cetak QR, & Log Audit`:**
   - Menunjukkan tampilan terstruktur manajemen Owner:
     - **Panel Kiri:** Daftar Menu harga tunggal (CRUD kategori/menu, harga, status aktif/habis) & Pratinjau **Kartu Stiker QR Siap Cetak** (QR Meja 01–N + 1 Poster QR khusus *Bungkus / Takeaway* untuk meja kasir).
     - **Panel Kanan:** **Log Audit & Pergantian Kasir Jaga** (linimasa gabungan pergantian kasir jaga *Rina → Sari*, cetak ulang dapur, pembatalan/refund beserta alasan, dan pengalihan metode cadangan).

---

## 5. Panduan Pemetaan Token ke Tailwind CSS (Untuk Implementasi Task 1–10)

Saat tahap implementasi dimulai nanti, seluruh token warna dan tipografi di atas langsung dipetakan ke `resources/css/app.css` agar konsisten di seluruh komponen React:

```css
@import "tailwindcss";

@theme {
  --font-sans: "Plus Jakarta Sans", ui-sans-serif, system-ui, sans-serif;
  --font-mono: "JetBrains Mono", ui-monospace, monospace;

  --color-canvas: #FAF7F2;
  --color-surface: #FFFFFF;
  --color-surface-subtle: #F2ECE2;
  --color-border: #E5DDD0;
  --color-border-strong: #CFC3B1;

  --color-ink: #1F1A17;
  --color-ink-secondary: #5C5147;
  --color-ink-muted: #6E6256;

  --color-brand: #BA421D;
  --color-brand-hover: #9E3515;
  --color-brand-soft: #FBEAE4;
  --color-brand-soft-text: #8C2D11;

  --color-success: #15803D;
  --color-success-tint: #DCFCE7;
  --color-success-text: #166534;

  --color-warning-border: #F59E0B;
  --color-warning-tint: #FEF3C7;
  --color-warning-text: #92400E;

  --color-danger: #DC2626;
  --color-danger-tint: #FEE2E2;
  --color-danger-text: #991B1B;

  --color-info-tint: #DBEAFE;
  --color-info-text: #1E40AF;

  --color-fallback-tint: #CCFBF1;
  --color-fallback-text: #0F766E;
}

@layer base {
  body {
    background-color: var(--color-canvas);
    color: var(--color-ink);
    font-family: var(--font-sans);
  }

  ::selection {
    background-color: var(--color-brand-soft);
    color: var(--color-brand-soft-text);
  }

  .tabular-nums {
    font-variant-numeric: tabular-nums;
  }
}
```

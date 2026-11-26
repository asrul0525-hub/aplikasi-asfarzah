# Dokumen Desain & Brainstorming — Aplikasi Asfarzah

Dokumen ini merangkum seluruh hasil brainstorming dan klarifikasi operasional untuk aplikasi pemesanan mandiri berbasis QR Code, sistem kasir dengan antrian cetak dapur, dan pembukuan usaha kuliner milik sendiri (**Aplikasi Asfarzah**). Dokumen ini disusun sebagai acuan tunggal bagi owner/klien dan tim developer sebelum masuk ke tahap perencanaan teknis dan penulisan kode.

---

## 1. Tujuan

### 1.1 Latar Belakang & Masalah Operasional
Saat ini operasional di tempat makan menggunakan alur manual: pelanggan mengambil daftar menu dan menulis pesanan di kertas di meja kasir (atau dalam beberapa kondisi dibantu pelayan ke meja), kemudian membayar belakangan setelah selesai makan. Alur tersebut menimbulkan tiga masalah utama di lapangan:
1. **Gesekan pelayanan:** Beberapa pelayan dinilai kurang ramah saat berinteraksi dengan pelanggan.
2. **Keterlambatan pengantaran:** Pesanan sering terlambat diantar ke meja pelanggan tanpa ada alat pantau di kasir.
3. **Urutan penyajian tertukar (menyelak):** Karena tidak ada nomor antrian resmi, kerap terjadi pelanggan A yang memesan lebih dulu justru disajikan lebih lambat dibanding pelanggan B yang memesan belakangan.

### 1.2 Tujuan Utama (Goals — Fase 1)
- **Mengurangi gesekan dengan pelayan** melalui pemesanan mandiri lewat QR Code langsung dari HP pelanggan (tanpa perlu login atau mengunduh aplikasi).
- **Menegakkan urutan antrian yang adil dan kronologis** dengan nomor antrian harian berurutan (`#001`, `#002`, dst.) yang hanya terbit secara otomatis saat pembayaran dinyatakan lunas.
- **Mempercepat & menertibkan kasir** dengan sistem **bayar di awal (*pay-first*)**: QRIS terverifikasi otomatis lewat *payment gateway* Midtrans, sedangkan tunai dikonfirmasi kasir, lalu mencetak kertas pesanan berurutan ke dapur.
- **Memantau pengantaran ke meja secara terpusat di kasir**, dibantu timer berjalan dan penanda visual keterlambatan sehingga pesanan yang mulai lama langsung terlihat.
- **Menyediakan pembukuan harian yang rapi dan fleksibel**, mencakup rekap pemasukan harian (terpisah Tunai, QRIS Midtrans, dan Non-Tunai Cadangan), pencatatan pengeluaran belanja & operasional (termasuk kas keluar langsung dari laci kasir), estimasi untung-rugi sederhana, serta struktur data yang mudah disesuaikan sewaktu-waktu sesuai kebutuhan owner/klien.

### 1.3 Di Luar Cakupan Fase 1 (Non-Goals & Rencana Fase 2)
- **Perhitungan stok bahan baku, kartu stok, dan pemotongan stok berbasis resep/HPP per porsi:** **Ditunda ke Fase 2** atas kesepakatan bersama agar Fase 1 cepat selesai, langsung mengatasi masalah utama operasional, dan tidak membebani awal implementasi. Di Fase 1 cukup tersedia tombol 1-klik **"Tandai Habis / Tersedia"** pada menu.
- **Varian menu berbeda harga, pilihan wajib, dan *topping* berbayar:** Setiap menu hanya memiliki **1 harga tetap**, dan permintaan khusus (mis. *"tidak pedas"*, *"tanpa bawang"*) ditangani lewat catatan teks bebas per item.
- **Diskon, promo, voucher, dan pesanan gratis (`Rp 0`):** Tidak ada fitur diskon manual maupun input pesanan `Rp 0` pada Fase 1 — seluruh tagihan dihitung murni dari harga normal menu.
- **Multi-cabang / multi-tenant:** Aplikasi khusus untuk satu tempat makan milik sendiri.
- **Sistem bayar belakangan (*open bill* per meja):** Alur resmi digeser ke bayar di awal (*pay-first*) agar antrian hanya berisi pesanan sah dan tidak ada pesanan batal yang terlanjur dimasak.
- **Layar dapur (KDS) atau aplikasi HP khusus pengantar/pelayan:** Dapur tetap menggunakan cetakan kertas berurutan dari kasir, dan kontrol status pengantaran terpusat di perangkat kasir.
- **Aplikasi native Android/iOS terpisah (APK), integrasi ojek online (GoFood/GrabFood/ShopeeFood), serta akuntansi jurnal ganda (neraca/buku besar).**

### 1.4 Kondisi Gagal yang Harus Dihindari (Anti-Goals)
- Terjadi **nomor antrian ganda atau loncat** ketika dua pembayaran masuk di detik yang bersamaan.
- Pesanan yang **belum lunas** bisa tercetak ke dapur atau memesan slot nomor antrian.
- Proses cetak memunculkan dialog cetak standar sistem Android yang lambat dan menghambat kasir saat jam ramai.
- Pelanggan dipaksa membuat akun atau mengunduh aplikasi terlebih dahulu sebelum melihat menu dan memesan.
- Kasir bisa **menghapus** transaksi yang sudah lunas secara diam-diam tanpa jejak audit, atau membuka laporan pengeluaran dan laba-rugi milik owner.
- Pengeluaran dari laci kasir atau refund tunai membuat selisih laci kasir tidak terlacak dan tercatat ganda di pembukuan owner.

### 1.5 Batasan Lapangan & Teknis (Constraints)
- **Jam operasional:** Pukul **10:00 – 22:00** setiap hari (tidak pernah melewati pukul `00:00` tengah malam). Nomor antrian dan tanggal pembukuan mengikuti tanggal kalender normal dengan **1 kali Tutup Kasir Harian** di akhir hari.
- **Perangkat kasir:** **1 Tablet Android utama** (bukan iPad, karena printer thermal murah kelas Rp 200 ribuan umumnya memakai *Bluetooth Classic* yang terkendala di iOS).
- **Printer kasir:** **1 Printer thermal 58mm Bluetooth (~Rp 200 ribuan)** yang dikendalikan dari browser tablet Android melalui aplikasi penghubung **RawBT**.
- **Koneksi internet:** Wajib aktif selama jam operasional untuk pemesanan QR pelanggan dan penerimaan notifikasi pembayaran (*webhook*) Midtrans. Apabila terjadi gangguan jaringan/Midtrans, kasir menerima metode cadangan manual (*fallback*).
- **Payment gateway:** **Midtrans** (membutuhkan akun merchant aktif beserta biaya MDR QRIS per transaksi sesuai ketentuan Midtrans).
- **Operasional dapur & antar:** Dapur hanya bekerja menggunakan **1 cetakan kertas terpadu berurutan** dari tablet kasir utama (tanpa pemisahan stasiun printer makanan vs minuman pada Fase 1); seluruh pembaruan status pengantaran terpusat di layar kasir.

---

## 2. Pengguna

Aplikasi memiliki tiga kelompok pengguna dengan batasan akses yang jelas:

### 2.1 Pelanggan (Tanpa Login)
- **Makan di tempat (*Dine-in*):** Memindai stiker QR unik di meja masing-masing (`/order/meja/{kode}`), memilih menu beserta catatan tambahan, lalu membayar lewat QRIS otomatis atau datang membayar tunai di kasir.
- **Bungkus (*Takeaway*):** Memindai **1 stiker QR khusus Bungkus/Takeaway yang diletakkan di meja kasir** (`/order/takeaway`), memilih menu, lalu membayar lewat QRIS atau tunai di kasir.
- **Memantau Pesanan:** Setelah checkout, pelanggan diarahkan ke halaman status bertoken acak (`/pesanan/{token}`) untuk melihat nomor antrian, status dapur, dan memakai tombol pelengkap **"Pesanan Sudah Diterima"** atau **"Pesanan Belum Datang"**.

### 2.2 Kasir (1 Akun Login + Nama Kasir Jaga)
- **1 Akun Kasir + Input Nama Kasir yang Sedang Jaga:** Hanya terdapat 1 akun login kasir di tablet, dilengkapi input **"Nama Kasir Jaga"** langsung di layar kasir. Jika kasir utama keluar sebentar dan digantikan karyawan lain (*backup*), cukup menghapus/mengganti nama kasir jaga dengan nama pengganti tanpa perlu logout. Setiap transaksi, pembatalan, kas keluar, dan tutup kasir merekam nama kasir jaga saat itu.
- Memantau daftar antrian aktif (diurutkan dari yang paling lama menunggu di posisi paling atas).
- Mengonfirmasi pembayaran tunai dari pelanggan QR, menginput pesanan manual untuk pelanggan tanpa HP / bingung memakai QR, serta mencatat metode **Non-Tunai Cadangan** apabila jaringan/Midtrans terganggu.
- Mencetak kertas pesanan ke printer thermal 58mm via RawBT saat pesanan lunas dan menyerahkan kertas ke dapur.
- Memvalidasi pesanan **"Sudah Diantar"** saat kertas pesanan kembali ke kasir.
- Melakukan **pembatalan & refund** pesanan lunas (baik **penuh** maupun **sebagian item**) dengan alasan wajib dan catatan metode refund (tunai dari laci atau transfer manual owner).
- Mencatat **"Kas Keluar Laci"** ketika mengambil uang tunai dari laci untuk belanja mendadak saat uang laci mencukupi.
- Mengubah status menu **"Habis / Tersedia"** dengan 1 klik jika ada menu yang kosong mendadak.
- Melakukan **1 kali Tutup Kasir Harian** di akhir hari.
- **Batasan akses:** Tidak dapat mengakses laporan pemasukan jangka panjang, rekap seluruh pengeluaran & laba-rugi owner, pengaturan Midtrans/toko, maupun menghapus data transaksi lunas.

### 2.3 Owner / Admin (Login Penuh)
- Memiliki seluruh visibilitas operasional kasir ditambah akses penuh ke modul pembukuan dan pengelolaan usaha:
  - Melihat rekap pemasukan harian dan rentang tanggal (pemisahan **Tunai**, **QRIS Midtrans**, dan **Non-Tunai Cadangan**, menu terlaris, serta rata-rata waktu antar).
  - Memantau jejak audit pembatalan/refund (termasuk daftar refund yang perlu atau sudah ditransfer manual oleh Owner) serta log pergantian **Nama Kasir Jaga**.
  - Mencatat pengeluaran langsung yang dibayar Owner (di luar laci kasir) dan meninjau otomatis catatan **Kas Keluar Laci** dari kasir tanpa duplikasi.
  - Melihat ringkasan arus kas / estimasi untung-rugi sederhana serta mengekspor laporan ke CSV/Excel.
  - Mengelola daftar menu, kategori, harga tetap, foto, serta status aktif/habis.
  - Mengelola daftar meja serta mengunduh/mencetak poster stiker QR per meja dan QR khusus Takeaway kasir.
  - Mengelola kredensial akun Kasir/Owner, ambang waktu peringatan keterlambatan, profil struk toko, dan kunci API Midtrans.

---

## 3. Fitur

### 3.1 Modul Pemesanan QR & Takeaway (Pelanggan)
1. **QR Code Unik per Meja + 1 QR Khusus Takeaway:**
   - Setiap meja memiliki kode QR tersendiri sehingga nomor meja langsung terkunci otomatis saat dipindai (menghindari salah tulis/pilih nomor meja).
   - Tersedia **1 QR khusus Bungkus/Takeaway** yang ditempel di meja kasir agar pelanggan bungkus tetap masuk alur digital yang sama tanpa mencampur data meja makan di tempat.
2. **Katalog Menu Harga Tetap & Keranjang Cepat:**
   - Tampilan menu terkelompok per kategori, dilengkapi foto, **1 harga tetap per menu**, deskripsi singkat, dan penanda otomatis untuk menu yang sedang **Habis** (tidak dapat ditambahkan ke keranjang).
   - Kolom **catatan teks bebas per item** (misalnya: *"tidak pedas"*, *"tanpa bawang"*, *"es sedikit"*).
   - Kolom **nama pelanggan (opsional)** saat checkout untuk membantu identifikasi, terutama pada pesanan Takeaway *(Keputusan Default Kami)*.
3. **Pilihan Metode Pembayaran di Checkout (Tanpa Diskon/Gratis):**
   - Total tagihan dihitung murni dari penjumlahan harga normal menu dikali jumlah pesanan.
   - **QRIS Otomatis (Midtrans):** Menampilkan QRIS dinamis beserta nominal pasti dan hitung mundur batas waktu bayar. Begitu pelanggan membayar, status berubah otomatis tanpa perlu melapor ke kasir.
   - **Bayar Tunai di Kasir:** Pelanggan mendapat kode ringkas pesanan untuk ditunjukkan dan dibayar di meja kasir sebelum nomor antrian diterbitkan.
4. **Halaman Status & Antrian Pelanggan (`/pesanan/{token}`):**
   - Memperlihatkan nomor antrian resmi (setelah lunas), lokasi meja/takeaway, daftar item (termasuk penanda bila ada item yang dibatalkan/di-refund), dan progres status terkini.
   - **Tombol pelengkap "Pesanan Sudah Diterima":** Menjadi penanda informasi di layar kasir bahwa pelanggan telah menerima makanan, tanpa mengambil alih tombol final kasir.
   - **Tombol pelengkap "Pesanan Belum Datang":** Muncul otomatis setelah waktu tunggu melewati batas peringatan (default 15 menit) untuk menyalakan tanda peringatan mencolok pada kartu pesanan tersebut di layar kasir.

### 3.2 Modul Kasir, Antrian, & Cetak Thermal 58mm (Kasir)
1. **Identitas Kasir Jaga Aktif:**
   - Banner/input **"Nama Kasir Jaga"** selalu terlihat di bagian atas layar kasir agar pergantian sementara dengan karyawan *backup* cukup 1 langkah edit nama tanpa keluar dari akun kasir.
2. **Input Pesanan Manual Kasir:**
   - Untuk pelanggan yang tidak membawa HP atau kesulitan memindai QR, kasir dapat memilih Meja atau Takeaway, memasukkan menu (harga tetap normal) + catatan, lalu memproses pembayaran:
     - **Tunai:** Input nominal uang diterima, hitung kembalian otomatis, langsung lunas & terbit antrian.
     - **QRIS Otomatis Midtrans:** Menampilkan QRIS dinamis Midtrans **langsung di layar tablet kasir** agar dapat dipindai pelanggan, lalu menunggu konfirmasi otomatis sebelum nomor antrian terbit.
     - **Non-Tunai Cadangan (Saat Gangguan Jaringan/Midtrans):** Opsi manual darurat (misal Transfer Bank, EDC, atau QRIS Statis toko) dengan catatan kanal/referensi singkat agar tetap masuk antrian dan tidak mengacaukan hitungan uang tunai laci.
3. **Tab Konfirmasi Tunai (`MENUNGGU_TUNAI`) & Cadangan Gangguan:**
   - Menampilkan pesanan QR yang memilih bayar tunai di kasir. Kasir memasukkan nominal uang diterima, sistem menghitung kembalian secara otomatis, lalu klik **Konfirmasi Lunas** untuk menerbitkan nomor antrian.
   - Jika saat akan bayar terjadi gangguan jaringan pada QRIS Midtrans, kasir juga dapat mengonfirmasi pelunasan via **Non-Tunai Cadangan** pada pesanan tersebut.
4. **Antrian Cetak Dapur & Cetak Langsung RawBT (58mm):**
   - Pesanan yang baru lunas (dari QRIS otomatis, tunai, maupun non-tunai cadangan) langsung muncul di daftar **Antrian Siap Cetak** diiringi notifikasi suara.
   - Klik **Cetak ke Dapur** mengirim perintah ESC/POS langsung ke aplikasi **RawBT** di tablet Android (tanpa popup dialog cetak Android) dan mengubah status menjadi **Sedang Diproses / Belum Diantar**.
   - **Format Kertas Dapur (lebar 58mm / ~32 karakter):**
     - **Nomor Antrian** berukuran besar & tebal (contoh: `#014`)
     - **Lokasi** berukuran besar & tebal (`MEJA 04` atau `BUNGKUS / TAKEAWAY`)
     - Jam lunas & tanggal
     - Nama pelanggan (jika diisi)
     - Daftar menu, jumlah, dan catatan item di bawah nama menu
   - **Cetak Ulang (`[CETAK ULANG]`):** Jika kertas macet atau terselip, kasir dapat mencetak ulang dengan label tegas `[CETAK ULANG]` agar dapur tidak memasak dua kali *(Keputusan Default Kami)*.
   - **Struk Bukti Bayar Pelanggan (Opsional):** Tombol terpisah untuk mencetak struk harga & total bayar jika pelanggan meminta nota *(Keputusan Default Kami)*.
5. **Validasi Pengantaran Terpusat & Pemantau Keterlambatan:**
   - Seluruh pesanan aktif diurutkan kronologis dari yang terlama di bagian atas dengan **timer berjalan** sejak pembayaran lunas.
   - **Kode warna keterlambatan** *(Keputusan Default Kami, dapat diatur owner)*:
     - Hijau/Normal: `< 15 menit`
     - Kuning (Peringatan): `>= 15 menit`
     - Merah (Kritis / Terlambat): `>= 25 menit` (plus sorotan ekstra jika pelanggan menekan "Pesanan Belum Datang")
   - Ketika pengantar membawa makanan ke meja dan mengembalikan kertas ke kotak kasir, kasir menekan **"Sudah Diantar"** untuk menutup siklus antrian dan mencatat waktu layanan aktual.
6. **Pembatalan Pesanan Lunas & Pengembalian Dana (Penuh atau Sebagian Item):**
   - Kasir dapat membatalkan pesanan yang sudah lunas **langsung dari layar kasir** (wajib mengisi alasan pembatalan; transaksi tidak pernah dihapus dari database dan otomatis terekam dengan nama kasir jaga saat itu ke audit log).
   - **Mendukung Batal Sebagian Item (*Partial Cancellation*) maupun Batal Penuh:**
     - Jika hanya sebagian item dibatalkan (misalnya 1 dari 3 menu ternyata habis), kasir memilih item & jumlah yang batal; pesanan tetap berjalan untuk item yang tersisa dan total bersih transaksi otomatis berkurang sebesar nilai refund. *(Jika kertas sudah telanjur dicetak ke dapur, kasir dapat mencetak slip informasi koreksi batal atau memberi tahu dapur — lihat Keputusan Default)*.
     - Jika seluruh item dibatalkan, status pesanan berubah menjadi `DIBATALKAN`.
   - **Pilihan Metode Pengembalian Dana (termasuk untuk pesanan QRIS Midtrans yang batal):**
     - **Tunai dari Laci Kasir:** Mengurangi perkiraan uang tunai fisik di laci kasir saat Tutup Kasir Harian.
     - **Transfer Manual oleh Owner:** Tidak memotong uang laci kasir, namun mengurangi omzet bersih dan tampil pada daftar refund transfer di dashboard Owner.
7. **Kas Keluar Laci (*Petty Cash* Belanja Mendadak):**
   - Ketika kasir mengambil uang tunai langsung dari laci untuk belanja mendadak (mis. es batu, gas, plastik), kasir menginput nominal, kategori singkat, dan keterangan di menu **Kas Keluar Laci**.
   - Entri ini langsung mengurangi perkiraan uang tunai di laci kasir dan otomatis masuk ke daftar pengeluaran di dashboard Owner (tanpa membuka laporan pembukuan owner ke layar kasir).
8. **Kontrol Menu Cepat (1-Klik Habis/Tersedia):**
   - Kasir dapat mematikan/menyalakan ketersediaan menu dalam satu ketukan langsung dari layar kasir.
9. **Tutup Kasir Harian (1 Kali di Akhir Hari):**
   - Di akhir jam operasional (sekitar pukul 22:00), kasir membuka form Tutup Kasir Harian yang merangkum:
     - Total Penjualan **Tunai**, **QRIS Midtrans**, dan **Non-Tunai Cadangan**
     - Total **Refund Tunai dari Laci** dan **Kas Keluar Laci**
     - **Rumus Tunai Seharusnya di Laci:** `Modal Awal (opsional) + Penjualan Tunai - Refund Tunai Laci - Kas Keluar Laci`
   - Kasir menginput hitungan uang tunai fisik di laci, mencatat selisih/keterangan jika ada, dan menyimpan penutupan hari beserta nama kasir jaga yang menutup.

### 3.3 Modul Pembukuan & Manajemen (Owner)
1. **Rekap Pemasukan Harian & Periode:**
   - Ringkasan omzet kotor, total refund/pembatalan, dan **omzet bersih** per hari atau rentang tanggal tertentu, dipisahkan jelas antara **Tunai**, **QRIS Midtrans**, dan **Non-Tunai Cadangan** (disertai catatan potensi potongan MDR jika diinginkan).
   - Daftar pemantauan **Refund Transfer Manual Owner** agar owner mudah menandai pengembalian dana ke pelanggan yang belum/sudah ditransfer *(Keputusan Default Kami)*.
   - Statistik operasional pendukung: jumlah transaksi selesai, rata-rata nilai pesanan, daftar menu terlaris, serta **rata-rata waktu antar** untuk mengevaluasi perbaikan pelayanan.
2. **Pencatatan Pengeluaran Belanja & Operasional (Bebas Duplikasi):**
   - Menampilkan secara terpadu dua sumber pengeluaran:
     - **Dari Laci Kasir (`cashier_drawer`):** Masuk otomatis dari input *Kas Keluar Laci* kasir (lengkap dengan nama kasir jaga).
     - **Langsung oleh Owner (`owner_direct`):** Form catat pengeluaran untuk belanja/biaya yang dibayar langsung oleh Owner di luar laci kasir (dengan tanggal, kategori, nominal, keterangan, dan foto nota opsional *(Keputusan Default Kami)*).
   - Kategori awal: *Belanja Bahan Baku*, *Operasional / Gas & Listrik*, *Gaji Karyawan*, dan *Perlengkapan & Lainnya* (dapat ditambah/ubah oleh owner).
3. **Ringkasan Arus Kas / Estimasi Untung-Rugi Sederhana:**
   - Menampilkan perbandingan `Omzet Bersih - Total Pengeluaran` per hari/minggu/bulan beserta grafik ringkas. (Secara transparan ditandai berbasis arus kas belanja langsung di Fase 1 sebelum modul HPP/stok Fase 2 ditambahkan).
4. **Ekspor Laporan & Log Audit:**
   - Ekspor data pemasukan, pengeluaran, refund, dan rekap tutup kasir harian ke format **CSV / Excel**.
   - Tampilan **Log Audit** khusus Owner untuk melihat riwayat pergantian nama kasir jaga, cetak ulang dapur, dan setiap pembatalan/refund yang dilakukan kasir.
5. **Pengaturan & Generator QR:**
   - CRUD Kategori & Menu (1 harga tetap, gambar opsional, status aktif/habis).
   - CRUD Meja + generator kartu/poster QR siap cetak untuk setiap meja dan 1 QR khusus Takeaway.
   - Pengaturan akun & kata sandi Kasir/Owner, serta Pengaturan Toko (nama usaha, footer struk, batas waktu kedaluwarsa bayar, ambang menit peringatan, dan konfigurasi Midtrans).

### 3.4 Peta Jalan Fase 2 (Persiapan Stok Bahan Baku)
- Pada Fase 2, sistem siap diperluas tanpa merombak modul transaksi inti untuk menambahkan:
  - Master bahan baku dan satuan (gram, ml, pcs).
  - Stok masuk otomatis saat pengeluaran kategori *Belanja Bahan Baku* dicatat (baik dari laci kasir maupun langsung owner).
  - Stok opname / pemakaian harian serta resep per menu untuk pemotongan stok & hitung HPP otomatis.

---

## 4. Tech Stack

### 4.1 Pendekatan yang Sempat Dipertimbangkan
1. **Next.js + Supabase/PostgreSQL + RawBT:** Unggul di pembaruan *real-time* bawaan dan tier hosting awal Rp 0, namun berada di luar ekosistem PHP.
2. **Laravel + MySQL + RawBT:** Sangat populer di Indonesia, matang untuk ekspor laporan pembukuan & integrasi Midtrans, dan mudah diserahkan ke developer lokal, namun butuh usaha ekstra agar antarmuka terasa modern dan responsif.
3. **Web + Aplikasi Kasir Android (Capacitor/APK):** Bisa terhubung langsung ke Bluetooth printer tanpa RawBT dan auto-print penuh, namun menambah beban build dan update APK setiap ada revisi fitur dari owner.

### 4.2 Tech Stack Terpilih (Kesepakatan)
Dipilih **Laravel + Inertia.js + React + MySQL**, terintegrasi dengan **Midtrans (QRIS Otomatis)** dan **RawBT**:
- **Backend:** **Laravel (PHP 8.2+)** — Menjamin keamanan transaksi database (*locking* nomor antrian anti-ganda), validasi webhook Midtrans, pembukuan akurat, ekspor laporan CSV/Excel, serta kemudahan perawatan jangka panjang oleh developer di Indonesia.
- **Bridge & Frontend:** **Inertia.js + React + Tailwind CSS** *(pilihan library komponen UI diserahkan ke builder)* — Memberikan pengalaman pengguna cepat tanpa muat ulang halaman penuh baik pada menu QR di HP pelanggan maupun layar kasir di tablet, sambil tetap dalam satu proyek terpadu (monolith) tanpa harus memelihara REST API terpisah.
- **Database:** **MySQL 8.x / MariaDB** — Mendukung transaksi ACID dan penguncian baris (`SELECT ... FOR UPDATE`) yang diperlukan untuk penerbitan nomor antrian harian dan perhitungan refund/kas yang ketat.
- **Payment Gateway:** **Midtrans (QRIS Otomatis)** — Memverifikasi pembayaran QRIS secara otomatis melalui *webhook notification*.
- **Pencetakan Thermal 58mm:** **RawBT (Android)** — Menjembatani browser di tablet Android ke printer Bluetooth 58mm kelas Rp 200 ribuan dengan perintah ESC/POS tanpa dialog cetak sistem.
- **Pembaruan Layar Kasir:** *Polling* otomatis ringan setiap **3–5 detik** disertai bunyi notifikasi saat pesanan lunas masuk *(Keputusan Default Kami)*. Dipilih agar langsung stabil di shared hosting murah maupun VPS, dan tetap siap ditingkatkan ke Laravel Reverb (WebSocket) jika nanti dijalankan di VPS.

---

## 5. Arsitektur

### 5.1 Alur Operasional End-to-End

```mermaid
flowchart TD
    A[Pelanggan Scan QR Meja / QR Takeaway Kasir] --> B[Pilih Menu Harga Tetap & Catatan -> Checkout]
    M[Kasir Input Pesanan Manual] --> B
    B --> C{Metode Pembayaran}
    C -->|QRIS Otomatis| D[Midtrans Generate QRIS<br/>Status: MENUNGGU_BAYAR]
    C -->|Tunai di Kasir| E[Tampil di Kasir<br/>Status: MENUNGGU_TUNAI]
    C -->|Gangguan Jaringan| N[Non-Tunai Cadangan<br/>Dikonfirmasi Kasir]
    D -->|Webhook Settlement Valid| F[DB Transaction:<br/>Catat Lunas & Terbit Nomor Antrian]
    E -->|Kasir Klik Konfirmasi Lunas| F
    N -->|Kasir Catat Kanal & Konfirmasi| F
    D -->|Lewat Batas Waktu| X[Status: KEDALUWARSA]
    F --> G[Status: DIBAYAR<br/>Muncul + Bunyi di Layar Kasir]
    G --> H[Kasir Klik Cetak -> RawBT Printer 58mm]
    H --> I[Status: DICETAK_DAPUR<br/>Kertas Diserahkan ke Dapur]
    I --> J[Makanan Dimasak & Diantar ke Meja]
    J --> K[Kertas Kembali ke Kasir -> Klik Sudah Diantar]
    K --> L[Status: SELESAI_DIANTAR<br/>Masuk Rekap Pemasukan Harian]
```

### 5.2 Siklus Status Pesanan (State Machine)

| Status | Punya No. Antrian? | Arti Operasional & Transisi Berikutnya |
|---|---|---|
| `MENUNGGU_BAYAR` | Tidak | Menunggu pelanggan membayar QRIS di HP (atau layar tablet saat input manual). Menuju `DIBAYAR` (jika webhook settlement masuk), dapat dialihkan kasir ke `manual_non_cash` bila jaringan terganggu, atau menjadi `KEDALUWARSA` jika melewati batas waktu. |
| `MENUNGGU_TUNAI` | Tidak | Pesanan dibuat dengan pilih bayar tunai di kasir. Menuju `DIBAYAR` (setelah kasir konfirmasi terima uang) atau `KEDALUWARSA` / dibatalkan sebelum bayar. |
| `DIBAYAR` | **Ya** | Pembayaran sah diterima. Sudah memiliki nomor antrian harian, muncul di daftar **Siap Cetak** layar kasir. Menuju `DICETAK_DAPUR` saat dicetak kasir (atau `DIBATALKAN` bila seluruh item dibatalkan). |
| `DICETAK_DAPUR` | **Ya** | Kertas sudah tercetak dan diserahkan ke dapur. Timer keterlambatan tetap berjalan. Menuju `SELESAI_DIANTAR` saat kertas kembali ke kasir (atau `DIBATALKAN` bila seluruh item dibatalkan). Jika hanya **sebagian item** dibatalkan, status pesanan tetap lanjut dengan catatan refund parsial. |
| `SELESAI_DIANTAR` | **Ya** | Makanan sudah di meja / diterima pelanggan Takeaway. Transaksi selesai secara operasional dan tercatat penuh di laporan (dengan nilai bersih `total_amount - refunded_amount`). |
| `KEDALUWARSA` | Tidak | Status akhir untuk pesanan belum dibayar yang melewati batas waktu. Tidak pernah masuk dapur atau laporan pemasukan. |
| `DIBATALKAN` | Jika sempat lunas | Status akhir jika **seluruh item** pada transaksi lunas dibatalkan oleh kasir (wajib alasan, metode refund, dan nama kasir jaga tercatat di audit log). |

### 5.3 Mekanisme Teknis Kritis

1. **Penerbitan Nomor Antrian Anti-Ganda (Atomic Daily Counter):**
   - Nomor antrian **tidak pernah** dibuat saat pelanggan menekan Checkout, melainkan hanya dibuat di dalam `DB::transaction()` tepat ketika pembayaran berubah menjadi lunas (`DIBAYAR`).
   - Menggunakan baris penghitung harian pada tabel `daily_queue_counters` dengan kunci baris pesimistis (`lockForUpdate()`) berdasarkan tanggal operasional hari itu (jam buka `10:00–22:00`, reset normal per tanggal kalender). Dengan cara ini, meskipun webhook QRIS Midtrans dan klik tombol lunas tunai oleh kasir terjadi bersamaan dalam milidetik yang sama, nomor antrian dijamin urut (`#001`, `#002`, ...) tanpa duplikasi atau celah.
2. **Keamanan, Perhitungan Harga, & Idempotensi Webhook Midtrans:**
   - Endpoint webhook Midtrans selalu memvalidasi `signature_key` (`SHA512(order_id + status_code + gross_amount + server_key)`) sebelum memproses perubahan data.
   - Proses bersifat idempoten: jika Midtrans mengirim ulang notifikasi `settlement` untuk pesanan yang sudah `DIBAYAR`, sistem mengabaikan penerbitan antrian ulang dan tetap merespons `200 OK`.
   - Total bayar (`total_amount`) selalu dihitung ulang sepenuhnya di sisi server murni dari `SUM(menu_items.harga * quantity)` tanpa diskon ataupun potongan `Rp 0`.
3. **Integrasi Cetak RawBT (ESC/POS 58mm) & Kunci Anti-Cetak Ganda:**
   - Layar kasir mengirim payload teks/ESC-POS terformat (lebar 32 karakter per baris untuk kertas 58mm) ke aplikasi RawBT di tablet Android melalui intent/skema URL RawBT sehingga kasir cukup menekan 1 tombol cetak tanpa dialog print bawaan Android.
   - Transisi cetak `DIBAYAR -> DICETAK_DAPUR` dikunci secara atomik di sisi server *(Keputusan Default Kami)* agar apabila layar kasir terbuka di lebih dari satu tab atau perangkat, perintah cetak pertama tidak memicu pencetakan dapur ganda secara tidak sengaja (cetak ulang hanya melalui tombol eksplisit `[CETAK ULANG]`).
   - Jika ada item yang dibatalkan setelah kertas sempat dicetak (`DICETAK_DAPUR`), kasir dapat mencetak slip koreksi bertanda `[KOREKSI / BATAL ITEM]` ke dapur *(Keputusan Default Kami)*.
   - Karena RawBT berjalan di perangkat lokal tablet, web kasir tetap menyediakan pratinjau isi kertas di layar sebagai cadangan jika koneksi Bluetooth ke printer terputus sementara.
4. **Pemisahan Akuntansi Refund & Kas Laci:**
   - Pembatalan penuh atau parsial tidak pernah menghapus baris `orders` atau `payments`. Nilai pengembalian dicatat pada entitas `order_refunds` beserta rincian itemnya, dengan pemisahan ketat antara `cash_drawer` (memotong saldo laci kasir) dan `owner_transfer` (tidak menyentuh saldo laci kasir, tetapi mengurangi omzet bersih dan masuk antrian pantau Owner).
   - Pengeluaran mendadak dari laci kasir (`expenses.source = 'cashier_drawer'`) ikut memotong `expected_cash_total` pada `cashier_closings` dan langsung terbaca di pembukuan Owner tanpa input ulang.
5. **Pembaruan Status & Pemantauan Waktu:**
   - Layar kasir dan halaman status pelanggan (`/pesanan/{token}`) melakukan *polling* ringan secara berkala (3–5 detik pada kasir, 5–10 detik pada halaman pelanggan) untuk menampilkan perubahan status QRIS, antrian baru, dan penanda "Pesanan Belum Datang" secara cepat tanpa perlu konfigurasi server khusus di tahap awal.

### 5.4 Rancangan Struktur Data Inti & Kesiapan Ekstensi

Arsitektur tabel Fase 1 dirancang terpisah per domain agar mudah diubah maupun disambung ke modul stok bahan baku di Fase 2:

- **`users`**: Akun login `owner` dan akun tunggal `cashier`.
- **`cashier_duty_logs`**: Riwayat nama kasir jaga (`cashier_name`, `started_at`, `ended_at`) saat kasir utama digantikan sementara oleh karyawan *backup*.
- **`dining_tables`**: Daftar meja & lokasi QR (`kode_unik`, `nama` mis. `"Meja 01"` / `"Kasir - Bungkus"`, `tipe` `dine_in` | `takeaway`, `is_active`).
- **`menu_categories` & `menu_items`**: Pengelompokan dan item menu berharga tunggal (`harga`, `gambar`, `is_available` untuk 1-klik habis/tersedia, `is_active`).
- **`orders`**: Header transaksi (`order_code`, `public_token` acak, `order_type`, `dining_table_id`, `customer_name` opsional, `queue_date`, `queue_number` unik per tanggal, `status`, `total_amount`, `refunded_amount`, `cashier_name_snapshot`, `customer_confirmed_at`, `customer_delayed_flag_at`, `paid_at`, `printed_at`, `served_at`).
- **`order_items`**: Menyimpan *snapshot* `menu_name_snapshot` dan `unit_price_snapshot` saat transaksi dibuat, `quantity`, `cancelled_quantity`, `subtotal`, dan `notes` teks bebas. Perubahan harga menu di masa depan tidak merusak pembukuan lama.
- **`payments`**: Metode (`qris_midtrans` | `cash` | `manual_non_cash`), `fallback_channel` (opsional, mis. Transfer/EDC/QRIS Statis saat gangguan), status pembayaran, `amount`, `cash_received` & `change_amount` untuk tunai, `gateway_reference` & respons webhook Midtrans untuk QRIS, `cashier_name_snapshot`, serta `paid_at`.
- **`order_refunds` & `order_refund_items`**: Mencatat pembatalan penuh maupun sebagian item (`order_id`, `refund_type` `full` | `partial`, `refund_method` `cash_drawer` | `owner_transfer`, `refund_amount`, `reason`, `cashier_name_snapshot`, `owner_transfer_status`, rincian item & `cancelled_quantity`).
- **`daily_queue_counters`**: Menyimpan `queue_date` (primary/unique) dan `last_number` untuk penguncian atomik penerbitan nomor antrian.
- **`cashier_closings`**: 1 catatan tutup kasir per hari (`closing_date` unik, `cashier_name_snapshot`, `opening_cash` opsional, `expected_cash_total` berdasarkan `opening_cash + penjualan tunai - refund tunai laci - kas keluar laci`, `expected_qris_midtrans_total`, `expected_manual_non_cash_total`, `total_cash_drawer_refunds`, `total_cash_drawer_expenses`, `actual_cash_counted`, `difference_amount`, `notes`).
- **`expense_categories` & `expenses`**: Pencatatan pengeluaran terpadu dengan `source` (`cashier_drawer` | `owner_direct`), `expense_date`, `expense_category_id`, `description`, `amount`, `receipt_image_path` opsional, dan `cashier_name_snapshot` (bila sumbernya laci kasir).
- **`order_audit_logs`**: Jejak audit untuk cetak ulang dapur, pembatalan/refund penuh maupun parsial, pergantian metode fallback, dan perubahan status penting (lengkap dengan `cashier_name_snapshot`).
- **`settings`**: Pengaturan dinamis toko (nama usaha, teks footer struk, batas menit kuning/merah, batas kedaluwarsa pesanan belum dibayar).

**Kesiapan Fase 2 (Stok Bahan Baku):** Dengan struktur di atas, penambahan fitur stok di Fase 2 cukup menambahkan tabel `ingredients`, `stock_movements`, dan `menu_recipes` yang terhubung ke `menu_items` dan `expenses` tanpa mengubah struktur tabel transaksi inti Fase 1.

---

## 6. Keputusan Default Kami & Ruang Lingkup Builder

### 6.1 Keputusan Default Kami (untuk Ditinjau User/Owner)
1. **Batas kedaluwarsa pesanan belum dibayar:** `15 menit` untuk QRIS maupun pesanan QR tunai yang belum dibayar ke kasir (dapat diubah di Pengaturan Owner).
2. **Ambang batas indikator keterlambatan:** `>= 15 menit` peringatan kuning (sekaligus memunculkan tombol *"Pesanan Belum Datang"* di HP pelanggan) dan `>= 25 menit` status kritis merah (dapat diubah di Pengaturan Owner).
3. **Mekanisme update layar kasir:** *Polling* otomatis tiap `3–5 detik` + notifikasi audio (agar kompatibel dengan shared hosting maupun VPS, siap upgrade ke Laravel Reverb).
4. **Pajak & biaya layanan:** Tidak diterapkan pajak (PB1/PPN) maupun *service charge* otomatis di Fase 1 — harga menu yang tampil dihitung bersih, dengan struktur yang siap mengaktifkannya jika owner membutuhkan nanti.
5. **Cetak ulang, slip koreksi batal item, & struk pelanggan:** Disediakan tombol cetak ulang bertanda `[CETAK ULANG]` untuk kertas dapur, slip koreksi bertanda `[KOREKSI / BATAL ITEM]` bila ada item batal setelah kertas telanjur dicetak ke dapur, serta tombol opsional cetak struk bukti bayar untuk pelanggan.
6. **Nama pelanggan saat checkout QR:** Bersifat opsional (diutamakan agar cepat di meja, sangat membantu untuk memanggil nama pada pesanan Takeaway).
7. **Kategori pengeluaran awal, modal awal laci, & status transfer refund:** Kategori awal terdiri dari *Belanja Bahan Baku*, *Operasional*, *Gaji*, dan *Lainnya* (bisa ditambah owner) dengan lampiran foto nota opsional; input modal awal uang kembalian pada Tutup Kasir Harian bersifat opsional (default `0` jika tidak diisi); refund bertipe `owner_transfer` memiliki penanda *"Menunggu Transfer / Sudah Ditransfer"* di halaman Owner.
8. **Kunci cetak dapur anti-ganda:** Cetak awal `DIBAYAR -> DICETAK_DAPUR` dikunci secara atomik di server untuk 1 printer dapur terpadu; cetakan kedua hanya dapat dilakukan melalui tombol **Cetak Ulang** bertanda `[CETAK ULANG]`.

### 6.2 Hal yang Diserahkan kepada Builder (Tahap Rencana Teknis)
- Detail skema migrasi Laravel, tipe data kolom MySQL, dan perancangan indeks database.
- Pemilihan komponen API Midtrans spesifik untuk QRIS (Core API QRIS *in-page* vs Snap) beserta penanganan mode Sandbox & Production.
- Format pasti byte/perintah ESC/POS dan skema tautan *intent* RawBT untuk lebar kertas 58mm (32 karakter).
- Penentuan struktur direktori Laravel + Inertia + React, pemilihan komponen UI Tailwind/React, serta strategi pengujian otomatis (pengujian transaksi atomik antrian, webhook Midtrans, refund penuh/parsial, serta akurasi tutup kasir & pembukuan).

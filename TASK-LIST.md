# Aplikasi Asfarzah Implementation Plan (Task List)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Membangun aplikasi web terpadu pemesanan QR Code (per meja & takeaway kasir), kasir dengan QRIS otomatis Midtrans dan cetak antrian thermal 58mm via RawBT, serta pembukuan harian untuk satu tempat makan milik sendiri.

**Architecture:** Aplikasi dibangun sebagai monolith Laravel + Inertia.js + React + Tailwind CSS dengan database MySQL. Mutasi kritis (penerbitan nomor antrian harian, penguncian cetak dapur, pembatalan penuh/parsial, dan tutup kasir harian) dijamin konsistensinya dengan transaksi database + penguncian baris (`lockForUpdate`), sementara tablet kasir memakai auto-polling ringan dan mengirim perintah ESC/POS 32-karakter ke RawBT.

**Tech Stack:** PHP 8.2+, Laravel 11, Inertia.js, React, Tailwind CSS, MySQL 8.x / MariaDB, Midtrans (QRIS Otomatis), RawBT (Android ESC/POS 58mm), PHPUnit / Laravel Test.

**Spec:** [brainstrom.md](file:///d:/aplikasi-asfarzah/brainstrom.md) & [PRD.md](file:///d:/aplikasi-asfarzah/PRD.md)

---

## Ringkasan Task List (10 Tahap Implementasi)

| No | Task | Fokus Utama & Deliverable |
|---|---|---|
| 1 | Fondasi Proyek, Skema DB Inti, & RBAC | Scaffold Laravel + Inertia + React, 16 tabel migrasi, Enum, Seeder awal, Auth & Middleware Kasir/Owner |
| 2 | Master Data Owner & Generator QR | CRUD Kategori, Menu Harga Tetap, Meja + QR Meja/Takeaway Siap Cetak, Pengaturan Toko & Midtrans |
| 3 | Pemesanan Mandiri QR & Status Pelanggan | `/order/meja/{kode}`, `/order/takeaway`, `OrderCreationService`, `/pesanan/{token}` + polling & tombol feedback |
| 4 | Midtrans QRIS Otomatis & Antrian Atomik | `QueueNumberService` (`lockForUpdate`), `MidtransService`, Webhook SHA-512 Idempoten, Command Kedaluwarsa |
| 5 | Layar Kasir: Jaga, Tunai, Manual, & Fallback | `CashierDutyService`, Polling + Audio, Konfirmasi Tunai, Input Manual (Tunai, QRIS Tablet, Non-Tunai Cadangan) |
| 6 | Cetak RawBT 58mm, Pengantaran, & Toggle Habis | `ThermalReceiptFormatter` (32 kol), `rawbt.ts`, Kunci Cetak Anti-Ganda, Timer Keterlambatan, Toggle 1-Klik |
| 7 | Pembatalan Lunas & Refund (Penuh / Parsial) | `OrderRefundService`, Refund Tunai Laci vs Transfer Manual Owner, Audit Log, Slip Koreksi `[KOREKSI / BATAL ITEM]` |
| 8 | Kas Keluar Laci & Tutup Kasir Harian | `CashierExpenseService` (`cashier_drawer`), `CashierClosingService` (rumus laci eksak), UI Kasir |
| 9 | Pembukuan, Refund Transfer, Audit, & Ekspor Owner | `OwnerReportService`, Pengeluaran Terpadu, Estimasi Untung-Rugi, Konfirmasi Transfer Refund, Ekspor CSV |
| 10 | Pengujian E2E, Polish UX, & Panduan Setup | Feature test End-to-End lengkap, penyempurnaan responsif mobile/tablet, & `docs/OPERATIONAL-SETUP.md` |

---

## Global Constraints

- **Stack wajib:** Laravel (PHP 8.2+) + Inertia.js + React + Tailwind CSS + MySQL 8.x / MariaDB.
- **Jam operasional & siklus harian:** Buka pukul `10:00 – 22:00` (tidak melewati `00:00`), reset nomor antrian & `closing_date` mengikuti tanggal kalender normal dengan **1 kali Tutup Kasir Harian** per tanggal.
- **Perangkat & cetak:** **1 Tablet Android utama** + **1 Printer Thermal 58mm Bluetooth** (~Rp 200rb) via **RawBT** dengan lebar **32 karakter per baris**, tanpa stasiun cetak makanan/minuman terpisah.
- **Aturan harga & menu:** Setiap menu memiliki **1 harga tetap** (integer Rupiah), permintaan khusus lewat catatan teks bebas; **tanpa varian harga berbeda, tanpa *topping* berbayar, tanpa pajak/service charge otomatis, tanpa diskon, dan tanpa pesanan `Rp 0`**.
- **Aturan identitas kasir:** Hanya ada **1 akun login `cashier`** ditambah input wajib **Nama Kasir Jaga** yang bisa diganti di layar tanpa logout dan tercatat di `cashier_duty_logs`.
- **Aturan antrian & waktu:** Nomor antrian (`#001`, `#002`, ...) terbit **hanya saat status menjadi `DIBAYAR`**; batas kedaluwarsa pesanan belum dibayar default **`15 menit`**; indikator keterlambatan default **Kuning `>= 15 menit`** (sekaligus mengaktifkan tombol *"Pesanan Belum Datang"* di HP pelanggan) dan **Merah `>= 25 menit`**.
- **Aturan pembaruan layar:** Auto-polling kasir **`3–5 detik`** + audio notifikasi; polling status pelanggan **`5–10 detik`**.
- **Aturan ruang lingkup:** Perhitungan stok bahan baku & resep/HPP ditunda ke Fase 2; tidak ada penghapusan permanen transaksi lunas.

---

## Review Focus

1. **Penerbitan nomor antrian paralel & webhook Midtrans berulang:** Pastikan transaksi QRIS dan Tunai di detik yang sama menghasilkan nomor urut berurutan tanpa duplikat, dan webhook `settlement` berulang tetap idempoten (Task 4).
2. **Manipulasi harga dari client & item baru ditandai habis saat checkout:** Pastikan server menghitung ulang total murni dari database dan menolak checkout bila item berubah `is_available = false` (Task 3).
3. **Akurasi rumus Tutup Kasir Harian & anti duplikasi pengeluaran:** Pastikan `expected_cash_total = opening_cash + cash_sales - cash_drawer_refunds - cash_drawer_expenses`, sedangkan `owner_transfer` refund, `manual_non_cash`, dan `owner_direct` expenses tidak memotong saldo laci serta tidak terhitung ganda di pembukuan Owner (Task 8 & Task 9).
4. **Kunci cetak dapur anti-ganda & batas pembatalan parsial:** Pastikan dua klik paralel cetak dapur pada order `DIBAYAR` hanya meloloskan satu transisi ke `DICETAK_DAPUR`, dan refund parsial menolak jumlah melebihi `quantity - cancelled_quantity` (Task 6 & Task 7).
5. **Isolasi RBAC Kasir vs Owner & isolasi status publik pelanggan:** Pastikan akun `cashier` mendapat `403` di seluruh rute `/owner/*` dan halaman `/pesanan/{token}` hanya dapat diakses dengan token acak yang valid (Task 1, Task 3, & Task 9).

---

## File Structure

### Backend (`app/`, `database/`, `routes/`, `config/`)
- `config/midtrans.php` — Konfigurasi environment Midtrans (`server_key`, `client_key`, `is_production`, `base_url`).
- `database/migrations/2026_01_01_000001_create_core_pos_tables.php` — Migrasi 16 tabel inti Fase 1.
- `database/seeders/DatabaseSeeder.php` — Seeder akun Owner, akun tunggal Kasir, entitas lokasi Takeaway, kategori pengeluaran awal, dan pengaturan default.
- `app/Enums/*.php` — `UserRole`, `TableType`, `OrderStatus`, `PaymentMethod`, `PaymentStatus`, `RefundType`, `RefundMethod`, `OwnerTransferStatus`, `ExpenseSource`.
- `app/Models/*.php` — Eloquent model untuk ke-16 entitas beserta relasi dan casting enum.
- `app/Http/Middleware/EnsureOwner.php` & `EnsureCashierOrOwner.php` — Middleware otorisasi peran ketat.
- `app/Services/SettingsService.php` — Baca/tulis pengaturan toko, ambang keterlambatan, batas kedaluwarsa, dan Midtrans.
- `app/Services/QrCodeGeneratorService.php` — Pembuatan SVG QR Code siap cetak per meja & QR Takeaway.
- `app/Services/OrderCreationService.php` — Validasi ketersediaan menu, kalkulasi harga server-side, pembuatan `Order` + `OrderItem` snapshot + `Payment`, serta konfirmasi/flag keterlambatan pelanggan.
- `app/Services/QueueNumberService.php` — Penerbitan nomor antrian harian atomik via `DB::transaction` + `lockForUpdate` pada `daily_queue_counters`.
- `app/Services/MidtransService.php` — Charge QRIS Core API, verifikasi SHA-512 signature, dan proses webhook idempoten.
- `app/Services/CashierDutyService.php` — Kelola nama kasir jaga aktif & riwayat `cashier_duty_logs`.
- `app/Services/CashierPaymentService.php` — Konfirmasi tunai QR, pengalihan ke `manual_non_cash`, dan pembuatan pesanan manual kasir.
- `app/Services/ThermalReceiptFormatter.php` — Pembentuk payload ESC/POS 32 karakter (tiket dapur, `[CETAK ULANG]`, `[KOREKSI / BATAL ITEM]`, dan struk pelanggan).
- `app/Services/KitchenPrintService.php` — Penguncian atomik cetak awal `DIBAYAR -> DICETAK_DAPUR`, log cetak ulang, dan penandaan `SELESAI_DIANTAR`.
- `app/Services/OrderRefundService.php` — Pembatalan penuh/parsial, validasi sisa qty, kalkulasi `refunded_amount`, pencatatan `order_refunds` + `order_audit_logs`.
- `app/Services/CashierExpenseService.php` — Pencatatan kas keluar laci (`source = cashier_drawer`).
- `app/Services/CashierClosingService.php` — Pratinjau & penyimpanan 1 tutup kasir per hari dengan rumus rekonsiliasi laci eksak.
- `app/Services/OwnerReportService.php` — Agregasi omzet, waktu antar, pengeluaran terpadu, untung-rugi arus kas, status transfer refund, dan ekspor CSV.
- `app/Console/Commands/ExpireUnpaidOrdersCommand.php` — Kedaluwarsa otomatis pesanan belum bayar melewati batas menit pengaturan.
- `app/Http/Controllers/**` — Controller terpisah per modul: `Auth/*`, `Customer/*`, `Webhooks/MidtransWebhookController`, `Cashier/*`, `Owner/*`.
- `routes/web.php`, `routes/console.php`, `bootstrap/app.php` — Registrasi rute, middleware alias, pengecualian CSRF untuk `/webhooks/midtrans`, dan jadwal command kedaluwarsa.

### Frontend (`resources/js/`)
- `resources/js/lib/rawbt.ts` — Helper encode payload ESC/POS ke URL `rawbt:base64,...` dan pemicu cetak di Android.
- `resources/js/lib/formatters.ts` — Helper format Rupiah, durasi menit berjalan, dan kelas warna keterlambatan.
- `resources/js/Components/*` — Komponen UI bersama (`QrScannerBanner`, `ReceiptPreviewModal`, `AudioAlertToggle`).
- `resources/js/Pages/Auth/Login.jsx` — Halaman login Kasir/Owner.
- `resources/js/Pages/Customer/Menu.jsx` & `OrderStatus.jsx` — UI mobile-first katalog menu QR, checkout, QRIS dinamis, dan pemantau status pesanan.
- `resources/js/Pages/Cashier/Dashboard.jsx`, `ManualOrderModal.jsx`, `RefundModal.jsx`, `DrawerExpenses.jsx`, `Closing.jsx` — Layar tablet kasir terpadu.
- `resources/js/Pages/Owner/Dashboard.jsx`, `Menus.jsx`, `Tables.jsx`, `Expenses.jsx`, `Refunds.jsx`, `AuditLogs.jsx`, `Accounts.jsx`, `Settings.jsx` — Panel pembukuan & manajemen Owner.

### Pengujian (`tests/`)
- `tests/Unit/ThermalReceiptFormatterTest.php`
- `tests/Feature/AuthAndRbacTest.php`
- `tests/Feature/OwnerMasterManagementTest.php`
- `tests/Feature/CustomerOrderFlowTest.php`
- `tests/Feature/MidtransAndQueueNumberTest.php`
- `tests/Feature/CashierOperationsTest.php`
- `tests/Feature/KitchenPrintAndDeliveryTest.php`
- `tests/Feature/OrderRefundTest.php`
- `tests/Feature/CashierExpenseAndClosingTest.php`
- `tests/Feature/OwnerReportingAndExportTest.php`
- `tests/Feature/EndToEndOperationalFlowTest.php`

---

### Task 1: Fondasi Proyek, Skema Database Inti, & RBAC

**Files:**
- Create: `config/midtrans.php`
- Create: `database/migrations/2026_01_01_000001_create_core_pos_tables.php`
- Create: `app/Enums/UserRole.php`, `TableType.php`, `OrderStatus.php`, `PaymentMethod.php`, `PaymentStatus.php`, `RefundType.php`, `RefundMethod.php`, `OwnerTransferStatus.php`, `ExpenseSource.php`
- Create: `app/Models/User.php`, `CashierDutyLog.php`, `DiningTable.php`, `MenuCategory.php`, `MenuItem.php`, `Order.php`, `OrderItem.php`, `Payment.php`, `OrderRefund.php`, `OrderRefundItem.php`, `DailyQueueCounter.php`, `CashierClosing.php`, `ExpenseCategory.php`, `Expense.php`, `OrderAuditLog.php`, `Setting.php`
- Create: `database/seeders/DatabaseSeeder.php`
- Create: `app/Http/Middleware/EnsureOwner.php`, `app/Http/Middleware/EnsureCashierOrOwner.php`
- Create: `app/Http/Controllers/Auth/AuthenticatedSessionController.php`, `resources/js/Pages/Auth/Login.jsx`
- Modify: `bootstrap/app.php`, `routes/web.php`
- Test: `tests/Feature/AuthAndRbacTest.php`

**Interfaces:**
- Consumes: Laravel 11 + Inertia React starter & MySQL/test DB driver.
- Produces:
  - Ke-9 Enum (`UserRole`, `TableType`, `OrderStatus`, `PaymentMethod`, `PaymentStatus`, `RefundType`, `RefundMethod`, `OwnerTransferStatus`, `ExpenseSource`)
  - Ke-16 Eloquent Model & relasinya
  - Middleware alias `'role.owner'` (`EnsureOwner`) & `'role.cashier_or_owner'` (`EnsureCashierOrOwner`)
  - Seeder awal (1 `owner`, 1 `cashier`, 1 baris `dining_tables` bertipe `takeaway` kode `'takeaway'`, 4 kategori pengeluaran awal, dan default `settings`)

- [ ] **Step 1: Siapkan scaffold proyek Laravel 11 + Inertia React + Tailwind + MySQL & `config/midtrans.php`**

Inisialisasi proyek Laravel dengan Inertia React (Breeze React atau setup Inertia standar), konfigurasi `timezone` ke `'Asia/Jakarta'` (atau `'Asia/Makassar'` sesuai lokasi outlet pada `.env`), dan buat `config/midtrans.php` membaca `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_IS_PRODUCTION`.

- [ ] **Step 2: Write the failing test**

Buat `tests/Feature/AuthAndRbacTest.php` dengan test:
```php
public function test_seeded_roles_and_tables_exist(): void
{
    $this->seed();
    $this->assertDatabaseHas('users', ['role' => 'owner']);
    $this->assertDatabaseHas('users', ['role' => 'cashier']);
    $this->assertDatabaseHas('dining_tables', ['tipe' => 'takeaway', 'kode_unik' => 'takeaway']);
    $this->assertDatabaseHas('expense_categories', ['name' => 'Belanja Bahan Baku']);
    $this->assertDatabaseHas('settings', ['key' => 'unpaid_expiry_minutes', 'value' => '15']);
}

public function test_cashier_cannot_access_owner_routes_and_gets_403(): void
{
    $this->seed();
    $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
    $this->actingAs($cashier)->get('/owner/dashboard')->assertForbidden();
}

public function test_owner_can_access_both_owner_and_cashier_routes(): void
{
    $this->seed();
    $owner = User::where('role', UserRole::Owner)->firstOrFail();
    $this->actingAs($owner)->get('/owner/dashboard')->assertOk();
    $this->actingAs($owner)->get('/kasir')->assertOk();
}
```

- [ ] **Step 3: Run test to verify it fails**

Run: `php artisan test tests/Feature/AuthAndRbacTest.php`
Expected: FAIL (tabel/enum/rute belum ada).

- [ ] **Step 4: Implementasikan Enum, Migrasi 16 Tabel, Model, Seeder, Middleware, & Auth Routes**

Buat seluruh Enum, migrasi `create_core_pos_tables.php` (memastikan kolom uang bertipe integer Rupiah, `orders.public_token` unique, `(queue_date, queue_number)` unique, `cashier_closings.closing_date` unique, dan foreign key relasional rapi), Model dengan casting Enum, `DatabaseSeeder`, `EnsureOwner`, `EnsureCashierOrOwner`, dan placeholder sementara `GET /kasir` & `GET /owner/dashboard` yang akan digantikan di Task 5 dan Task 9.

- [ ] **Step 5: Run test to verify it passes**

Run: `php artisan test tests/Feature/AuthAndRbacTest.php`
Expected: PASS (3 tests pass).

- [ ] **Step 6: Commit**

```bash
git add .
git commit -m "feat: scaffold Laravel Inertia React core schema seeder and RBAC"
```

---

### Task 2: Manajemen Master Data Owner & Generator Stiker QR

**Files:**
- Create: `app/Services/SettingsService.php`, `app/Services/QrCodeGeneratorService.php`
- Create: `app/Http/Controllers/Owner/MenuCategoryController.php`, `MenuItemController.php`, `DiningTableController.php`, `SettingsController.php`
- Create: `app/Http/Requests/Owner/StoreMenuItemRequest.php`, `UpdateMenuItemRequest.php`, `StoreDiningTableRequest.php`, `UpdateSettingsRequest.php`
- Create: `resources/js/Pages/Owner/Menus.jsx`, `Tables.jsx`, `Settings.jsx`
- Modify: `routes/web.php`
- Test: `tests/Feature/OwnerMasterManagementTest.php`

**Interfaces:**
- Consumes: `MenuCategory`, `MenuItem`, `DiningTable`, `Setting`, `EnsureOwner` (Task 1).
- Produces:
  - `SettingsService::get(string $key, mixed $default = null): mixed`
  - `SettingsService::allForStore(): array` (mengembalikan `store_name`, `receipt_footer`, `unpaid_expiry_minutes`, `warning_yellow_minutes`, `warning_red_minutes`, `midtrans_is_production`)
  - `SettingsService::updateMany(array $data): void`
  - `QrCodeGeneratorService::generateSvgForUrl(string $url): string`
  - `QrCodeGeneratorService::tableOrderUrl(DiningTable $table): string`

- [ ] **Step 1: Write the failing test**

Buat `tests/Feature/OwnerMasterManagementTest.php`:
```php
public function test_owner_can_crud_fixed_price_menu_and_cashier_is_blocked(): void
{
    // Owner membuat kategori "Makanan" & menu "Nasi Goreng" harga 20000 -> assertDatabaseHas
    // Cashier mencoba POST /owner/menus -> assertForbidden (403)
}

public function test_owner_can_create_table_and_download_qr_for_table_and_takeaway(): void
{
    // Owner membuat Meja 01 (kode_unik "meja-01") -> GET /owner/tables/qr-sheet returns 200 & memuat URL "/order/meja/meja-01" dan "/order/takeaway"
}

public function test_owner_can_update_late_thresholds_and_expiry_settings(): void
{
    // POST /owner/settings dengan warning_yellow_minutes = 12, warning_red_minutes = 20, unpaid_expiry_minutes = 10 -> SettingsService::allForStore() mengembalikan nilai baru
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/OwnerMasterManagementTest.php`
Expected: FAIL (route `/owner/menus`, `/owner/tables`, `/owner/settings` belum ada).

- [ ] **Step 3: Implementasikan `SettingsService`, `QrCodeGeneratorService`, Controllers, & Halaman React Owner**

Pasang paket generator QR SVG (mis. `simplesoftwareio/simple-qrcode` atau `chillerlan/php-qrcode`), implementasikan validasi `harga` integer positif (tanpa varian atau Rp 0), gambar menu opsional, generator lembar stiker QR per meja + 1 QR Takeaway kasir, dan halaman React `Menus.jsx`, `Tables.jsx`, `Settings.jsx`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/OwnerMasterManagementTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/ database/ resources/js/Pages/Owner/ routes/ tests/Feature/OwnerMasterManagementTest.php composer.json composer.lock
git commit -m "feat: add owner master data CRUD QR generator and store settings"
```

---

### Task 3: Pemesanan Mandiri QR Pelanggan & Halaman Status Publik

**Files:**
- Create: `app/Services/OrderCreationService.php`
- Create: `app/Http/Controllers/Customer/CustomerOrderController.php`, `OrderStatusController.php`
- Create: `app/Http/Requests/Customer/CheckoutOrderRequest.php`
- Create: `resources/js/Pages/Customer/Menu.jsx`, `OrderStatus.jsx`
- Create: `resources/js/lib/formatters.ts`
- Modify: `routes/web.php`
- Test: `tests/Feature/CustomerOrderFlowTest.php`

**Interfaces:**
- Consumes: `DiningTable`, `MenuItem`, `Order`, `OrderItem`, `Payment`, `SettingsService::allForStore()` (Task 1–2).
- Produces:
  - `OrderCreationService::createOrder(DiningTable $table, array $items, PaymentMethod $paymentMethod, ?string $customerName = null, ?User $createdBy = null, ?string $cashierNameSnapshot = null): Order`
  - `OrderCreationService::confirmCustomerReceived(Order $order): Order`
  - `OrderCreationService::flagCustomerDelayed(Order $order): Order`

- [ ] **Step 1: Write the failing test**

Buat `tests/Feature/CustomerOrderFlowTest.php` mencakup skenario Review Focus #2 dan #5:
```php
public function test_qr_table_and_takeaway_routes_lock_order_type(): void
{
    // GET /order/meja/meja-01 OK, GET /order/takeaway OK, GET /order/meja/nonaktif 404/halaman tidak aktif
}

public function test_checkout_ignores_client_price_and_rejects_unavailable_menu(): void
{
    // Menu "Ayam Bakar" harga 25000. Request mengirim unit_price palsu 100 -> server menyimpan total_amount = 50000 untuk qty 2
    // Menu ditandai is_available = false -> POST /order/checkout mengembalikan 422 validation error tanpa membuat Order
}

public function test_cash_checkout_creates_menunggu_tunai_with_null_queue_number(): void
{
    // POST /order/checkout dengan payment_method = 'cash' -> status MENUNGGU_TUNAI, queue_number = null, redirect ke /pesanan/{token}
}

public function test_public_status_requires_valid_unguessable_token_and_delayed_flag_respects_threshold(): void
{
    // GET /pesanan/invalid-token -> 404
    // Order DIBAYAR baru 5 menit -> POST /pesanan/{token}/flag-delayed ditolak (422)
    // Order DIBAYAR sudah 16 menit -> POST /pesanan/{token}/flag-delayed sukses mengisi customer_delayed_flag_at
    // POST /pesanan/{token}/confirm-received -> sukses mengisi customer_confirmed_at tanpa mengubah status DIBAYAR/DICETAK_DAPUR
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/CustomerOrderFlowTest.php`
Expected: FAIL.

- [ ] **Step 3: Implementasikan `OrderCreationService`, Controllers Pelanggan, & React Pages `Menu.jsx` / `OrderStatus.jsx`**

Pastikan `OrderCreationService::createOrder()` berjalan di `DB::transaction()`, melakukan verifikasi ulang `is_active && is_available` tiap item, menghitung `total_amount` murni dari `menu_items.harga * qty`, menuliskan snapshot ke `order_items`, dan menetapkan `public_token` minimal 32 karakter acak. Halaman `OrderStatus.jsx` melakukan polling `GET /pesanan/{token}/status` tiap `5–10 detik`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/CustomerOrderFlowTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/ resources/js/ routes/ tests/Feature/CustomerOrderFlowTest.php
git commit -m "feat: implement QR self-ordering checkout and customer status tracking"
```

---

### Task 4: Integrasi Midtrans QRIS Otomatis, Nomor Antrian Atomik, & Kedaluwarsa

**Files:**
- Create: `app/Services/QueueNumberService.php`, `app/Services/MidtransService.php`
- Create: `app/Http/Controllers/Webhooks/MidtransWebhookController.php`
- Create: `app/Console/Commands/ExpireUnpaidOrdersCommand.php`
- Modify: `app/Services/OrderCreationService.php` (panggil `MidtransService::createQrisCharge()` saat checkout QRIS)
- Modify: `bootstrap/app.php` (kecualikan `/webhooks/midtrans` dari CSRF), `routes/web.php`, `routes/console.php`
- Test: `tests/Feature/MidtransAndQueueNumberTest.php`

**Interfaces:**
- Consumes: `Order`, `Payment`, `DailyQueueCounter`, `SettingsService`, `OrderCreationService` (Task 1–3).
- Produces:
  - `QueueNumberService::assignQueueNumber(Order $order, ?CarbonInterface $paidAt = null): Order`
  - `MidtransService::createQrisCharge(Order $order): array`
  - `MidtransService::verifySignature(array $payload, string $serverKey): bool`
  - `MidtransService::handleNotification(array $payload): void`

- [ ] **Step 1: Write the failing test**

Buat `tests/Feature/MidtransAndQueueNumberTest.php` mencakup Review Focus #1:
```php
public function test_concurrent_paid_transitions_never_duplicate_queue_number(): void
{
    // Buat 2 order berbeda pada tanggal sama, panggil QueueNumberService::assignQueueNumber() berturut/terkunci -> menghasilkan queue_number 1 dan 2 tanpa duplikat, dan format tampilan #001, #002
}

public function test_midtrans_webhook_verifies_sha512_signature_and_rejects_tampered_payload(): void
{
    // POST /webhooks/midtrans dengan signature salah -> 403; signature SHA512 valid + transaction_status settlement -> status DIBAYAR, queue_number = 1, paid_at terisi
}

public function test_duplicate_midtrans_settlement_webhook_is_idempotent(): void
{
    // Kirim webhook settlement valid kedua kali untuk order yang sama -> tetap 200 OK, queue_number tetap 1, daily_queue_counters.last_number tetap 1
}

public function test_expire_unpaid_orders_command_marks_stale_orders_kedaluwarsa(): void
{
    // Order MENUNGGU_BAYAR & MENUNGGU_TUNAI dibuat 16 menit lalu (expiry 15 menit) -> php artisan orders:expire-unpaid mengubah status ke KEDALUWARSA dan queue_number tetap null
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/MidtransAndQueueNumberTest.php`
Expected: FAIL.

- [ ] **Step 3: Implementasikan `QueueNumberService`, `MidtransService`, `MidtransWebhookController`, & `ExpireUnpaidOrdersCommand`**

Gunakan `Http::fake()` di test untuk API charge Midtrans Core API QRIS (`payment_type = qris`), terapkan `DB::transaction()` + `DailyQueueCounter::lockForUpdate()` di `QueueNumberService::assignQueueNumber()`, validasi `hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey)` + kecocokan `gross_amount` di `MidtransService`, dan jadwalkan `orders:expire-unpaid` tiap menit di `routes/console.php`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/MidtransAndQueueNumberTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/ bootstrap/app.php routes/ tests/Feature/MidtransAndQueueNumberTest.php
git commit -m "feat: add Midtrans QRIS webhook atomic queue numbering and order expiry"
```

---

### Task 5: Layar Kasir — Identitas Kasir Jaga, Konfirmasi Tunai, Input Manual, & Fallback Non-Tunai

**Files:**
- Create: `app/Services/CashierDutyService.php`, `app/Services/CashierPaymentService.php`
- Create: `app/Http/Controllers/Cashier/CashierQueueController.php`, `CashierDutyController.php`, `CashierManualOrderController.php`
- Create: `app/Http/Requests/Cashier/SwitchDutyNameRequest.php`, `ConfirmCashPaymentRequest.php`, `ConfirmFallbackNonCashRequest.php`, `StoreManualOrderRequest.php`
- Create: `resources/js/Pages/Cashier/Dashboard.jsx`, `ManualOrderModal.jsx`, `resources/js/Components/AudioAlertToggle.jsx`
- Modify: `routes/web.php`
- Test: `tests/Feature/CashierOperationsTest.php`

**Interfaces:**
- Consumes: `CashierDutyLog`, `OrderCreationService`, `QueueNumberService`, `MidtransService`, `EnsureCashierOrOwner` (Task 1–4).
- Produces:
  - `CashierDutyService::getActiveCashierName(Request $request): ?string`
  - `CashierDutyService::switchDutyName(string $cashierName, Request $request): CashierDutyLog`
  - `CashierPaymentService::confirmCashPayment(Order $order, int $cashReceived, string $cashierName): Order`
  - `CashierPaymentService::confirmFallbackNonCash(Order $order, string $fallbackChannel, string $cashierName): Order`
  - `CashierPaymentService::createManualOrder(DiningTable $table, array $items, PaymentMethod $method, ?string $customerName, ?int $cashReceived, ?string $fallbackChannel, string $cashierName, User $cashierUser): Order`

- [ ] **Step 1: Write the failing test**

Buat `tests/Feature/CashierOperationsTest.php`:
```php
public function test_cashier_can_switch_duty_name_without_logout_and_logs_history(): void
{
    // Aksi konfirmasi/manual sebelum Nama Kasir Jaga diisi -> ditolak (422) dan diarahkan mengisi Nama Kasir Jaga
    // POST /kasir/duty-name "Rina", lalu ganti ke "Budi" (backup) -> tetap login sebagai akun kasir sama, baris "Rina" memiliki ended_at, baris "Budi" aktif
}

public function test_cashier_can_confirm_cash_and_compute_change_then_assign_queue(): void
{
    // Order MENUNGGU_TUNAI total 35000 -> kasir input cash_received 50000 -> change_amount = 15000, status DIBAYAR, queue_number terbit, cashier_name_snapshot = "Rina"
}

public function test_cashier_manual_order_supports_cash_qris_and_fallback_non_cash(): void
{
    // Input manual dengan qris_midtrans -> status MENUNGGU_BAYAR & mengembalikan payload QRIS untuk tampil di layar tablet
    // Input manual dengan manual_non_cash ("Transfer BCA") -> langsung DIBAYAR, queue_number terbit, payment method manual_non_cash
    // Mengalihkan order MENUNGGU_BAYAR saat gangguan ke manual_non_cash -> status DIBAYAR + tercatat di order_audit_logs
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/CashierOperationsTest.php`
Expected: FAIL.

- [ ] **Step 3: Implementasikan `CashierDutyService`, `CashierPaymentService`, Controllers, & UI Tablet `Cashier/Dashboard.jsx`**

Bangun layar kasir tablet *landscape* lengkap dengan polling `GET /kasir/poll` tiap `3–5 detik`, audio alert ketika ada antrian `DIBAYAR` baru, banner edit **Nama Kasir Jaga**, tab **Menunggu Tunai**, dan modal **Pesanan Manual** (beserta modal tampilan QRIS Midtrans dinamis di layar kasir saat memilih QRIS dan opsi darurat **Non-Tunai Cadangan**).

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/CashierOperationsTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/ resources/js/ routes/ tests/Feature/CashierOperationsTest.php
git commit -m "feat: add cashier duty name switching manual orders and fallback payments"
```

---

### Task 6: Cetak Thermal 58mm via RawBT, Validasi Pengantaran, & Toggle Menu Habis

**Files:**
- Create: `app/Services/ThermalReceiptFormatter.php`, `app/Services/KitchenPrintService.php`
- Create: `app/Http/Controllers/Cashier/CashierPrintController.php`, `CashierMenuAvailabilityController.php`
- Create: `resources/js/lib/rawbt.ts`, `resources/js/Components/ReceiptPreviewModal.jsx`
- Modify: `resources/js/Pages/Cashier/Dashboard.jsx`, `routes/web.php`
- Test: `tests/Unit/ThermalReceiptFormatterTest.php`, `tests/Feature/KitchenPrintAndDeliveryTest.php`

**Interfaces:**
- Consumes: `Order`, `OrderRefund`, `OrderAuditLog`, `SettingsService`, `MenuItem`, `CashierDutyService` (Task 1–5).
- Produces:
  - `ThermalReceiptFormatter::formatKitchenTicket(Order $order, bool $isReprint = false): string`
  - `ThermalReceiptFormatter::formatCancellationCorrection(Order $order, OrderRefund $refund): string`
  - `ThermalReceiptFormatter::formatCustomerReceipt(Order $order, array $storeSettings): string`
  - `KitchenPrintService::markPrintedToKitchen(Order $order, string $cashierName): Order`
  - `KitchenPrintService::recordReprint(Order $order, string $cashierName): OrderAuditLog`
  - `KitchenPrintService::markServed(Order $order, string $cashierName): Order`
  - `rawbt.ts`: `buildRawbtUrl(escPosPayload: string): string`, `sendToRawbt(escPosPayload: string): void`

- [ ] **Step 1: Write the failing test**

Buat `tests/Unit/ThermalReceiptFormatterTest.php` dan `tests/Feature/KitchenPrintAndDeliveryTest.php` mencakup Review Focus #4:
```php
// Unit: formatKitchenTicket() menghasilkan baris <= 32 karakter (kecuali ESC/POS control bytes), memuat "ANTRIAN #001", "MEJA 04" / "BUNGKUS / TAKEAWAY", jam lunas, qty x nama menu, catatan item, dan header "[CETAK ULANG]" saat $isReprint = true
// Unit: formatCancellationCorrection() memuat "[KOREKSI / BATAL ITEM]" & item batal; formatCustomerReceipt() memuat nama toko, item, total bersih, metode bayar, dan footer struk <= 32 karakter per baris
// Feature:
public function test_atomic_print_lock_blocks_duplicate_initial_kitchen_print(): void
{
    // Order DIBAYAR -> POST /kasir/orders/{id}/print-kitchen pertama berhasil (200) & status jadi DICETAK_DAPUR; panggilan kedua mengembalikan 409 Conflict dan menyarankan Cetak Ulang
}

public function test_reprint_logs_audit_and_mark_served_updates_status_and_timestamp(): void
{
    // POST /kasir/orders/{id}/reprint-kitchen -> creates order_audit_logs; POST /kasir/orders/{id}/mark-served -> SELESAI_DIANTAR & served_at terisi
}

public function test_cashier_can_toggle_menu_availability_but_cannot_edit_price(): void
{
    // PATCH /kasir/menus/{id}/toggle-availability -> membalik is_available; PUT /owner/menus/{id} -> 403
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Unit/ThermalReceiptFormatterTest.php tests/Feature/KitchenPrintAndDeliveryTest.php`
Expected: FAIL.

- [ ] **Step 3: Implementasikan `ThermalReceiptFormatter`, `KitchenPrintService`, `rawbt.ts`, & UI Cetak/Timer Kasir**

Pada `KitchenPrintService::markPrintedToKitchen()` gunakan `Order::whereKey($order->id)->where('status', OrderStatus::Dibayar)->update(...)` di dalam `DB::transaction()` agar penguncian cetak awal atomik. Pada `Dashboard.jsx`, urutkan antrian aktif dari `paid_at` terlama di atas, tampilkan timer berjalan + warna keterlambatan (`< 15m`, `>= 15m` kuning, `>= 25m` merah) + lencana jika pelanggan menekan *"Belum Datang"* / *"Sudah Diterima"*, serta sediakan pratinjau slip jika Bluetooth printer terputus.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Unit/ThermalReceiptFormatterTest.php tests/Feature/KitchenPrintAndDeliveryTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/ resources/js/ routes/ tests/
git commit -m "feat: add RawBT 58mm thermal printing atomic print lock and delivery tracking"
```

---

### Task 7: Pembatalan Pesanan Lunas (Penuh / Parsial) & Refund oleh Kasir

**Files:**
- Create: `app/Services/OrderRefundService.php`
- Create: `app/Http/Controllers/Cashier/CashierRefundController.php`
- Create: `app/Http/Requests/Cashier/StoreOrderRefundRequest.php`
- Create: `resources/js/Pages/Cashier/RefundModal.jsx`
- Modify: `resources/js/Pages/Cashier/Dashboard.jsx`, `resources/js/Pages/Customer/OrderStatus.jsx`, `routes/web.php`
- Test: `tests/Feature/OrderRefundTest.php`

**Interfaces:**
- Consumes: `Order`, `OrderItem`, `OrderRefund`, `OrderRefundItem`, `OrderAuditLog`, `ThermalReceiptFormatter` (Task 1, 5, 6).
- Produces:
  - `OrderRefundService::refundOrder(Order $order, array $itemsToCancel, RefundMethod $refundMethod, string $reason, string $cashierName): OrderRefund`

- [ ] **Step 1: Write the failing test**

Buat `tests/Feature/OrderRefundTest.php` mencakup Review Focus #4:
```php
public function test_partial_refund_updates_cancelled_qty_and_keeps_order_active(): void
{
    // Order DIBAYAR berisi 2x Nasi Goreng (20000) & 1x Es Teh (5000), total 45000
    // Kasir membatalkan 1x Nasi Goreng via cash_drawer alasan "Stok habis" -> cancelled_quantity = 1, refunded_amount = 20000, status order tetap DIBAYAR, order_refunds & order_audit_logs tercatat dengan cashier_name_snapshot
}

public function test_full_refund_transitions_order_to_dibatalkan_and_supports_owner_transfer(): void
{
    // Pembatalan sisa seluruh item via owner_transfer -> status order DIBATALKAN, refunded_amount = total_amount, owner_transfer_status = 'pending'
}

public function test_partial_refund_rejects_quantity_exceeding_remaining_items_or_missing_reason(): void
{
    // Batal qty 3 padahal sisa qty 1 -> 422; reason kosong -> 422; order MENUNGGU_BAYAR / KEDALUWARSA ditolak refund -> 422
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/OrderRefundTest.php`
Expected: FAIL.

- [ ] **Step 3: Implementasikan `OrderRefundService`, `CashierRefundController`, & `RefundModal.jsx`**

Jalankan `refundOrder()` di `DB::transaction()` dengan `lockForUpdate()` pada `Order` dan `OrderItem`. Jika order sudah berstatus `DICETAK_DAPUR` dan terjadi batal sebagian/penuh, respons JSON mengembalikan payload `[KOREKSI / BATAL ITEM]` dari `ThermalReceiptFormatter::formatCancellationCorrection()` agar kasir bisa mencetak slip koreksi ke dapur via RawBT.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/OrderRefundTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/ resources/js/ routes/ tests/Feature/OrderRefundTest.php
git commit -m "feat: add full and partial paid order cancellation and refund workflow"
```

---

### Task 8: Kas Keluar Laci & Tutup Kasir Harian

**Files:**
- Create: `app/Services/CashierExpenseService.php`, `app/Services/CashierClosingService.php`
- Create: `app/Http/Controllers/Cashier/CashierExpenseController.php`, `CashierClosingController.php`
- Create: `app/Http/Requests/Cashier/StoreDrawerExpenseRequest.php`, `StoreCashierClosingRequest.php`
- Create: `resources/js/Pages/Cashier/DrawerExpenses.jsx`, `Closing.jsx`
- Modify: `resources/js/Pages/Cashier/Dashboard.jsx`, `routes/web.php`
- Test: `tests/Feature/CashierExpenseAndClosingTest.php`

**Interfaces:**
- Consumes: `Expense`, `ExpenseCategory`, `CashierClosing`, `Order`, `Payment`, `OrderRefund`, `CashierDutyService` (Task 1, 5, 7).
- Produces:
  - `CashierExpenseService::recordDrawerExpense(int $categoryId, int $amount, string $description, string $cashierName, ?CarbonInterface $date = null): Expense`
  - `CashierClosingService::previewClosing(CarbonInterface $date): array`
  - `CashierClosingService::closeDay(CarbonInterface $date, int $actualCashCounted, string $cashierName, int $openingCash = 0, ?string $notes = null): CashierClosing`

- [ ] **Step 1: Write the failing test**

Buat `tests/Feature/CashierExpenseAndClosingTest.php` mencakup Review Focus #3:
```php
public function test_drawer_expense_saves_with_cashier_drawer_source_and_does_not_expose_owner_expenses(): void
{
    // POST /kasir/expenses -> tersimpan ke expenses dengan source = 'cashier_drawer' & cashier_name_snapshot
    // Kasir GET /owner/expenses -> 403
}

public function test_closing_formula_combines_cash_sales_drawer_refunds_and_drawer_expenses_accurately(): void
{
    // Hari ini: Penjualan Tunai 200000, QRIS Midtrans 150000, Non-Tunai Cadangan 50000
    // Refund tunai laci (cash_drawer) 20000, Refund transfer owner (owner_transfer) 30000 (tidak potong laci!)
    // Kas keluar laci (cashier_drawer) 25000, Pengeluaran owner langsung (owner_direct) 100000 (tidak potong laci!)
    // Opening cash = 50000 -> expected_cash_total = 50000 + 200000 - 20000 - 25000 = 205000
    // Kasir tutup dengan actual_cash_counted = 200000 -> difference_amount = -5000
}

public function test_cannot_submit_duplicate_closing_for_same_date(): void
{
    // Tutup kasir kedua di tanggal yang sama -> ditolak (422)
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/CashierExpenseAndClosingTest.php`
Expected: FAIL.

- [ ] **Step 3: Implementasikan `CashierExpenseService`, `CashierClosingService`, Controllers, & UI Kasir**

Pastikan query `previewClosing()` memfilter tegas tanggal kalender operasional (`paid_at`, `refunded_at`/`created_at`, `expense_date`), memisahkan `cash`, `qris_midtrans`, dan `manual_non_cash`, dan hanya mengurangi `expected_cash_total` dengan `refund_method = 'cash_drawer'` dan `expenses.source = 'cashier_drawer'`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/CashierExpenseAndClosingTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/ resources/js/ routes/ tests/Feature/CashierExpenseAndClosingTest.php
git commit -m "feat: implement cashier drawer petty cash and daily closing reconciliation"
```

---

### Task 9: Dashboard Pembukuan, Refund Transfer, Audit Log, & Ekspor Owner

**Files:**
- Create: `app/Services/OwnerReportService.php`
- Create: `app/Http/Controllers/Owner/OwnerDashboardController.php`, `OwnerExpenseController.php`, `OwnerRefundController.php`, `OwnerAuditController.php`, `OwnerAccountController.php`
- Create: `app/Http/Requests/Owner/StoreOwnerExpenseRequest.php`, `UpdateAccountPasswordRequest.php`
- Create: `resources/js/Pages/Owner/Dashboard.jsx`, `Expenses.jsx`, `Refunds.jsx`, `AuditLogs.jsx`, `Accounts.jsx`
- Modify: `routes/web.php`
- Test: `tests/Feature/OwnerReportingAndExportTest.php`

**Interfaces:**
- Consumes: `Order`, `OrderItem`, `Payment`, `OrderRefund`, `Expense`, `ExpenseCategory`, `CashierClosing`, `CashierDutyLog`, `OrderAuditLog`, `EnsureOwner` (Task 1–8).
- Produces:
  - `OwnerReportService::getSummary(CarbonInterface $from, CarbonInterface $to): array` (omzet kotor, total refund, omzet bersih per metode, rata-rata waktu antar dalam menit, menu terlaris, total pengeluaran terpadu, estimasi untung-rugi)
  - `OwnerReportService::markOwnerTransferRefundPaid(OrderRefund $refund, User $owner): OrderRefund`
  - `OwnerReportService::recordOwnerExpense(int $categoryId, int $amount, string $description, CarbonInterface $date, User $owner, ?UploadedFile $receipt = null): Expense`
  - `OwnerReportService::exportCsv(string $type, CarbonInterface $from, CarbonInterface $to): StreamedResponse`

- [ ] **Step 1: Write the failing test**

Buat `tests/Feature/OwnerReportingAndExportTest.php` mencakup Review Focus #3 dan #5:
```php
public function test_owner_report_excludes_duplicate_expenses_and_separates_refund_methods(): void
{
    // Transaksi: Tunai 100000, QRIS 80000, Fallback 20000 (Omzet kotor = 200000)
    // Refund: cash_drawer 10000, owner_transfer 30000 -> Omzet bersih = 160000
    // Pengeluaran: 1 cashier_drawer 15000 + 1 owner_direct 35000 -> Total pengeluaran = 50000, Estimasi untung-rugi = 110000
    // Rata-rata waktu antar dihitung akurat dari selisih paid_at -> served_at
}

public function test_owner_can_mark_owner_transfer_refund_paid_and_export_csv(): void
{
    // POST /owner/expenses (owner_direct + lampiran nota opsional) -> tersimpan dengan source = 'owner_direct'
    // PATCH /owner/refunds/{id}/mark-transferred -> owner_transfer_status = 'transferred'
    // PUT /owner/accounts/{cashierId}/password -> memperbarui sandi akun kasir
    // GET /owner/exports?type=income&from=...&to=... -> HTTP 200, Content-Type text/csv
}

public function test_cashier_cannot_access_owner_reports_or_exports(): void
{
    // Kasir GET /owner/dashboard, /owner/expenses, /owner/audit-logs, /owner/exports -> semua 403
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test tests/Feature/OwnerReportingAndExportTest.php`
Expected: FAIL.

- [ ] **Step 3: Implementasikan `OwnerReportService`, Controllers Owner, & Halaman React Owner**

Bangun `OwnerReportService` dengan query agregasi bersih, ekspor CSV streaming kompatibel Excel Indonesia (BOM UTF-8), tampilan `Refunds.jsx` untuk memantau refund `owner_transfer`, `Expenses.jsx` menampilkan jelas badge sumber `Laci Kasir` vs `Langsung Owner`, `AuditLogs.jsx` menggabungkan `order_audit_logs` & `cashier_duty_logs`, serta `Accounts.jsx` untuk manajemen kata sandi akun Owner & Kasir.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test tests/Feature/OwnerReportingAndExportTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/ resources/js/ routes/ tests/Feature/OwnerReportingAndExportTest.php
git commit -m "feat: add owner financial reports unified expenses audit logs and CSV export"
```

---

### Task 10: Pengujian Integrasi End-to-End, Polish UX, & Panduan Setup Operasional

**Files:**
- Create: `tests/Feature/EndToEndOperationalFlowTest.php`
- Create: `docs/OPERATIONAL-SETUP.md`
- Modify: `resources/js/Pages/Customer/Menu.jsx`, `resources/js/Pages/Customer/OrderStatus.jsx`, `resources/js/Pages/Cashier/Dashboard.jsx` (perapihan responsif sentuh mobile/tablet & pesan error ramah bahasa Indonesia)

**Interfaces:**
- Consumes: Seluruh layanan dan rute dari Task 1–9.
- Produces: Suite regresi End-to-End menyeluruh & panduan instalasi operasional di tempat makan.

- [ ] **Step 1: Write the failing test**

Buat `tests/Feature/EndToEndOperationalFlowTest.php` yang mensimulasikan 1 hari operasional penuh (`10:00–22:00`):
```php
public function test_full_day_operational_flow_from_qr_to_owner_profit_loss(): void
{
    // 1. Pelanggan A scan QR Meja 01 bayar QRIS Midtrans (webhook valid) -> #001
    // 2. Pelanggan B scan QR Takeaway kasir bayar Tunai di kasir -> #002
    // 3. Kasir ganti nama jaga "Rina" -> "Sari" (backup), cetak #001 & #002, layani #001 & #002
    // 4. Pada #002 kasir lakukan batal sebagian 1 item via cash_drawer, lalu input Kas Keluar Laci
    // 5. Pelanggan C pesan manual via fallback Non-Tunai Cadangan -> #003
    // 6. Kasir Tutup Kasir Harian -> selisih = 0 -> Owner dashboard menampilkan omzet bersih, pengeluaran terpadu, & laba-rugi harian akurat
}
```

- [ ] **Step 2: Run test to verify it passes / catch integration gaps**

Run: `php artisan test tests/Feature/EndToEndOperationalFlowTest.php`
Expected: PASS (perbaiki jika ditemukan ketidaksesuaian antar modul).

- [ ] **Step 3: Susun `docs/OPERATIONAL-SETUP.md` & lakukan polish UX + build aset produksi**

Tulis `docs/OPERATIONAL-SETUP.md` berisi langkah praktis: konfigurasi `.env` & Midtrans webhook URL, aktivasi cron scheduler Laravel (`orders:expire-unpaid`), pemasangan & pairing printer thermal 58mm di **RawBT** tablet Android, serta pengujian cetak kertas pertama. Rapikan tampilan tombol besar di tablet kasir dan keranjang HP pelanggan.

- [ ] **Step 4: Jalankan seluruh suite test dan build frontend produksi**

Run:
`php artisan test`
`npm run build`
Expected: Seluruh test suite PASS (`0 failed`) dan `npm run build` selesai tanpa error.

- [ ] **Step 5: Commit**

```bash
git add docs/OPERATIONAL-SETUP.md resources/js/ tests/Feature/EndToEndOperationalFlowTest.php
git commit -m "chore: add end-to-end operational test UX polish and deployment guide"
```

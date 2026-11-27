<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\TableType;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Models\OrderRefundItem;
use App\Models\Payment;
use App\Services\ThermalReceiptFormatter;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class ThermalReceiptFormatterTest extends TestCase
{
    public function test_format_kitchen_ticket_for_dine_in_respects_32_columns_and_wraps_long_text(): void
    {
        $formatter = new ThermalReceiptFormatter;

        $table = new DiningTable([
            'kode_unik' => 'meja-04',
            'nama' => 'Meja 04',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $payment = new Payment([
            'method' => PaymentMethod::QrisMidtrans,
            'status' => PaymentStatus::Paid,
            'amount' => 75000,
        ]);

        $activeItem = new OrderItem([
            'menu_name_snapshot' => 'Nasi Goreng Spesial Komplit Dengan Telur Mata Sapi',
            'unit_price_snapshot' => 25000,
            'quantity' => 2,
            'cancelled_quantity' => 0,
            'subtotal' => 50000,
            'notes' => 'tidak pedas sama sekali dan pisahkan sambalnya ya kak',
        ]);
        $activeItem->id = 1;

        $partialCancelledItem = new OrderItem([
            'menu_name_snapshot' => 'Es Teh Manis',
            'unit_price_snapshot' => 5000,
            'quantity' => 3,
            'cancelled_quantity' => 1,
            'subtotal' => 15000,
            'notes' => null,
        ]);
        $partialCancelledItem->id = 2;

        $fullyCancelledItem = new OrderItem([
            'menu_name_snapshot' => 'Kerupuk Udang',
            'unit_price_snapshot' => 10000,
            'quantity' => 1,
            'cancelled_quantity' => 1,
            'subtotal' => 10000,
            'notes' => null,
        ]);
        $fullyCancelledItem->id = 3;

        $unbrokenItem = new OrderItem([
            'menu_name_snapshot' => 'MenuSuperDuperPanjangTanpaSpasiYangMelebihiTigaPuluhDuaKolom',
            'unit_price_snapshot' => 1000,
            'quantity' => 1,
            'cancelled_quantity' => 0,
            'subtotal' => 1000,
            'notes' => null,
        ]);
        $unbrokenItem->id = 4;

        $order = new Order([
            'order_code' => 'ASF-261126-ABCDEF',
            'order_type' => TableType::DineIn,
            'customer_name' => 'Andi Wijaya — Meja Pojok Dekat Jendela',
            'queue_number' => 1,
            'status' => OrderStatus::Dibayar,
            'total_amount' => 76000,
            'refunded_amount' => 15000,
            'cashier_name_snapshot' => 'Rina',
            'paid_at' => CarbonImmutable::parse('2026-11-26 12:14:00', 'Asia/Jakarta'),
        ]);
        $order->setRelation('diningTable', $table);
        $order->setRelation('latestPayment', $payment);
        $order->setRelation('items', collect([
            $unbrokenItem,
            $fullyCancelledItem,
            $partialCancelledItem,
            $activeItem,
        ]));

        $payload = $formatter->formatKitchenTicket($order, false);
        $encoded = json_encode($payload, JSON_THROW_ON_ERROR);
        $this->assertNotSame('', $encoded);

        $stripped = ThermalReceiptFormatter::stripEscPos($payload);
        $this->assertLinesWithin32Columns($stripped);

        $this->assertStringNotContainsString('[CETAK ULANG]', $stripped);
        $this->assertStringContainsString('ANTRIAN #001', $stripped);
        $this->assertStringContainsString('MEJA 04', $stripped);
        $this->assertStringContainsString('26/11/2026', $stripped);
        $this->assertStringContainsString('12:14', $stripped);
        $this->assertStringContainsString('ASF-261126-ABCDEF', $stripped);
        $this->assertStringContainsString('Andi Wijaya - Meja Pojok', $stripped);
        $this->assertStringContainsString('2x Nasi Goreng Spesial', $stripped);
        $this->assertStringContainsString('tidak pedas', $stripped);
        $this->assertStringContainsString('2x Es Teh Manis', $stripped);
        $this->assertStringNotContainsString('3x Es Teh Manis', $stripped);
        $this->assertStringNotContainsString('Kerupuk Udang', $stripped);
        $this->assertStringContainsString('Dikonfirmasi: Rina (QRIS)', $stripped);
    }

    public function test_format_kitchen_ticket_reprint_for_takeaway_includes_reprint_header_and_strips_cut_cleanly(): void
    {
        $formatter = new ThermalReceiptFormatter;

        $table = new DiningTable([
            'kode_unik' => 'takeaway',
            'nama' => 'Kasir - Bungkus',
            'tipe' => TableType::Takeaway,
            'is_active' => true,
        ]);

        $payment = new Payment([
            'method' => PaymentMethod::ManualNonCash,
            'fallback_channel' => 'EDC',
            'status' => PaymentStatus::Paid,
            'amount' => 25000,
        ]);

        $item = new OrderItem([
            'menu_name_snapshot' => 'Ayam Bakar Madu',
            'unit_price_snapshot' => 25000,
            'quantity' => 1,
            'cancelled_quantity' => 0,
            'subtotal' => 25000,
        ]);
        $item->id = 1;

        $order = new Order([
            'order_code' => 'ASF-261126-TAKE01',
            'order_type' => TableType::Takeaway,
            'customer_name' => null,
            'queue_number' => 14,
            'status' => OrderStatus::DicetakDapur,
            'total_amount' => 25000,
            'refunded_amount' => 0,
            'cashier_name_snapshot' => null,
            'paid_at' => CarbonImmutable::parse('2026-11-26 14:30:00', 'Asia/Jakarta'),
        ]);
        $order->setRelation('diningTable', $table);
        $order->setRelation('latestPayment', $payment);
        $order->setRelation('items', collect([$item]));

        $payload = $formatter->formatKitchenTicket($order, true);
        $stripped = ThermalReceiptFormatter::stripEscPos($payload);

        $this->assertLinesWithin32Columns($stripped);
        $this->assertStringContainsString('[CETAK ULANG]', $stripped);
        $this->assertStringContainsString('ANTRIAN #014', $stripped);
        $this->assertStringContainsString('BUNGKUS / TAKEAWAY', $stripped);
        $this->assertStringContainsString('Dikonfirmasi: Mandiri QR (EDC)', $stripped);
        $this->assertFalse(str_ends_with($stripped, 'A'), 'GS V A cut command must not leave stray A character.');
    }

    public function test_format_cancellation_correction_includes_header_cancelled_items_reason_and_cashier(): void
    {
        $formatter = new ThermalReceiptFormatter;

        $table = new DiningTable([
            'kode_unik' => 'meja-02',
            'nama' => 'Meja 02',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $order = new Order([
            'order_code' => 'ASF-261126-CORR01',
            'order_type' => TableType::DineIn,
            'customer_name' => 'Siti',
            'queue_number' => 4,
            'status' => OrderStatus::DicetakDapur,
        ]);
        $order->setRelation('diningTable', $table);

        $orderItem1 = new OrderItem(['menu_name_snapshot' => 'Nasi Ayam Geprek Sambal Matah']);
        $orderItem1->id = 10;
        $orderItem2 = new OrderItem(['menu_name_snapshot' => 'Es Jeruk']);
        $orderItem2->id = 11;

        $refundItem1 = new OrderRefundItem([
            'order_item_id' => 10,
            'cancelled_quantity' => 2,
            'refund_amount' => 44000,
        ]);
        $refundItem1->id = 1;
        $refundItem1->setRelation('orderItem', $orderItem1);

        $refundItem2 = new OrderRefundItem([
            'order_item_id' => 11,
            'cancelled_quantity' => 1,
            'refund_amount' => 7000,
        ]);
        $refundItem2->id = 2;
        $refundItem2->setRelation('orderItem', $orderItem2);

        $refund = new OrderRefund([
            'reason' => 'Stok ayam geprek habis di dapur pada jam makan siang',
            'cashier_name_snapshot' => 'Budi',
            'created_at' => CarbonImmutable::parse('2026-11-26 13:05:00', 'Asia/Jakarta'),
        ]);
        $refund->setRelation('items', collect([$refundItem2, $refundItem1]));

        $payload = $formatter->formatCancellationCorrection($order, $refund);
        $encoded = json_encode($payload, JSON_THROW_ON_ERROR);
        $this->assertNotSame('', $encoded);

        $stripped = ThermalReceiptFormatter::stripEscPos($payload);
        $this->assertLinesWithin32Columns($stripped);

        $this->assertStringContainsString('[KOREKSI / BATAL ITEM]', $stripped);
        $this->assertStringContainsString('ANTRIAN #004', $stripped);
        $this->assertStringContainsString('MEJA 02', $stripped);
        $this->assertStringContainsString('ITEM DIBATALKAN:', $stripped);
        $this->assertStringContainsString('- 2x Nasi Ayam Geprek', $stripped);
        $this->assertStringContainsString('- 1x Es Jeruk', $stripped);
        $this->assertStringContainsString('Alasan: Stok ayam geprek habis', $stripped);
        $this->assertStringContainsString('Kasir : Budi', $stripped);
    }

    public function test_format_customer_receipt_supports_cash_refund_and_fallback_within_32_columns(): void
    {
        $formatter = new ThermalReceiptFormatter;

        $table = new DiningTable([
            'kode_unik' => 'meja-04',
            'nama' => 'Meja 04',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $cashPayment = new Payment([
            'method' => PaymentMethod::Cash,
            'status' => PaymentStatus::Paid,
            'amount' => 65000,
            'cash_received' => 100000,
            'change_amount' => 35000,
        ]);

        $item1 = new OrderItem([
            'menu_name_snapshot' => 'Nasi Goreng Spesial',
            'unit_price_snapshot' => 25000,
            'quantity' => 2,
            'cancelled_quantity' => 0,
            'subtotal' => 50000,
        ]);
        $item1->id = 1;

        $item2 = new OrderItem([
            'menu_name_snapshot' => 'Es Campur',
            'unit_price_snapshot' => 15000,
            'quantity' => 1,
            'cancelled_quantity' => 1,
            'subtotal' => 15000,
        ]);
        $item2->id = 2;

        $cashOrder = new Order([
            'order_code' => 'ASF-261126-RCPT01',
            'order_type' => TableType::DineIn,
            'customer_name' => 'Andi',
            'queue_number' => 7,
            'status' => OrderStatus::SelesaiDiantar,
            'total_amount' => 65000,
            'refunded_amount' => 15000,
            'cashier_name_snapshot' => 'Rina',
            'paid_at' => CarbonImmutable::parse('2026-11-26 12:14:00', 'Asia/Jakarta'),
        ]);
        $cashOrder->setRelation('diningTable', $table);
        $cashOrder->setRelation('latestPayment', $cashPayment);
        $cashOrder->setRelation('items', collect([$item1, $item2]));

        $cashPayload = $formatter->formatCustomerReceipt($cashOrder, [
            'store_name' => 'Warung Asfarzah Nusantara',
            'receipt_footer' => 'Terima kasih sudah berkunjung ke Warung Asfarzah!',
        ]);
        $encoded = json_encode($cashPayload, JSON_THROW_ON_ERROR);
        $this->assertNotSame('', $encoded);

        $cashStripped = ThermalReceiptFormatter::stripEscPos($cashPayload);
        $this->assertLinesWithin32Columns($cashStripped);

        $this->assertStringContainsString('Warung Asfarzah', $cashStripped);
        $this->assertStringContainsString('Antrian: #007', $cashStripped);
        $this->assertStringContainsString('2x Nasi Goreng Spesial', $cashStripped);
        $this->assertStringContainsString('(Batal 1x)', $cashStripped);
        $this->assertStringContainsString('Subtotal', $cashStripped);
        $this->assertStringContainsString('Refund', $cashStripped);
        $this->assertStringContainsString('-Rp 15.000', $cashStripped);
        $this->assertStringContainsString('TOTAL BERSIH', $cashStripped);
        $this->assertStringContainsString('Rp 50.000', $cashStripped);
        $this->assertStringContainsString('Bayar  : Tunai', $cashStripped);
        $this->assertStringContainsString('Tunai Diterima', $cashStripped);
        $this->assertStringContainsString('Rp 100.000', $cashStripped);
        $this->assertStringContainsString('Kembalian', $cashStripped);
        $this->assertStringContainsString('Rp 35.000', $cashStripped);
        $this->assertStringContainsString('Terima kasih', $cashStripped);

        $fallbackPayment = new Payment([
            'method' => PaymentMethod::ManualNonCash,
            'fallback_channel' => 'Transfer BCA',
            'status' => PaymentStatus::Paid,
            'amount' => 50000,
        ]);

        $fallbackOrder = new Order([
            'order_code' => 'ASF-261126-RCPT02',
            'order_type' => TableType::Takeaway,
            'customer_name' => null,
            'queue_number' => 8,
            'status' => OrderStatus::Dibayar,
            'total_amount' => 50000,
            'refunded_amount' => 0,
            'cashier_name_snapshot' => 'Sari',
            'paid_at' => CarbonImmutable::parse('2026-11-26 12:45:00', 'Asia/Jakarta'),
        ]);
        $fallbackOrder->setRelation('latestPayment', $fallbackPayment);
        $fallbackOrder->setRelation('items', collect([$item1]));

        $fallbackPayload = $formatter->formatCustomerReceipt($fallbackOrder, [
            'store_name' => 'Warung Asfarzah',
            'receipt_footer' => '',
        ]);
        $fallbackStripped = ThermalReceiptFormatter::stripEscPos($fallbackPayload);
        $this->assertLinesWithin32Columns($fallbackStripped);

        $this->assertStringContainsString('Non-Tunai Cadangan', $fallbackStripped);
        $this->assertStringContainsString('Kanal  : Transfer BCA', $fallbackStripped);
        $this->assertStringNotContainsString('Tunai Diterima', $fallbackStripped);
        $this->assertStringNotContainsString('Refund', $fallbackStripped);
    }

    public function test_formatter_omits_emoji_only_labels_and_preserves_carbon_timezone(): void
    {
        $formatter = new ThermalReceiptFormatter;

        $table = new DiningTable([
            'kode_unik' => 'meja-05',
            'nama' => 'Meja 05',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $payment = new Payment([
            'method' => PaymentMethod::ManualNonCash,
            'fallback_channel' => '💳✨',
            'status' => PaymentStatus::Paid,
            'amount' => 20000,
        ]);

        $item = new OrderItem([
            'menu_name_snapshot' => 'Soto Ayam',
            'unit_price_snapshot' => 20000,
            'quantity' => 1,
            'cancelled_quantity' => 0,
            'subtotal' => 20000,
        ]);
        $item->id = 1;

        $mutablePaidAt = Carbon::parse('2026-11-26 05:15:00', 'UTC');
        $order = new class extends Order
        {
            public ?Carbon $fixedPaidAt = null;

            public function getAttribute($key)
            {
                if ($key === 'paid_at') {
                    return $this->fixedPaidAt;
                }

                return parent::getAttribute($key);
            }
        };
        $order->fill([
            'order_code' => 'ASF-261126-EMOJI1',
            'order_type' => TableType::DineIn,
            'customer_name' => '😀🎉',
            'queue_number' => 9,
            'status' => OrderStatus::Dibayar,
            'total_amount' => 20000,
            'refunded_amount' => 0,
            'cashier_name_snapshot' => 'Rina',
        ]);
        $order->fixedPaidAt = $mutablePaidAt;
        $order->setRelation('diningTable', $table);
        $order->setRelation('latestPayment', $payment);
        $order->setRelation('items', collect([$item]));

        $kitchenStripped = ThermalReceiptFormatter::stripEscPos($formatter->formatKitchenTicket($order, false));
        $receiptStripped = ThermalReceiptFormatter::stripEscPos($formatter->formatCustomerReceipt($order, [
            'store_name' => 'Warung Asfarzah',
            'receipt_footer' => '',
        ]));

        $this->assertStringNotContainsString('Nama:', $kitchenStripped);
        $this->assertStringNotContainsString('Nama   :', $receiptStripped);
        $this->assertStringNotContainsString('Kanal  :', $receiptStripped);
        $this->assertStringContainsString('12:15', $kitchenStripped);
        $this->assertSame('UTC', $mutablePaidAt->timezoneName);

        $refundItem = new OrderRefundItem([
            'order_item_id' => 1,
            'cancelled_quantity' => 1,
            'refund_amount' => 20000,
        ]);
        $refundItem->id = 1;
        $refundItem->setRelation('orderItem', $item);

        $mutableRefundAt = Carbon::parse('2026-11-26 05:30:00', 'UTC');
        $refund = new class extends OrderRefund
        {
            public ?Carbon $fixedCreatedAt = null;

            public function getAttribute($key)
            {
                if ($key === 'created_at') {
                    return $this->fixedCreatedAt;
                }

                return parent::getAttribute($key);
            }
        };
        $refund->fill([
            'reason' => 'Batal',
            'cashier_name_snapshot' => 'Rina',
        ]);
        $refund->fixedCreatedAt = $mutableRefundAt;
        $refund->setRelation('items', collect([$refundItem]));

        $correctionStripped = ThermalReceiptFormatter::stripEscPos(
            $formatter->formatCancellationCorrection($order, $refund)
        );
        $this->assertStringNotContainsString('Nama:', $correctionStripped);
        $this->assertStringContainsString('12:30', $correctionStripped);
        $this->assertSame('UTC', $mutableRefundAt->timezoneName);
    }

    private function assertLinesWithin32Columns(string $strippedText): void
    {
        $lines = explode("\n", $strippedText);
        $this->assertNotEmpty($lines);

        foreach ($lines as $index => $line) {
            $this->assertLessThanOrEqual(
                32,
                mb_strlen($line, 'UTF-8'),
                "Line #{$index} exceeds 32 UTF-8 chars: [{$line}]"
            );
            $this->assertLessThanOrEqual(
                32,
                strlen($line),
                "Line #{$index} exceeds 32 bytes: [{$line}]"
            );
        }
    }
}

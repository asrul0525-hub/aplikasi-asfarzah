<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\TableType;
use App\Models\Order;
use App\Models\OrderRefund;

class ThermalReceiptFormatter
{
    public const LINE_WIDTH = 32;

    public const ESC_INIT = "\x1B\x40";

    public const ESC_ALIGN_LEFT = "\x1B\x61\x00";

    public const ESC_ALIGN_CENTER = "\x1B\x61\x01";

    public const ESC_BOLD_ON = "\x1B\x45\x01";

    public const ESC_BOLD_OFF = "\x1B\x45\x00";

    public const GS_SIZE_NORMAL = "\x1D\x21\x00";

    public const GS_SIZE_DOUBLE_HEIGHT = "\x1D\x21\x01";

    public const GS_FEED_CUT = "\n\n\n\x1D\x56\x41\x00";

    /**
     * Format a 32-column ESC/POS kitchen ticket (supports initial print and reprint).
     */
    public function formatKitchenTicket(Order $order, bool $isReprint = false): string
    {
        $order->loadMissing(['diningTable', 'items', 'latestPayment']);

        $location = $this->resolveLocation($order);
        $queueLabel = QueueNumberService::formatQueueNumber($order->queue_number) ?? '#---';
        $paidAt = ($order->paid_at ?? $order->created_at ?? now())->copy()->timezone('Asia/Jakarta');

        $out = self::ESC_INIT;

        if ($isReprint) {
            $out .= self::ESC_ALIGN_CENTER.self::ESC_BOLD_ON;
            $out .= $this->linesToBlock($this->wrapText('[CETAK ULANG]'));
            $out .= self::ESC_BOLD_OFF.self::ESC_ALIGN_LEFT;
        }

        $out .= $this->divider('=');
        $out .= self::ESC_ALIGN_CENTER.self::ESC_BOLD_ON.self::GS_SIZE_DOUBLE_HEIGHT;
        $out .= $this->linesToBlock($this->wrapText("ANTRIAN {$queueLabel}"));
        $out .= $this->linesToBlock($this->wrapText($location));
        $out .= self::GS_SIZE_NORMAL.self::ESC_BOLD_OFF.self::ESC_ALIGN_LEFT;
        $out .= $this->divider('=');

        $out .= "Tgl : {$paidAt->format('d/m/Y')}  Jam : {$paidAt->format('H:i')}\n";
        $out .= $this->linesToBlock($this->wrapPrefixed('Kode: ', (string) $order->order_code, '      '));

        $customerName = $this->normalizeText((string) ($order->customer_name ?? ''));
        if ($customerName !== '') {
            $out .= $this->linesToBlock($this->wrapPrefixed('Nama: ', $customerName, '      '));
        }

        $out .= $this->divider('-');

        foreach ($order->items->sortBy('id') as $item) {
            $activeQty = max(0, (int) $item->quantity - (int) $item->cancelled_quantity);
            if ($activeQty <= 0) {
                continue;
            }

            $menuName = $this->normalizeText((string) $item->menu_name_snapshot) ?: 'Menu';
            $out .= $this->linesToBlock($this->wrapPrefixed("{$activeQty}x ", $menuName, '   '));

            $notes = $this->normalizeText((string) ($item->notes ?? ''));
            if ($notes !== '') {
                $out .= $this->linesToBlock($this->wrapPrefixed('   * ', $notes, '     '));
            }
        }

        $out .= $this->divider('-');

        $cashier = $this->normalizeText((string) ($order->cashier_name_snapshot ?: 'Mandiri QR')) ?: 'Mandiri QR';
        $methodLabel = $this->resolveKitchenPaymentLabel($order);
        $out .= $this->linesToBlock($this->wrapPrefixed('Dikonfirmasi: ', "{$cashier} ({$methodLabel})", '  '));

        $out .= str_repeat('=', self::LINE_WIDTH);
        $out .= self::GS_FEED_CUT;

        return $out;
    }

    /**
     * Format a 32-column ESC/POS kitchen correction slip after item cancellation/refund.
     */
    public function formatCancellationCorrection(Order $order, OrderRefund $refund): string
    {
        $order->loadMissing(['diningTable']);
        $refund->loadMissing(['items.orderItem']);

        $location = $this->resolveLocation($order);
        $queueLabel = QueueNumberService::formatQueueNumber($order->queue_number) ?? '#---';
        $refundAt = ($refund->created_at ?? now())->copy()->timezone('Asia/Jakarta');

        $out = self::ESC_INIT;
        $out .= self::ESC_ALIGN_CENTER.self::ESC_BOLD_ON.self::GS_SIZE_DOUBLE_HEIGHT;
        $out .= $this->linesToBlock($this->wrapText('[KOREKSI / BATAL ITEM]'));
        $out .= self::GS_SIZE_NORMAL.self::ESC_BOLD_OFF.self::ESC_ALIGN_LEFT;
        $out .= $this->divider('=');

        $out .= self::ESC_ALIGN_CENTER.self::ESC_BOLD_ON;
        $out .= $this->linesToBlock($this->wrapText("ANTRIAN {$queueLabel}"));
        $out .= $this->linesToBlock($this->wrapText($location));
        $out .= self::ESC_BOLD_OFF.self::ESC_ALIGN_LEFT;
        $out .= $this->divider('=');

        $out .= "Tgl : {$refundAt->format('d/m/Y')}  Jam : {$refundAt->format('H:i')}\n";
        $out .= $this->linesToBlock($this->wrapPrefixed('Kode: ', (string) $order->order_code, '      '));

        $customerName = $this->normalizeText((string) ($order->customer_name ?? ''));
        if ($customerName !== '') {
            $out .= $this->linesToBlock($this->wrapPrefixed('Nama: ', $customerName, '      '));
        }

        $out .= $this->divider('-');
        $out .= "ITEM DIBATALKAN:\n";

        foreach ($refund->items->sortBy('id') as $refundItem) {
            $menuName = $this->normalizeText((string) ($refundItem->orderItem?->menu_name_snapshot ?: 'Menu')) ?: 'Menu';
            $out .= $this->linesToBlock(
                $this->wrapPrefixed("- {$refundItem->cancelled_quantity}x ", $menuName, '  ')
            );
        }

        $out .= $this->divider('-');

        $reason = $this->normalizeText((string) $refund->reason) ?: '-';
        $cashier = $this->normalizeText((string) $refund->cashier_name_snapshot) ?: '-';

        $out .= $this->linesToBlock($this->wrapPrefixed('Alasan: ', $reason, '        '));
        $out .= $this->linesToBlock($this->wrapPrefixed('Kasir : ', $cashier, '        '));

        $out .= str_repeat('=', self::LINE_WIDTH);
        $out .= self::GS_FEED_CUT;

        return $out;
    }

    /**
     * Format a 32-column ESC/POS customer receipt with line prices, refund net totals, and payment info.
     *
     * @param  array<string, mixed>  $storeSettings
     */
    public function formatCustomerReceipt(Order $order, array $storeSettings): string
    {
        $order->loadMissing(['diningTable', 'items', 'latestPayment']);

        $storeName = $this->normalizeText((string) ($storeSettings['store_name'] ?? 'Warung Asfarzah')) ?: 'Warung Asfarzah';
        $location = $this->resolveLocation($order);
        $queueLabel = QueueNumberService::formatQueueNumber($order->queue_number);
        $paidAt = ($order->paid_at ?? $order->created_at ?? now())->copy()->timezone('Asia/Jakarta');

        $out = self::ESC_INIT;
        $out .= self::ESC_ALIGN_CENTER.self::ESC_BOLD_ON.self::GS_SIZE_DOUBLE_HEIGHT;
        $out .= $this->linesToBlock($this->wrapText($storeName));
        $out .= self::GS_SIZE_NORMAL.self::ESC_BOLD_OFF.self::ESC_ALIGN_LEFT;
        $out .= $this->divider('=');

        if ($queueLabel !== null) {
            $out .= $this->linesToBlock($this->wrapPrefixed('Antrian: ', $queueLabel, '         '));
        }

        $out .= $this->linesToBlock($this->wrapPrefixed('Kode   : ', (string) $order->order_code, '         '));
        $out .= $this->linesToBlock($this->wrapPrefixed('Lokasi : ', $location, '         '));
        $out .= "Tgl    : {$paidAt->format('d/m/Y H:i')} WIB\n";

        $customerName = $this->normalizeText((string) ($order->customer_name ?? ''));
        if ($customerName !== '') {
            $out .= $this->linesToBlock($this->wrapPrefixed('Nama   : ', $customerName, '         '));
        }

        $out .= $this->divider('-');

        foreach ($order->items->sortBy('id') as $item) {
            $menuName = $this->normalizeText((string) $item->menu_name_snapshot) ?: 'Menu';
            $out .= $this->linesToBlock($this->wrapPrefixed("{$item->quantity}x ", $menuName, '   '));
            $out .= $this->formatTwoColumns(
                '  @'.$this->formatRupiah((int) $item->unit_price_snapshot),
                $this->formatRupiah((int) $item->subtotal)
            );

            if ((int) $item->cancelled_quantity > 0) {
                $out .= "  (Batal {$item->cancelled_quantity}x)\n";
            }
        }

        $out .= $this->divider('-');

        $totalAmount = (int) $order->total_amount;
        $refundedAmount = (int) $order->refunded_amount;
        $netAmount = max(0, $totalAmount - $refundedAmount);

        if ($refundedAmount > 0) {
            $out .= $this->formatTwoColumns('Subtotal', $this->formatRupiah($totalAmount));
            $out .= $this->formatTwoColumns('Refund', '-'.$this->formatRupiah($refundedAmount));
        }

        $out .= self::ESC_BOLD_ON;
        $out .= $this->formatTwoColumns('TOTAL BERSIH', $this->formatRupiah($netAmount));
        $out .= self::ESC_BOLD_OFF;
        $out .= $this->divider('-');

        $payment = $order->latestPayment;
        $paymentMethodLabel = match ($payment?->method) {
            PaymentMethod::Cash => 'Tunai',
            PaymentMethod::QrisMidtrans => 'QRIS Midtrans',
            PaymentMethod::ManualNonCash => 'Non-Tunai Cadangan',
            default => 'Lunas',
        };

        $out .= $this->linesToBlock($this->wrapPrefixed('Bayar  : ', $paymentMethodLabel, '         '));

        $fallbackChannel = $payment?->method === PaymentMethod::ManualNonCash
            ? $this->normalizeText((string) ($payment->fallback_channel ?? ''))
            : '';
        if ($fallbackChannel !== '') {
            $out .= $this->linesToBlock(
                $this->wrapPrefixed('Kanal  : ', $fallbackChannel, '         ')
            );
        }

        if ($payment?->method === PaymentMethod::Cash && $payment->cash_received !== null) {
            $out .= $this->formatTwoColumns('Tunai Diterima', $this->formatRupiah((int) $payment->cash_received));
            $out .= $this->formatTwoColumns('Kembalian', $this->formatRupiah((int) ($payment->change_amount ?? 0)));
        }

        $cashier = $this->normalizeText((string) ($order->cashier_name_snapshot ?: 'Mandiri QR')) ?: 'Mandiri QR';
        $out .= $this->linesToBlock($this->wrapPrefixed('Kasir  : ', $cashier, '         '));

        $out .= str_repeat('=', self::LINE_WIDTH);

        $footer = $this->normalizeText((string) ($storeSettings['receipt_footer'] ?? ''));
        if ($footer !== '') {
            $out .= "\n".self::ESC_ALIGN_CENTER;
            $out .= $this->linesToBlock($this->wrapText($footer));
            $out .= self::ESC_ALIGN_LEFT;
        }

        $out .= self::GS_FEED_CUT;

        return $out;
    }

    /**
     * Strip ESC/POS control sequences for human preview and 32-column validation.
     */
    public static function stripEscPos(string $payload): string
    {
        // Strip 4-byte GS V A n cut command BEFORE 3-byte GS V m so trailing 'A' byte is never left behind.
        $cleaned = preg_replace('/\x1D\x56\x41[\x00-\xFF]/', '', $payload) ?? $payload;
        $cleaned = preg_replace('/\x1D\x56[\x00-\x01]/', '', $cleaned) ?? $cleaned;
        $cleaned = preg_replace(
            '/\x1B\x40|\x1B\x61[\x00-\x02]|\x1B\x45[\x00-\x01]|\x1D\x21[\x00-\xFF]/',
            '',
            $cleaned
        ) ?? $cleaned;

        $cleaned = str_replace(["\r\n", "\r"], "\n", $cleaned);
        $cleaned = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/', '', $cleaned) ?? $cleaned;

        return rtrim($cleaned, "\n");
    }

    private function resolveLocation(Order $order): string
    {
        if ($order->order_type === TableType::Takeaway) {
            return 'BUNGKUS / TAKEAWAY';
        }

        $tableName = strtoupper($this->normalizeText((string) ($order->diningTable?->nama ?? '')));

        return $tableName !== '' ? $tableName : 'MEJA';
    }

    private function resolveKitchenPaymentLabel(Order $order): string
    {
        $payment = $order->latestPayment;

        return match ($payment?->method) {
            PaymentMethod::QrisMidtrans => 'QRIS',
            PaymentMethod::Cash => 'Tunai',
            PaymentMethod::ManualNonCash => $this->normalizeText((string) ($payment->fallback_channel ?: 'Non-Tunai')) ?: 'Non-Tunai',
            default => 'Lunas',
        };
    }

    private function divider(string $char): string
    {
        return str_repeat($char, self::LINE_WIDTH)."\n";
    }

    private function formatRupiah(int $amount): string
    {
        return 'Rp '.number_format(max(0, $amount), 0, ',', '.');
    }

    private function formatTwoColumns(string $left, string $right, int $width = self::LINE_WIDTH): string
    {
        $cleanLeft = $this->sanitizePreserveLeadingSpaces($left);
        $cleanRight = $this->normalizeText($right);

        $gap = $width - strlen($cleanLeft) - strlen($cleanRight);
        if ($gap >= 1) {
            return $cleanLeft.str_repeat(' ', $gap).$cleanRight."\n";
        }

        $lines = $this->wrapText($cleanLeft, '', $width);
        $rightLines = strlen($cleanRight) <= $width
            ? [str_pad($cleanRight, $width, ' ', STR_PAD_LEFT)]
            : $this->wrapText($cleanRight, '', $width);

        return $this->linesToBlock(array_merge($lines, $rightLines));
    }

    /**
     * @return array<int, string>
     */
    private function wrapText(string $text, string $continuationIndent = '', int $width = self::LINE_WIDTH): array
    {
        return $this->wrapPrefixed('', $text, $continuationIndent, $width);
    }

    /**
     * @return array<int, string>
     */
    private function wrapPrefixed(
        string $prefix,
        string $body,
        string $continuationIndent = '',
        int $width = self::LINE_WIDTH
    ): array {
        $cleanPrefix = $this->sanitizePreserveLeadingSpaces($prefix);
        $cleanBody = $this->normalizeText($body);
        $cleanIndent = $this->sanitizePreserveLeadingSpaces($continuationIndent);

        if (strlen($cleanPrefix) >= $width) {
            $cleanPrefix = substr($cleanPrefix, 0, max(0, $width - 1));
        }
        if (strlen($cleanIndent) >= $width) {
            $cleanIndent = substr($cleanIndent, 0, max(0, $width - 1));
        }

        if ($cleanBody === '') {
            return $cleanPrefix !== '' ? [rtrim($cleanPrefix)] : [];
        }

        $words = explode(' ', $cleanBody);
        $lines = [];
        $current = $cleanPrefix;
        $hasContentOnCurrent = false;

        foreach ($words as $word) {
            if ($word === '') {
                continue;
            }

            if (! $hasContentOnCurrent) {
                $candidate = $current.$word;
                if (strlen($candidate) <= $width) {
                    $current = $candidate;
                    $hasContentOnCurrent = true;

                    continue;
                }

                // Flush oversized leading prefix if too little room remains on line 0.
                $available = max(1, $width - strlen($current));
                if (strlen($current) > 0 && $available < 8) {
                    $lines[] = rtrim($current);
                    $current = $cleanIndent;
                }

                [$current, $hasContentOnCurrent] = $this->appendOversizedWord(
                    $word,
                    $current,
                    $cleanIndent,
                    $width,
                    $lines
                );

                continue;
            }

            $candidate = $current.' '.$word;
            if (strlen($candidate) <= $width) {
                $current = $candidate;

                continue;
            }

            $lines[] = $current;
            $contCandidate = $cleanIndent.$word;
            if (strlen($contCandidate) <= $width) {
                $current = $contCandidate;
                $hasContentOnCurrent = true;

                continue;
            }

            [$current, $hasContentOnCurrent] = $this->appendOversizedWord(
                $word,
                $cleanIndent,
                $cleanIndent,
                $width,
                $lines
            );
        }

        if ($hasContentOnCurrent || $lines === []) {
            $lines[] = rtrim($current);
        }

        return $lines;
    }

    /**
     * Split a single oversized word across one or more lines within the column limit.
     *
     * @param  array<int, string>  $lines
     * @return array{0: string, 1: bool}
     */
    private function appendOversizedWord(
        string $word,
        string $firstLinePrefix,
        string $continuationIndent,
        int $width,
        array &$lines
    ): array {
        $available = max(1, $width - strlen($firstLinePrefix));
        $firstChunk = substr($word, 0, $available);
        $lines[] = $firstLinePrefix.$firstChunk;
        $remaining = substr($word, strlen($firstChunk));

        $contWidth = max(1, $width - strlen($continuationIndent));
        while ($remaining !== '') {
            if (strlen($remaining) <= $contWidth) {
                return [$continuationIndent.$remaining, true];
            }

            $lines[] = $continuationIndent.substr($remaining, 0, $contWidth);
            $remaining = substr($remaining, $contWidth);
        }

        return [$continuationIndent, false];
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function linesToBlock(array $lines): string
    {
        if ($lines === []) {
            return '';
        }

        return implode("\n", $lines)."\n";
    }

    private function normalizeText(string $text): string
    {
        $sanitized = $this->to7BitAscii($text);
        $collapsed = preg_replace('/\s+/', ' ', trim($sanitized)) ?? trim($sanitized);

        return $collapsed;
    }

    private function sanitizePreserveLeadingSpaces(string $text): string
    {
        $sanitized = $this->to7BitAscii($text);

        return preg_replace('/[\r\n\t]+/', ' ', $sanitized) ?? $sanitized;
    }

    private function to7BitAscii(string $text): string
    {
        $replaced = strtr($text, [
            "\u{2014}" => '-',
            "\u{2013}" => '-',
            "\u{2212}" => '-',
            "\u{2018}" => "'",
            "\u{2019}" => "'",
            "\u{201C}" => '"',
            "\u{201D}" => '"',
            "\u{2022}" => '*',
            "\u{2026}" => '...',
            "\u{00A0}" => ' ',
        ]);

        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($replaced, \Normalizer::FORM_D);
            if (is_string($decomposed)) {
                $replaced = preg_replace('/\p{Mn}+/u', '', $decomposed) ?? $decomposed;
            }
        }

        $replaced = preg_replace('/[\r\n\t]+/', ' ', $replaced) ?? $replaced;

        return preg_replace('/[^\x20-\x7E]/', '', $replaced) ?? '';
    }
}

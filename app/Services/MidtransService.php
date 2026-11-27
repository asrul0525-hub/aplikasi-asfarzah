<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidMidtransSignatureException;
use App\Models\Order;
use App\Models\OrderAuditLog;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class MidtransService
{
    public function __construct(
        private readonly SettingsService $settingsService,
        private readonly QueueNumberService $queueNumberService
    ) {}

    /**
     * Create a QRIS Core API charge at Midtrans and store the QR payload on the pending payment.
     *
     * @return array{
     *     gateway_reference: ?string,
     *     qr_url: ?string,
     *     qr_string: ?string,
     *     expires_at: string,
     *     raw: array<string, mixed>,
     * }
     */
    public function createQrisCharge(Order $order): array
    {
        $config = $this->settingsService->midtransConfig();
        $serverKey = trim((string) $config['server_key']);

        if ($serverKey === '') {
            throw new \RuntimeException('Midtrans Server Key belum dikonfigurasi.');
        }

        $expiryMinutes = max(1, (int) ($this->settingsService->allForStore()['unpaid_expiry_minutes'] ?? 15));
        $order->loadMissing('diningTable');

        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->asJson()
            ->timeout(15)
            ->post(rtrim($config['base_url'], '/').'/v2/charge', [
                'payment_type' => 'qris',
                'transaction_details' => [
                    'order_id' => $order->order_code,
                    'gross_amount' => (int) $order->total_amount,
                ],
                'qris' => [
                    'acquirer' => 'gopay',
                ],
                'custom_expiry' => [
                    'expiry_duration' => $expiryMinutes,
                    'unit' => 'minute',
                ],
                'customer_details' => [
                    'first_name' => $order->customer_name ?: ($order->diningTable?->nama ?? 'Pelanggan'),
                ],
            ]);

        $body = $response->json();
        $rawStatusCode = is_array($body) ? ($body['status_code'] ?? null) : null;
        $bodyStatusCode = is_scalar($rawStatusCode) && ! is_bool($rawStatusCode)
            ? (string) $rawStatusCode
            : null;

        if (
            ! $response->successful()
            || ! is_array($body)
            || ! in_array($bodyStatusCode, ['200', '201'], true)
        ) {
            $statusCode = $bodyStatusCode ?? (string) $response->status();
            $rawStatusMessage = is_array($body) ? ($body['status_message'] ?? null) : null;
            if (is_string($rawStatusMessage) && $rawStatusMessage !== '') {
                $statusMessage = $rawStatusMessage;
            } elseif (is_scalar($rawStatusMessage) && ! is_bool($rawStatusMessage)) {
                $statusMessage = (string) $rawStatusMessage;
            } elseif ($rawStatusMessage !== null) {
                $encodedMessage = json_encode($rawStatusMessage, JSON_UNESCAPED_UNICODE);
                $statusMessage = is_string($encodedMessage) ? $encodedMessage : $response->body();
            } else {
                $statusMessage = $response->body();
            }

            throw new \RuntimeException("Midtrans charge gagal ({$statusCode}): {$statusMessage}");
        }

        $gatewayReference = is_string($body['transaction_id'] ?? null) && $body['transaction_id'] !== ''
            ? $body['transaction_id']
            : null;
        $qrUrl = $this->extractQrUrl($body['actions'] ?? []);
        $qrString = is_string($body['qr_string'] ?? null) && $body['qr_string'] !== ''
            ? $body['qr_string']
            : null;

        $payment = $order->payments()
            ->where('method', PaymentMethod::QrisMidtrans)
            ->where('status', PaymentStatus::Pending)
            ->latest('id')
            ->first();

        $timezone = config('app.timezone');
        $fallbackExpiresAt = $payment?->expires_at
            ? CarbonImmutable::instance($payment->expires_at)->timezone($timezone)
            : now()->toImmutable()->timezone($timezone)->addMinutes($expiryMinutes);

        $expiresAt = $this->parseMidtransTimestamp($body['expiry_time'] ?? null, $fallbackExpiresAt);

        $attributes = [
            'status' => PaymentStatus::Pending,
            'gateway_reference' => $gatewayReference,
            'qr_url' => $qrUrl,
            'qr_string' => $qrString,
            'gateway_payload' => $body,
            'expires_at' => $expiresAt,
        ];

        if ($payment) {
            $payment->forceFill($attributes)->save();
        } else {
            Payment::create(array_merge($attributes, [
                'order_id' => $order->id,
                'method' => PaymentMethod::QrisMidtrans,
                'amount' => $order->total_amount,
                'cashier_name_snapshot' => $order->cashier_name_snapshot,
            ]));
        }

        return [
            'gateway_reference' => $gatewayReference,
            'qr_url' => $qrUrl,
            'qr_string' => $qrString,
            'expires_at' => $expiresAt->toIso8601String(),
            'raw' => $body,
        ];
    }

    /**
     * Verify Midtrans SHA-512 webhook signature using the raw gross_amount string.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifySignature(array $payload, string $serverKey): bool
    {
        if (trim($serverKey) === '') {
            return false;
        }

        foreach (['order_id', 'status_code', 'gross_amount', 'signature_key'] as $field) {
            if (! array_key_exists($field, $payload)) {
                return false;
            }

            $value = $payload[$field];
            if (! is_scalar($value) || is_bool($value) || trim((string) $value) === '') {
                return false;
            }
        }

        $orderId = (string) $payload['order_id'];
        $statusCode = (string) $payload['status_code'];
        $grossAmount = (string) $payload['gross_amount'];
        $signatureKey = (string) $payload['signature_key'];

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expected, strtolower($signatureKey));
    }

    /**
     * Handle an incoming Midtrans notification idempotently under row locks.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleNotification(array $payload): void
    {
        $serverKey = (string) $this->settingsService->midtransConfig()['server_key'];

        if (! $this->verifySignature($payload, $serverKey)) {
            throw new InvalidMidtransSignatureException('Signature Midtrans tidak valid.');
        }

        $orderCode = (string) ($payload['order_id'] ?? '');
        $transactionStatus = strtolower((string) ($payload['transaction_status'] ?? ''));
        $fraudStatus = strtolower((string) ($payload['fraud_status'] ?? ''));
        $rawGrossAmount = trim((string) ($payload['gross_amount'] ?? ''));

        DB::transaction(function () use (
            $payload,
            $orderCode,
            $transactionStatus,
            $fraudStatus,
            $rawGrossAmount
        ): void {
            $order = Order::query()
                ->where('order_code', $orderCode)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                preg_match('/^\d+(?:\.00)?$/', $rawGrossAmount) !== 1
                || (int) explode('.', $rawGrossAmount)[0] !== (int) $order->total_amount
            ) {
                throw ValidationException::withMessages([
                    'gross_amount' => 'Nominal pembayaran Midtrans tidak cocok dengan total pesanan.',
                ]);
            }

            $payment = Payment::query()
                ->where('order_id', $order->id)
                ->where('method', PaymentMethod::QrisMidtrans)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                $payment = Payment::query()
                    ->where('order_id', $order->id)
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();
            }

            $transactionId = is_string($payload['transaction_id'] ?? null) && $payload['transaction_id'] !== ''
                ? $payload['transaction_id']
                : null;

            $isPaidStatus = $transactionStatus === 'settlement'
                || ($transactionStatus === 'capture' && in_array($fraudStatus, ['', 'accept'], true));

            if ($isPaidStatus) {
                if ($order->queue_number !== null || $order->status === OrderStatus::Dibatalkan) {
                    return;
                }

                if ($order->status === OrderStatus::Kedaluwarsa) {
                    OrderAuditLog::create([
                        'order_id' => $order->id,
                        'action' => 'midtrans_late_settlement_ignored',
                        'reason' => 'Notifikasi settlement Midtrans diterima setelah pesanan kedaluwarsa.',
                        'metadata' => [
                            'transaction_id' => $payload['transaction_id'] ?? null,
                            'gross_amount' => $rawGrossAmount,
                        ],
                    ]);

                    return;
                }

                $paidAt = $this->parseMidtransTimestamp(
                    $payload['settlement_time'] ?? $payload['transaction_time'] ?? null,
                    now()->toImmutable()->timezone(config('app.timezone'))
                );

                $payment?->forceFill([
                    'status' => PaymentStatus::Paid,
                    'paid_at' => $payment->paid_at ?? $paidAt,
                    'gateway_reference' => $transactionId ?? $payment->gateway_reference,
                    'gateway_payload' => $payload,
                ])->save();

                $this->queueNumberService->assignQueueNumber($order, $paidAt);

                return;
            }

            if ($transactionStatus === 'expire') {
                if ($order->status === OrderStatus::MenungguBayar && $order->queue_number === null) {
                    $order->forceFill(['status' => OrderStatus::Kedaluwarsa])->save();
                    $payment?->forceFill([
                        'status' => PaymentStatus::Expired,
                        'gateway_payload' => $payload,
                    ])->save();
                }

                return;
            }

            if (in_array($transactionStatus, ['cancel', 'deny', 'failure'], true)) {
                if ($order->status === OrderStatus::MenungguBayar && $order->queue_number === null) {
                    $order->forceFill(['status' => OrderStatus::Kedaluwarsa])->save();
                    $payment?->forceFill([
                        'status' => PaymentStatus::Failed,
                        'gateway_payload' => $payload,
                    ])->save();
                }

                return;
            }

            if ($transactionStatus === 'pending' && $payment && $payment->status === PaymentStatus::Pending) {
                $payment->forceFill([
                    'gateway_reference' => $transactionId ?? $payment->gateway_reference,
                    'gateway_payload' => $payload,
                ])->save();
            }
        }, 3);
    }

    private function extractQrUrl(mixed $actions): ?string
    {
        if (! is_array($actions)) {
            return null;
        }

        foreach (['generate-qr-code', 'generate-qr-code-v2'] as $targetName) {
            foreach ($actions as $action) {
                if (
                    is_array($action)
                    && ($action['name'] ?? null) === $targetName
                    && is_string($action['url'] ?? null)
                    && $action['url'] !== ''
                ) {
                    return $action['url'];
                }
            }
        }

        return null;
    }

    private function parseMidtransTimestamp(mixed $value, CarbonImmutable $fallback): CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return $fallback;
        }

        try {
            return CarbonImmutable::parse($value, config('app.timezone'))
                ->timezone(config('app.timezone'));
        } catch (\Throwable) {
            return $fallback;
        }
    }
}

<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class SettingsService
{
    /**
     * Retrieve a raw setting value from storage.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return Setting::query()->whereKey($key)->value('value') ?? $default;
    }

    /**
     * Return typed store, queue threshold, and Midtrans mode settings.
     *
     * @return array{
     *     store_name: string,
     *     receipt_footer: string,
     *     unpaid_expiry_minutes: int,
     *     warning_yellow_minutes: int,
     *     warning_red_minutes: int,
     *     midtrans_is_production: bool,
     * }
     */
    public function allForStore(): array
    {
        $stored = Setting::query()
            ->whereIn('key', [
                'store_name',
                'receipt_footer',
                'unpaid_expiry_minutes',
                'warning_yellow_minutes',
                'warning_red_minutes',
                'midtrans_is_production',
            ])
            ->pluck('value', 'key');

        $storeName = $stored->get('store_name');
        $receiptFooter = $stored->has('receipt_footer')
            ? (string) ($stored->get('receipt_footer') ?? '')
            : 'Terima kasih sudah berkunjung';

        $isProduction = $stored->has('midtrans_is_production')
            ? filter_var($stored->get('midtrans_is_production'), FILTER_VALIDATE_BOOLEAN)
            : (bool) config('midtrans.is_production', false);

        return [
            'store_name' => is_string($storeName) && $storeName !== '' ? $storeName : 'Warung Asfarzah',
            'receipt_footer' => $receiptFooter,
            'unpaid_expiry_minutes' => (int) ($stored->get('unpaid_expiry_minutes') ?? 15),
            'warning_yellow_minutes' => (int) ($stored->get('warning_yellow_minutes') ?? 15),
            'warning_red_minutes' => (int) ($stored->get('warning_red_minutes') ?? 25),
            'midtrans_is_production' => $isProduction,
        ];
    }

    /**
     * Persist validated store settings and encrypt non-empty Midtrans credentials.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateMany(array $data): void
    {
        DB::transaction(function () use ($data): void {
            $scalarFormatters = [
                'store_name' => static fn (mixed $value): string => (string) $value,
                'receipt_footer' => static fn (mixed $value): string => (string) ($value ?? ''),
                'unpaid_expiry_minutes' => static fn (mixed $value): string => (string) (int) $value,
                'warning_yellow_minutes' => static fn (mixed $value): string => (string) (int) $value,
                'warning_red_minutes' => static fn (mixed $value): string => (string) (int) $value,
                'midtrans_is_production' => static fn (mixed $value): string => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
            ];

            foreach ($scalarFormatters as $key => $formatter) {
                if (array_key_exists($key, $data)) {
                    Setting::updateOrCreate(
                        ['key' => $key],
                        ['value' => $formatter($data[$key])]
                    );
                }
            }

            foreach (['midtrans_server_key', 'midtrans_client_key'] as $secretKey) {
                if (! array_key_exists($secretKey, $data) || ! is_string($data[$secretKey])) {
                    continue;
                }

                $trimmed = trim($data[$secretKey]);
                if ($trimmed === '') {
                    continue;
                }

                Setting::updateOrCreate(
                    ['key' => $secretKey],
                    ['value' => Crypt::encryptString($trimmed)]
                );
            }
        });
    }

    /**
     * Return decrypted Midtrans credentials and runtime endpoint configuration.
     *
     * @return array{
     *     server_key: string,
     *     client_key: string,
     *     is_production: bool,
     *     base_url: string,
     * }
     */
    public function midtransConfig(): array
    {
        $store = $this->allForStore();
        $isProduction = $store['midtrans_is_production'];

        $serverKey = $this->decryptSecret('midtrans_server_key');
        if ($serverKey === '') {
            $serverKey = (string) config('midtrans.server_key', '');
        }

        $clientKey = $this->decryptSecret('midtrans_client_key');
        if ($clientKey === '') {
            $clientKey = (string) config('midtrans.client_key', '');
        }

        return [
            'server_key' => $serverKey,
            'client_key' => $clientKey,
            'is_production' => $isProduction,
            'base_url' => $isProduction
                ? 'https://api.midtrans.com'
                : 'https://api.sandbox.midtrans.com',
        ];
    }

    /**
     * Return safe masked Midtrans key status for Owner UI without exposing secrets.
     *
     * @return array{
     *     has_server_key: bool,
     *     has_client_key: bool,
     *     server_key_masked: ?string,
     *     client_key_masked: ?string,
     * }
     */
    public function midtransStatusForUi(): array
    {
        $config = $this->midtransConfig();
        $serverKey = $config['server_key'];
        $clientKey = $config['client_key'];

        return [
            'has_server_key' => $serverKey !== '',
            'has_client_key' => $clientKey !== '',
            'server_key_masked' => $this->maskSecret($serverKey),
            'client_key_masked' => $this->maskSecret($clientKey),
        ];
    }

    private function decryptSecret(string $key): string
    {
        $raw = Setting::query()->whereKey($key)->value('value');

        if (! is_string($raw) || $raw === '') {
            return '';
        }

        try {
            return Crypt::decryptString($raw);
        } catch (DecryptException) {
            return '';
        }
    }

    private function maskSecret(string $secret): ?string
    {
        if ($secret === '') {
            return null;
        }

        return strlen($secret) >= 4
            ? '••••'.substr($secret, -4)
            : '••••';
    }
}

<?php

namespace Database\Seeders;

use App\Enums\TableType;
use App\Enums\UserRole;
use App\Models\DiningTable;
use App\Models\ExpenseCategory;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database idempotently.
     */
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'owner@asfarzah.local'],
            [
                'name' => 'Owner Asfarzah',
                'password' => Hash::make('password'),
                'role' => UserRole::Owner,
                'is_active' => true,
            ]
        );

        User::firstOrCreate(
            ['email' => 'kasir@asfarzah.local'],
            [
                'name' => 'Kasir Asfarzah',
                'password' => Hash::make('password'),
                'role' => UserRole::Cashier,
                'is_active' => true,
            ]
        );

        DiningTable::firstOrCreate(
            ['kode_unik' => 'takeaway'],
            [
                'nama' => 'Kasir - Bungkus',
                'tipe' => TableType::Takeaway,
                'is_active' => true,
            ]
        );

        foreach ([
            'Belanja Bahan Baku',
            'Operasional / Gas & Listrik',
            'Gaji Karyawan',
            'Perlengkapan & Lainnya',
        ] as $categoryName) {
            ExpenseCategory::firstOrCreate(
                ['name' => $categoryName],
                ['is_active' => true]
            );
        }

        foreach ([
            'store_name' => 'Warung Asfarzah',
            'receipt_footer' => 'Terima kasih sudah berkunjung',
            'unpaid_expiry_minutes' => '15',
            'warning_yellow_minutes' => '15',
            'warning_red_minutes' => '25',
            'midtrans_is_production' => '0',
        ] as $key => $value) {
            Setting::firstOrCreate(
                ['key' => $key],
                ['value' => $value]
            );
        }
    }
}

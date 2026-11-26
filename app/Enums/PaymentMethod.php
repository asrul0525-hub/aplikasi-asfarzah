<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case QrisMidtrans = 'qris_midtrans';
    case Cash = 'cash';
    case ManualNonCash = 'manual_non_cash';
}

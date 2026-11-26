<?php

namespace App\Enums;

enum ExpenseSource: string
{
    case CashierDrawer = 'cashier_drawer';
    case OwnerDirect = 'owner_direct';
}

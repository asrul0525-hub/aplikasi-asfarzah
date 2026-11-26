<?php

namespace App\Enums;

enum RefundMethod: string
{
    case CashDrawer = 'cash_drawer';
    case OwnerTransfer = 'owner_transfer';
}

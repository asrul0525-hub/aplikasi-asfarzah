<?php

namespace App\Enums;

enum OwnerTransferStatus: string
{
    case Pending = 'pending';
    case Transferred = 'transferred';
}

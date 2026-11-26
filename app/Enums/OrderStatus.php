<?php

namespace App\Enums;

enum OrderStatus: string
{
    case MenungguBayar = 'MENUNGGU_BAYAR';
    case MenungguTunai = 'MENUNGGU_TUNAI';
    case Dibayar = 'DIBAYAR';
    case DicetakDapur = 'DICETAK_DAPUR';
    case SelesaiDiantar = 'SELESAI_DIANTAR';
    case Kedaluwarsa = 'KEDALUWARSA';
    case Dibatalkan = 'DIBATALKAN';
}

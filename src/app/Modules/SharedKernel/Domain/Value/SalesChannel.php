<?php

namespace App\Modules\SharedKernel\Domain\Value;

enum SalesChannel: string
{
    case Shopee = 'Shopee';
    case TikTok = 'TikTok';
    case OffPlatform = 'OffPlatform';
}

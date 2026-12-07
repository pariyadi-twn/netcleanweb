<?php

namespace App\Modules\Catalog\Enums;

enum PromotionKind: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';
}

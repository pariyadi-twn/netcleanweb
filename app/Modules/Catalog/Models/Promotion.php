<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\PromotionKind;
use App\Modules\Identity\Models\Tenant;
use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['code', 'name', 'kind', 'value', 'is_active', 'starts_at', 'ends_at'])]
class Promotion extends TenantModel
{
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'kind' => PromotionKind::class,
            'value' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}

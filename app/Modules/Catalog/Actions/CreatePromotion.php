<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\PromotionKind;
use App\Modules\Catalog\Models\Promotion;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreatePromotion
{
    /**
     * @param  array{code: string, name: string, kind: string, value: int, ends_at?: string|null}  $attributes
     */
    public function handle(int $tenantId, array $attributes): Promotion
    {
        return DB::transaction(function () use ($tenantId, $attributes): Promotion {
            $promotion = new Promotion([
                'code' => strtoupper((string) $attributes['code']),
                'name' => $attributes['name'],
                'kind' => PromotionKind::from($attributes['kind']),
                'value' => (int) $attributes['value'],
                'is_active' => true,
                'ends_at' => isset($attributes['ends_at']) && $attributes['ends_at'] !== null
                    ? Carbon::parse($attributes['ends_at'])->endOfDay()
                    : null,
            ]);
            $promotion->tenant_id = $tenantId;

            try {
                $promotion->save();
            } catch (QueryException $exception) {
                if ($exception->errorInfo[0] === '23505' && str_contains((string) ($exception->errorInfo[2] ?? ''), 'promotions_tenant_id_code_unique')) {
                    throw ValidationException::withMessages([
                        'code' => ['The promo code has already been taken.'],
                    ]);
                }

                throw $exception;
            }

            return $promotion;
        });
    }
}

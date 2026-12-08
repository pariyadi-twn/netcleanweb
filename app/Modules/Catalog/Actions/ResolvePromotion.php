<?php

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Models\Promotion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ResolvePromotion
{
    /**
     * @return array{code: string, name: string, kind: string, value: int}
     */
    public function snapshot(Promotion $promotion): array
    {
        return [
            'code' => $promotion->code,
            'name' => $promotion->name,
            'kind' => $promotion->kind->value,
            'value' => $promotion->value,
        ];
    }

    public function handle(int $tenantId, ?string $code, ?CarbonImmutable $now = null): ?Promotion
    {
        $code = strtoupper(trim((string) $code));

        if ($code === '') {
            return null;
        }

        return DB::transaction(function () use ($tenantId, $code, $now): Promotion {
            /** @var Promotion $promotion */
            $promotion = Promotion::query()
                ->where('tenant_id', $tenantId)
                ->where('code', $code)
                ->lockForUpdate()
                ->first();

            if ($promotion === null) {
                throw ValidationException::withMessages([
                    'promo_code' => ['The promo code is not available in this tenant.'],
                ]);
            }

            if (! $promotion->is_active) {
                throw ValidationException::withMessages([
                    'promo_code' => ['The promo code is currently inactive.'],
                ]);
            }

            $startsAt = $promotion->starts_at !== null ? CarbonImmutable::instance($promotion->starts_at) : null;
            $endsAt = $promotion->ends_at !== null ? CarbonImmutable::instance($promotion->ends_at) : null;
            $now ??= CarbonImmutable::now();

            if ($startsAt !== null && $now->lessThan($startsAt)) {
                throw ValidationException::withMessages([
                    'promo_code' => ['The promo code has not started yet.'],
                ]);
            }

            if ($endsAt !== null && $now->greaterThan($endsAt)) {
                throw ValidationException::withMessages([
                    'promo_code' => ['The promo code has expired.'],
                ]);
            }

            return $promotion;
        });
    }
}

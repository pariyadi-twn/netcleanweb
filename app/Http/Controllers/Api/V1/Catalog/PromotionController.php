<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Models\Promotion;
use App\Modules\Identity\Authorization\TenantContext;
use App\Support\Http\CorrelationId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PromotionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $promotions = Promotion::query()
            ->where('tenant_id', app(TenantContext::class)->tenantId)
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            })
            ->orderBy('code')
            ->get(['id', 'public_id', 'code', 'name', 'kind', 'value', 'starts_at', 'ends_at']);

        return response()->json([
            'data' => $promotions->map(fn (Promotion $promotion): array => [
                'id' => $promotion->public_id,
                'code' => $promotion->code,
                'name' => $promotion->name,
                'kind' => $promotion->kind->value,
                'value' => $promotion->value,
                'ends_at' => $promotion->ends_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            ])->values()->all(),
            'meta' => ['correlation_id' => CorrelationId::current()],
        ]);
    }
}

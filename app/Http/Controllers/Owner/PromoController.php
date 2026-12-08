<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Actions\CreatePromotion;
use App\Modules\Catalog\Enums\PromotionKind;
use App\Modules\Catalog\Models\Promotion;
use App\Modules\Identity\Authorization\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PromoController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Promotion::class);

        $promotions = Promotion::query()
            ->orderByDesc('is_active')
            ->orderBy('code')
            ->get();

        return view('owner.promos.index', [
            'user' => $request->user(),
            'promotions' => $promotions,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Promotion::class);

        $context = app(TenantContext::class);
        $validated = $request->validate([
            'code' => [
                'required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                Rule::unique('promotions', 'code')->where('tenant_id', $context->tenantId),
            ],
            'name' => ['required', 'string', 'max:150'],
            'kind' => ['required', 'string', Rule::in(['percent', 'fixed'])],
            'value' => $request->input('kind') === PromotionKind::Percent->value
                ? ['required', 'integer', 'min:1', 'max:100']
                : ['required', 'integer', 'min:1'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        app(CreatePromotion::class)->handle($context->tenantId, $validated);

        return redirect()
            ->route('promos.index')
            ->with('status', 'Promo dibuat dan aktif.');
    }

    public function toggle(Request $request, Promotion $promotion): RedirectResponse
    {
        abort_unless($promotion->tenant_id === app(TenantContext::class)->tenantId, 404);
        Gate::authorize('update', $promotion);

        $promotion->update(['is_active' => ! $promotion->is_active]);

        return redirect()
            ->route('promos.index')
            ->with('status', $promotion->is_active ? 'Promo diaktifkan.' : 'Promo dinonaktifkan.');
    }
}

<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Authorization\TenantContext;
use App\Modules\Identity\Enums\PermissionCode;
use App\Modules\Saas\Models\SaasPlan;
use App\Modules\Saas\Models\TenantSubscription;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $context = app(TenantContext::class);

        abort_unless($context->can(PermissionCode::MembershipsManage), 403);

        $subscription = TenantSubscription::query()
            ->where('tenant_id', $context->tenantId)
            ->whereIn('status', ['trial', 'active', 'grace', 'read_only'])
            ->with('plan')
            ->orderByDesc('id')
            ->first();

        $plans = SaasPlan::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        return view('owner.subscription.index', [
            'user' => $request->user(),
            'subscription' => $subscription,
            'plans' => $plans,
        ]);
    }
}

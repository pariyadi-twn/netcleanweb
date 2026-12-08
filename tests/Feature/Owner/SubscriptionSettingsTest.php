<?php

namespace Tests\Feature\Owner;

use App\Models\User;
use App\Modules\Identity\Models\Tenant;
use App\Modules\Saas\Models\SaasPlan;
use App\Modules\Saas\Models\TenantSubscription;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SubscriptionSettingsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['identity.mfa.mode' => 'disabled']);
        $this->artisan('uat:provision')->assertSuccessful();
    }

    /**
     * @return array{User, Tenant}
     */
    private function scenario(string $email = 'owner@uat.netclean.id'): array
    {
        $tenant = Tenant::query()->where('name', 'NetClean UAT')->sole();

        return [User::query()->where('email', $email)->sole(), $tenant];
    }

    public function test_owner_sees_active_subscription_details_and_plan_catalog(): void
    {
        [$owner, $tenant] = $this->scenario();
        $session = ['tenant.public_id' => $tenant->public_id];

        $plan = SaasPlan::query()->create([
            'code' => 'rumahan',
            'revision' => 1,
            'name' => 'Paket Rumahan',
            'base_price_rupiah' => 49000,
            'features' => [
                'limits' => ['staff' => 3, 'branches' => 1],
                'features' => ['owner_app' => true, 'cashier_pos' => true, 'thermal_receipt' => true],
            ],
            'is_active' => true,
        ]);

        TenantSubscription::factory()->create([
            'tenant_id' => $tenant->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'entitlements_snapshot' => $plan->features,
        ]);

        SaasPlan::query()->create([
            'code' => 'bisnis',
            'revision' => 1,
            'name' => 'Paket Bisnis',
            'base_price_rupiah' => 299000,
            'features' => ['limits' => ['staff' => 0, 'branches' => 0], 'features' => ['multi_outlet' => true]],
            'is_active' => true,
        ]);

        $this->actingAs($owner)->withSession($session)->get('/subscription')
            ->assertOk()
            ->assertSee('Paket Rumahan')
            ->assertSee('Paket Bisnis')
            ->assertSee('Rp49.000/bulan')
            ->assertSee('Owner App')
            ->assertSee('Cashier Pos')
            ->assertSee('tak terbatas', false);
    }

    public function test_owner_sees_notice_when_no_subscription_exists(): void
    {
        [$owner, $tenant] = $this->scenario();
        $session = ['tenant.public_id' => $tenant->public_id];

        $this->actingAs($owner)->withSession($session)->get('/subscription')
            ->assertOk()
            ->assertSee('Belum ada langganan aktif');
    }

    public function test_production_operator_cannot_open_subscription_page(): void
    {
        [, $tenant] = $this->scenario('production@uat.netclean.id');
        $user = User::query()->where('email', 'production@uat.netclean.id')->sole();

        $this->actingAs($user)
            ->withSession(['tenant.public_id' => $tenant->public_id])
            ->get('/subscription')
            ->assertForbidden();
    }
}

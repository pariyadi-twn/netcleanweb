<?php

namespace Tests\Feature\Owner;

use App\Models\User;
use App\Modules\Catalog\Models\Promotion;
use App\Modules\Catalog\Models\Service;
use App\Modules\Customer\Models\Customer;
use App\Modules\Identity\Models\Branch;
use App\Modules\Identity\Models\Tenant;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PromoSettingsTest extends TestCase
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

    public function test_owner_sees_promo_page_and_settings_submenu(): void
    {
        [$owner, $tenant] = $this->scenario();
        $session = ['tenant.public_id' => $tenant->public_id];

        $this->actingAs($owner)->withSession($session)->get('/dashboard')
            ->assertOk()
            ->assertSee('Item Layanan')
            ->assertSee('Karyawan')
            ->assertSee('Permission/Izin')
            ->assertSee('Promo/Diskon')
            ->assertSee('Paket Langganan');

        $this->actingAs($owner)->withSession($session)->get('/promos')
            ->assertOk()
            ->assertSee('Promo/Diskon')
            ->assertSee('Belum ada promo');
    }

    public function test_owner_can_create_activate_and_toggle_a_promo(): void
    {
        [$owner, $tenant] = $this->scenario();
        $session = ['tenant.public_id' => $tenant->public_id];

        $this->actingAs($owner)->withSession($session)->post('/promos', [
            'code' => 'HEMAT10',
            'name' => 'Promo Hemat 10',
            'kind' => 'percent',
            'value' => '10',
        ])->assertRedirect(route('promos.index'))->assertSessionHas('status');

        $promo = Promotion::query()->where('tenant_id', $tenant->id)->where('code', 'HEMAT10')->sole();
        $this->assertSame('percent', $promo->kind->value);
        $this->assertSame(10, $promo->value);
        $this->assertTrue($promo->is_active);

        $this->actingAs($owner)->withSession($session)->get('/promos')
            ->assertOk()
            ->assertSee('HEMAT10')
            ->assertSee('Promo Hemat 10')
            ->assertSee('Aktif');

        $this->actingAs($owner)->withSession($session)->post('/promos/'.$promo->public_id.'/toggle')
            ->assertRedirect(route('promos.index'));

        $this->assertFalse($promo->refresh()->is_active);
    }

    public function test_promo_code_must_be_unique_per_tenant(): void
    {
        [$owner, $tenant] = $this->scenario();
        Promotion::factory()->for($tenant)->create(['code' => 'HEMAT10', 'name' => 'Existing promo', 'kind' => 'percent', 'value' => 5]);
        $session = ['tenant.public_id' => $tenant->public_id];

        $this->actingAs($owner)->withSession($session)->post('/promos', [
            'code' => 'HEMAT10',
            'name' => 'Duplicate promo',
            'kind' => 'percent',
            'value' => '10',
        ])->assertSessionHasErrors('code');

        $this->assertSame(1, Promotion::query()->where('tenant_id', $tenant->id)->where('code', 'HEMAT10')->count());
    }

    public function test_percent_promo_is_capped_at_100(): void
    {
        [$owner, $tenant] = $this->scenario();
        $session = ['tenant.public_id' => $tenant->public_id];

        $this->actingAs($owner)->withSession($session)->post('/promos', [
            'code' => 'BOGO',
            'name' => 'Too large',
            'kind' => 'percent',
            'value' => '150',
        ])->assertSessionHasErrors('value');

        $this->assertDatabaseMissing('promotions', ['tenant_id' => $tenant->id, 'code' => 'BOGO']);
    }

    public function test_fixed_promo_accepts_values_above_100(): void
    {
        [$owner, $tenant] = $this->scenario();
        $session = ['tenant.public_id' => $tenant->public_id];

        $this->actingAs($owner)->withSession($session)->post('/promos', [
            'code' => 'POTONG15RB',
            'name' => 'Potongan 15 ribu',
            'kind' => 'fixed',
            'value' => '15000',
        ])->assertRedirect(route('promos.index'));

        $promo = Promotion::query()->where('tenant_id', $tenant->id)->where('code', 'POTONG15RB')->sole();
        $this->assertSame('fixed', $promo->kind->value);
        $this->assertSame(15000, $promo->value);
    }

    public function test_cashier_cannot_access_promo_console(): void
    {
        [$cashier, $tenant] = $this->scenario('cashier@uat.netclean.id');
        Promotion::factory()->for($tenant)->create(['code' => 'LALI', 'name' => 'Laundry Laila', 'kind' => 'percent', 'value' => 10]);
        $session = ['tenant.public_id' => $tenant->public_id];

        $this->actingAs($cashier)->withSession($session)->get('/promos')->assertForbidden();

        $this->actingAs($cashier)->withSession($session)->post('/promos', [
            'code' => 'NEWCODE',
            'name' => 'New promo',
            'kind' => 'percent',
            'value' => '5',
        ])->assertForbidden();

        $this->assertDatabaseMissing('promotions', ['tenant_id' => $tenant->id, 'code' => 'NEWCODE']);
    }

    public function test_production_operator_cannot_view_promos(): void
    {
        [, $tenant] = $this->scenario('production@uat.netclean.id');
        $session = ['tenant.public_id' => $tenant->public_id];

        $user = User::query()->where('email', 'production@uat.netclean.id')->sole();
        $this->actingAs($user)->withSession($session)->get('/promos')->assertForbidden();
    }

    public function test_cashier_web_quote_applies_promo_code(): void
    {
        [$owner, $tenant] = $this->scenario();
        $branch = Branch::query()->where('tenant_id', $tenant->id)->where('code', 'UAT-MAIN')->sole();
        $service = Service::query()->where('tenant_id', $tenant->id)->where('code', 'uat-kiloan')->sole();
        $customer = Customer::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $session = ['tenant.public_id' => $tenant->public_id];

        Promotion::factory()->for($tenant)->create(['code' => 'HEMAT10', 'name' => 'Promo Hemat 10', 'kind' => 'percent', 'value' => 10]);

        $this->actingAs($owner)->withSession($session)->post('/orders/quote', [
            'branch_id' => $branch->public_id,
            'customer_id' => $customer->public_id,
            'quantities' => [$service->public_id => '3.000'],
            'tiers' => [$service->public_id => 'regular'],
            'promo_code' => 'hemat10',
        ])->assertRedirect(route('orders.create'))->assertSessionHas('status');

        $this->actingAs($owner)->withSession($session)->get('/orders/create')
            ->assertOk()
            ->assertSee('HEMAT10');
    }

    public function test_web_quote_rejects_unknown_promo_code(): void
    {
        [$owner, $tenant] = $this->scenario();
        $branch = Branch::query()->where('tenant_id', $tenant->id)->where('code', 'UAT-MAIN')->sole();
        $service = Service::query()->where('tenant_id', $tenant->id)->where('code', 'uat-kiloan')->sole();
        $customer = Customer::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $session = ['tenant.public_id' => $tenant->public_id];

        $this->actingAs($owner)->withSession($session)->from(route('orders.create'))->post('/orders/quote', [
            'branch_id' => $branch->public_id,
            'customer_id' => $customer->public_id,
            'quantities' => [$service->public_id => '3.000'],
            'tiers' => [$service->public_id => 'regular'],
            'promo_code' => 'TAKADA',
        ])->assertRedirect(route('orders.create'))->assertSessionHasErrors('promo_code');

        $this->actingAs($owner)->withSession($session)->get('/orders/create')->assertSee('promo');
    }
}

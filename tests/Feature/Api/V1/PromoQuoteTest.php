<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Modules\Catalog\Models\PriceBook;
use App\Modules\Catalog\Models\PriceEntry;
use App\Modules\Catalog\Models\Promotion;
use App\Modules\Catalog\Models\Service;
use App\Modules\Catalog\Models\WorkflowTemplate;
use App\Modules\Identity\Actions\IssueDeviceToken;
use App\Modules\Identity\Actions\UpdateMembershipAssignments;
use App\Modules\Identity\Enums\PermissionCode;
use App\Modules\Identity\Models\Branch;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\Tenant;
use App\Modules\Identity\Models\TenantMembership;
use App\Modules\Operations\Models\BranchCalendar;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderLine;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PromoQuoteTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-02 07:00:00');
    }

    public function test_percent_promo_reduces_the_quote_and_accepts_without_discount_approval(): void
    {
        [$tenant, , $token, $branch, $service] = $this->scenario();
        Promotion::factory()->for($tenant)->create(['code' => 'HEMAT10', 'name' => 'Promo Hemat 10', 'kind' => 'percent', 'value' => 10]);

        $quote = $this->quote($tenant, $token, $branch, $service, promoCode: 'hemat10')
            ->assertCreated()
            ->assertJsonPath('data.totals.discount_rupiah', 2400)
            ->assertJsonPath('data.totals.total_rupiah', 21600)
            ->assertJsonPath('data.promo.code', 'HEMAT10')
            ->assertJsonPath('data.promo.name', 'Promo Hemat 10')
            ->assertJsonPath('data.promo.kind', 'percent')
            ->assertJsonPath('data.promo.value', 10);

        $this->assertNull($quote->json('data.discount_approval'));

        $order = $this->accept($tenant, $token, $quote->json('data.id'), $branch, $service, promoCode: 'HEMAT10')
            ->assertCreated()
            ->assertJsonPath('data.total_rupiah', 21600)
            ->assertJsonPath('data.invoice_status', 'unpaid');

        $orderLine = OrderLine::query()
            ->where('tenant_id', $tenant->id)
            ->where('order_id', Order::query()->where('tenant_id', $tenant->id)->where('public_id', $order->json('data.order_id'))->sole()->id)
            ->sole();
        $this->assertSame(2400, $orderLine->service_snapshot['discount_rupiah']);
    }

    public function test_fixed_promo_is_applied_and_capped_at_the_service_subtotal(): void
    {
        [$tenant, , $token, $branch, $service] = $this->scenario();
        Promotion::factory()->for($tenant)->create(['code' => 'POTONG5RB', 'name' => 'Potongan 5 ribu', 'kind' => 'fixed', 'value' => 5000]);

        $this->quote($tenant, $token, $branch, $service, promoCode: 'POTONG5RB')
            ->assertCreated()
            ->assertJsonPath('data.totals.discount_rupiah', 5000)
            ->assertJsonPath('data.totals.total_rupiah', 19000);

        Promotion::factory()->for($tenant)->create(['code' => 'BESAR', 'name' => 'Potongan besar', 'kind' => 'fixed', 'value' => 100000]);

        $this->quote($tenant, $token, $branch, $service, promoCode: 'BESAR')
            ->assertCreated()
            ->assertJsonPath('data.totals.discount_rupiah', 24000)
            ->assertJsonPath('data.totals.total_rupiah', 0);
    }

    public function test_inactive_and_expired_promos_are_rejected(): void
    {
        [$tenant, , $token, $branch, $service] = $this->scenario();
        Promotion::factory()->for($tenant)->create(['code' => 'NONAKTIF', 'name' => 'Promo off', 'kind' => 'percent', 'value' => 10, 'is_active' => false]);
        Promotion::factory()->for($tenant)->create(['code' => 'EXPIRED', 'name' => 'Promo lama', 'kind' => 'percent', 'value' => 10, 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);
        Promotion::factory()->for($tenant)->create(['code' => 'FUTURE', 'name' => 'Promo nanti', 'kind' => 'percent', 'value' => 10, 'starts_at' => now()->addDay()]);

        $this->assertPromoRejected($this->quote($tenant, $token, $branch, $service, promoCode: 'NONAKTIF'));
        $this->assertPromoRejected($this->quote($tenant, $token, $branch, $service, promoCode: 'EXPIRED'));
        $this->assertPromoRejected($this->quote($tenant, $token, $branch, $service, promoCode: 'FUTURE'));
        $this->assertPromoRejected($this->quote($tenant, $token, $branch, $service, promoCode: 'TAKADA'));
    }

    public function test_promo_cannot_be_combined_with_a_manual_discount(): void
    {
        [$tenant, , $token, $branch, $service] = $this->scenario();
        Promotion::factory()->for($tenant)->create(['code' => 'HEMAT10', 'name' => 'Promo Hemat 10', 'kind' => 'percent', 'value' => 10]);

        $response = $this->withToken($token)
            ->withHeader('X-Tenant-ID', $tenant->public_id)
            ->postJson('/api/v1/orders/quotes', [
                'branch_id' => $branch->public_id,
                'fulfillment_method' => 'pickup',
                'service_discount_percent' => 10,
                'discount_reason' => 'Test discount',
                'promo_code' => 'HEMAT10',
                'lines' => [
                    ['service_id' => $service->public_id, 'measured_quantity' => '2.3'],
                ],
            ])
            ->assertStatus(422);

        $fieldErrors = (array) ($response->json('error.field_errors') ?? []);
        $this->assertArrayHasKey('service_discount_percent', $fieldErrors);
    }

    public function test_promotions_endpoint_lists_only_available_promos(): void
    {
        [$tenant, , $token] = $this->scenario();
        Promotion::factory()->for($tenant)->create(['code' => 'AKTIF', 'name' => 'Promo aktif', 'kind' => 'percent', 'value' => 10]);
        Promotion::factory()->for($tenant)->create(['code' => 'MATI', 'name' => 'Promo mati', 'kind' => 'percent', 'value' => 10, 'is_active' => false]);
        Promotion::factory()->for($tenant)->create(['code' => 'LAMAA', 'name' => 'Promo lama', 'kind' => 'percent', 'value' => 10, 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);

        $this->withToken($token)
            ->withHeader('X-Tenant-ID', $tenant->public_id)
            ->getJson('/api/v1/promotions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'AKTIF');
    }

    public function test_revision_of_a_promo_order_recomputes_the_promo_discount(): void
    {
        [$tenant, , $token, $branch, $service, $order, $line] = $this->promoOrderScenario();
        $this->travelTo('2026-11-02 07:00:00');

        $this->revise($tenant, $token, $order, 1, [
            ['order_line_id' => $line->public_id, 'measured_quantity' => '3.1'],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'applied')
            ->assertJsonPath('data.new_total_rupiah', 22320)
            ->assertJsonPath('data.difference_rupiah', 720);

        $line->refresh();
        $this->assertSame(2480, $line->service_snapshot['discount_rupiah']);
        $this->assertSame(22320, $line->line_total_rupiah);
    }

    /**
     * @return array{Tenant, User, string, Branch, Service}
     */
    private function scenario(): array
    {
        $tenant = Tenant::factory()->create();
        $requester = User::factory()->create();
        $membership = TenantMembership::factory()->for($tenant)->for($requester)->create(['status' => 'active']);
        $branch = Branch::factory()->for($tenant)->create(['code' => 'JBI01']);
        $role = Role::factory()->for($tenant)->create(['code' => 'cashier', 'name' => 'Cashier']);

        $permissions = collect([PermissionCode::OrdersView, PermissionCode::OrdersManage])
            ->map(fn (PermissionCode $code): int => Permission::query()->firstOrCreate(['code' => $code->value], ['description' => $code->name])->id);
        DB::table('role_permissions')->insert($permissions->map(fn (int $id): array => [
            'tenant_id' => $tenant->id, 'role_id' => $role->id, 'permission_id' => $id,
        ])->all());

        app(UpdateMembershipAssignments::class)->handle($membership, [$role->id], [$branch->id], [], $requester, 'Bootstrap cashier');

        $workflow = WorkflowTemplate::factory()->for($tenant)->create(['code' => 'standard']);
        $service = Service::factory()->forWorkflow($workflow)->create([
            'code' => 'kiloan',
            'unit' => 'kg',
            'minimum_quantity' => '3.000',
            'quantity_step' => '0.100',
            'is_active' => true,
        ]);
        $book = PriceBook::factory()->for($tenant)->create();
        PriceEntry::factory()->forPriceBook($book, $service)->create([
            'unit_price_rupiah' => 8000,
            'effective_from' => CarbonImmutable::parse('2026-01-01 00:00:00', 'Asia/Jakarta')->utc(),
            'effective_until' => null,
        ]);

        foreach (range(0, 6) as $weekday) {
            BranchCalendar::factory()->forBranch($branch)->create([
                'weekday' => $weekday,
                'rules' => $weekday === 0
                    ? ['is_open' => false]
                    : ['is_open' => true, 'open_time' => '08:00', 'close_time' => '20:00'],
            ]);
        }
        BranchCalendar::factory()->forBranch($branch)->cutoff('15:00', '20:00')->create();

        $token = app(IssueDeviceToken::class)->handle($requester, (string) Str::uuid(), 'Cashier device')['token']->plainTextToken;

        return [$tenant, $requester, $token, $branch, $service];
    }

    /**
     * @return array{Tenant, User, string, Branch, Service, Order, OrderLine}
     */
    private function promoOrderScenario(): array
    {
        [$tenant, $requester, $token, $branch, $service] = $this->scenario();
        Promotion::factory()->for($tenant)->create(['code' => 'HEMAT10', 'name' => 'Promo Hemat 10', 'kind' => 'percent', 'value' => 10]);

        $quoteId = $this->quote($tenant, $token, $branch, $service, promoCode: 'HEMAT10')->assertCreated()->json('data.id');
        $order = $this->accept($tenant, $token, $quoteId, $branch, $service, promoCode: 'HEMAT10')->assertCreated();
        $orderModel = Order::query()->where('tenant_id', $tenant->id)->where('public_id', $order->json('data.order_id'))->sole();
        $line = $orderModel->lines()->sole();

        return [$tenant, $requester, $token, $branch, $service, $orderModel, $line];
    }

    private function quote(
        Tenant $tenant,
        string $token,
        Branch $branch,
        Service $service,
        int $percent = 0,
        ?string $promoCode = null,
    ): TestResponse {
        return $this->withToken($token)
            ->withHeader('X-Tenant-ID', $tenant->public_id)
            ->postJson('/api/v1/orders/quotes', [
                'branch_id' => $branch->public_id,
                'fulfillment_method' => 'pickup',
                'service_discount_percent' => $percent,
                'promo_code' => $promoCode,
                'lines' => [
                    ['service_id' => $service->public_id, 'measured_quantity' => '2.3'],
                ],
            ]);
    }

    private function accept(
        Tenant $tenant,
        string $token,
        string $quoteId,
        Branch $branch,
        Service $service,
        ?string $promoCode = null,
    ): TestResponse {
        $command = (string) Str::uuid();

        return $this->withToken($token)
            ->withHeader('X-Tenant-ID', $tenant->public_id)
            ->withHeader('Idempotency-Key', $command)
            ->postJson('/api/v1/orders', [
                'client_command_id' => $command,
                'quote_id' => $quoteId,
                'branch_id' => $branch->public_id,
                'fulfillment_method' => 'pickup',
                'promo_code' => $promoCode,
                'lines' => [
                    ['service_id' => $service->public_id, 'measured_quantity' => '2.3'],
                ],
            ]);
    }

    private function assertPromoRejected(TestResponse $response): void
    {
        $response->assertStatus(422);

        $fieldErrors = (array) ($response->json('error.field_errors') ?? []);
        $this->assertArrayHasKey('promo_code', $fieldErrors);
    }

    private function revise(
        Tenant $tenant,
        string $token,
        Order $order,
        int $expectedVersion,
        array $lines,
    ): TestResponse {
        return $this->withToken($token)
            ->withHeader('X-Tenant-ID', $tenant->public_id)
            ->postJson('/api/v1/orders/'.$order->public_id.'/revisions', [
                'expected_version' => $expectedVersion,
                'reason' => 'Customer corrected the weight',
                'lines' => $lines,
            ]);
    }
}

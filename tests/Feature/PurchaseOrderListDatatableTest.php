<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckLockScreen;
use App\Http\Middleware\ModuleAccess;
use App\Models\DirectPurchaseOrder;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PurchaseOrderListDatatableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckLockScreen::class, ModuleAccess::class]);
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create()->assignRole(Role::findOrCreate($role, 'web'));
    }

    private function rows(User $user, string $route): \Illuminate\Support\Collection
    {
        return collect($this->actingAs($user)
            ->getJson(route($route), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data'))
            ->keyBy('id');
    }

    public function test_regular_rows_group_status_and_sort_dates_by_timestamp(): void
    {
        $older = PurchaseOrder::factory()->create(['status' => 'ISSUED', 'created_at' => '2026-08-26 10:00:00']);
        $newer = PurchaseOrder::factory()->create(['status' => 'PENDING_APPROVAL', 'created_at' => '2026-11-24 10:00:00']);
        $closed = PurchaseOrder::factory()->create(['status' => 'CLOSED_BY_INACTIVITY']);

        $rows = $this->rows($this->userWithRole('buyer'), 'purchase-orders.datatable.regular');

        $this->assertSame('RECEIVE', $rows[$older->id]['ui']['state']['group']);
        $this->assertSame('AUTHORIZE', $rows[$newer->id]['ui']['state']['group']);
        $this->assertSame('Pendiente de autorización', $rows[$newer->id]['ui']['state']['label']);
        $this->assertSame('CLOSED', $rows[$closed->id]['ui']['state']['group']);
        $this->assertGreaterThan($rows[$older->id]['ui']['fecha_ts'], $rows[$newer->id]['ui']['fecha_ts']);
    }

    public function test_direct_rows_use_the_same_labels_and_send_plain_text_for_the_browser_to_escape(): void
    {
        $creator = $this->userWithRole('buyer');
        $creator->forceFill(['name' => '<img src=x onerror=alert(1)>'])->save();

        $order = DirectPurchaseOrder::factory()->create([
            'status' => 'PENDING_APPROVAL',
            'created_by' => $creator->id,
        ]);

        $ui = $this->rows($creator, 'purchase-orders.datatable.direct')[$order->id]['ui'];

        $this->assertSame('Pendiente de autorización', $ui['state']['label']);
        $this->assertSame('<img src=x onerror=alert(1)>', $ui['solicitante']);
    }

    public function test_receive_action_is_only_offered_to_users_the_reception_policy_allows(): void
    {
        $order = PurchaseOrder::factory()->create(['status' => 'ISSUED']);

        $buyerActions = collect($this->rows($this->userWithRole('buyer'), 'purchase-orders.datatable.regular')[$order->id]['ui']['actions']);
        $this->assertNotNull($buyerActions->firstWhere('key', 'receive'));

        $outsider = $this->userWithRole('accounting');
        $order->forceFill(['created_by' => $outsider->id])->save();

        $outsiderActions = collect($this->rows($outsider, 'purchase-orders.datatable.regular')[$order->id]['ui']['actions']);
        $this->assertNull($outsiderActions->firstWhere('key', 'receive'));
        $this->assertNotNull($outsiderActions->firstWhere('key', 'show'));
    }
}

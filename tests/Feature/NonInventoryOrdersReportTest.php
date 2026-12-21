<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckLockScreen;
use App\Http\Middleware\ModuleAccess;
use App\Models\CostCenter;
use App\Models\DirectPurchaseOrder;
use App\Models\DirectPurchaseOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NonInventoryOrdersReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_shows_only_assigned_center_and_totals_only_issued_items(): void
    {
        $this->withoutMiddleware([ModuleAccess::class, CheckLockScreen::class]);
        Role::findOrCreate('report_viewer');
        $user = User::factory()->create();
        $user->assignRole('report_viewer');
        $visible = CostCenter::factory()->create();
        $hidden = CostCenter::factory()->create();
        $user->costCenters()->attach($visible->id, ['is_active' => true, 'created_by' => $user->id]);
        foreach ([[$visible, 'ISSUED', 'visible issued'], [$visible, 'CANCELLED', 'visible cancelled'], [$hidden, 'ISSUED', 'secret item']] as [$center, $status, $description]) {
            $order = DirectPurchaseOrder::factory()->create(['status' => $status, 'issued_at' => now()]);
            DirectPurchaseOrderItem::factory()->create(['direct_purchase_order_id' => $order->id, 'cost_center_id' => $center->id,
                'description' => $description, 'expense_category_id' => null, 'budget_exempt_non_inventory' => true,
                'quantity' => 1, 'unit_price' => 100, 'iva_rate' => 16]);
        }

        $this->actingAs($user)->get(route('non-inventory-orders-report.index'))
            ->assertOk()->assertSee('visible issued')->assertSee('visible cancelled')->assertDontSee('secret item')
            ->assertSee('subtotal 100.00')->assertSee('total 116.00');
    }

    public function test_user_without_report_viewer_role_is_rejected(): void
    {
        $this->withoutMiddleware([ModuleAccess::class, CheckLockScreen::class]);
        $this->actingAs(User::factory()->create())
            ->get(route('non-inventory-orders-report.index'))->assertForbidden();
    }
}

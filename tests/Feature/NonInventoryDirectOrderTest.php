<?php

namespace Tests\Feature;

use App\Models\AuthorizerRole;
use App\Models\Company;
use App\Models\CostCenter;
use App\Models\DirectPurchaseOrder;
use App\Models\ProductService;
use App\Models\ReceivingLocation;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AuthorizerResolutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class NonInventoryDirectOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_direct_order_can_reserve_no_budget_for_non_inventory_product(): void
    {
        $this->withoutMiddleware();
        $user = User::factory()->create();
        $approver = User::factory()->create();
        $company = Company::factory()->create();
        $center = CostCenter::factory()->create(['company_id' => $company->id, 'status' => 'ACTIVO', 'budget_type' => 'ANNUAL']);
        $user->costCenters()->attach($center->id, ['is_active' => true, 'created_by' => $user->id]);
        $location = ReceivingLocation::factory()->create(['company_id' => $company->id]);
        $supplier = Supplier::factory()->create();
        $product = ProductService::factory()->create(['is_inventoriable' => false]);
        $role = AuthorizerRole::create(['name' => 'Gerencia', 'approval_limit' => 500000, 'display_order' => 1, 'is_active' => true]);
        $this->instance(AuthorizerResolutionService::class, Mockery::mock(AuthorizerResolutionService::class, function ($mock) use ($approver, $role) {
            $mock->shouldReceive('resolveForDirectPurchaseOrder')->andReturn(['approver_user' => $approver,
                'authorizer_role' => $role, 'effective_limit' => 500000, 'chain' => [], 'resolution_notes' => null]);
        }));
        $this->instance(\App\Services\CostCenterApprovalFlowService::class, Mockery::mock(\App\Services\CostCenterApprovalFlowService::class, function ($mock) {
            $mock->shouldReceive('initialize')->andReturn(false);
        }));

        $this->actingAs($user)->post(route('direct-purchase-orders.store'), [
            'supplier_id' => $supplier->id, 'company_id' => $company->id, 'receiving_location_id' => $location->id,
            'justification' => str_repeat('Compra urgente de aditivo para la operación. ', 3),
            'estimated_delivery_days' => 5, 'items' => [[
                'product_service_id' => $product->id, 'cost_center_id' => $center->id,
                'quantity' => 1, 'unit_price' => 100, 'iva_rate' => 16,
            ]],
        ])->assertRedirect(route('purchase-orders.index'))->assertSessionHasNoErrors();

        $order = DirectPurchaseOrder::query()->firstOrFail();
        $this->assertDatabaseHas('odc_direct_purchase_order_items', ['direct_purchase_order_id' => $order->id,
            'budget_exempt_non_inventory' => true, 'expense_category_id' => null, 'budget_cedula_id' => null]);
        $this->assertDatabaseMissing('budget_commitments', ['direct_purchase_order_id' => $order->id]);
        $this->assertSame($approver->id, $order->assigned_approver_id);
        $this->assertTrue($order->isApproverFor($approver));

        $this->actingAs($approver);
        $response = app(\App\Http\Controllers\DirectPurchaseOrderController::class)
            ->approve(\Illuminate\Http\Request::create('/', 'POST'), $order);
        $this->assertTrue($response->isRedirect());
        $this->assertSame('ISSUED', $order->fresh()->status);
        $this->assertDatabaseMissing('budget_commitments', ['direct_purchase_order_id' => $order->id]);
    }
}

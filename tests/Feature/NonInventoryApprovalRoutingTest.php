<?php

namespace Tests\Feature;

use App\Models\CostCenter;
use App\Models\DirectPurchaseOrder;
use App\Models\DirectPurchaseOrderItem;
use App\Models\User;
use App\Services\AuthorizerResolutionService;
use App\Services\CostCenterApprovalFlowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class NonInventoryApprovalRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_mixed_order_requires_maribel_then_regular_approver(): void
    {
        $maribel = User::factory()->create(['email' => 'maribel.garcia@totalgas.com', 'is_active' => true]);
        $regular = User::factory()->create();
        $center = CostCenter::factory()->create(['responsible_user_id' => User::factory()]);
        $order = DirectPurchaseOrder::factory()->create(['status' => 'PENDING_APPROVAL']);
        DirectPurchaseOrderItem::factory()->create(['direct_purchase_order_id' => $order->id, 'cost_center_id' => $center->id, 'budget_exempt_non_inventory' => true, 'expense_category_id' => null]);
        DirectPurchaseOrderItem::factory()->create(['direct_purchase_order_id' => $order->id, 'cost_center_id' => $center->id, 'budget_exempt_non_inventory' => false]);
        $this->app->instance(AuthorizerResolutionService::class, Mockery::mock(AuthorizerResolutionService::class, function ($mock) use ($regular) {
            $mock->shouldReceive('resolveForRequester')->andReturn(['approver_user' => $regular]);
        }));
        $flow = app(CostCenterApprovalFlowService::class);
        $this->assertTrue($flow->initialize($order));
        $this->assertSame($maribel->id, $order->fresh()->assigned_approver_id);
        $this->assertFalse($flow->advance($order->fresh(), $maribel, null));
        $this->assertSame('PENDING_APPROVAL', $order->fresh()->status);
        $this->assertSame($regular->id, $order->fresh()->assigned_approver_id);
        $this->assertTrue($flow->advance($order->fresh(), $regular, null));
    }

    public function test_missing_maribel_does_not_fall_back_to_another_authorizer(): void
    {
        $order = DirectPurchaseOrder::factory()->create();
        DirectPurchaseOrderItem::factory()->create(['direct_purchase_order_id' => $order->id, 'budget_exempt_non_inventory' => true]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('autorizadora de partidas no inventariables');
        app(CostCenterApprovalFlowService::class)->initialize($order);
    }

    public function test_contract_order_uses_its_own_lines_for_two_approvals(): void
    {
        $maribel = User::factory()->create(['email' => 'maribel.garcia@totalgas.com', 'is_active' => true]);
        $regular = User::factory()->create();
        $this->app->instance(AuthorizerResolutionService::class, Mockery::mock(AuthorizerResolutionService::class, function ($mock) use ($regular) {
            $mock->shouldReceive('resolveForRequester')->andReturn(['approver_user' => $regular]);
        }));
        $center = CostCenter::factory()->create(['responsible_user_id' => User::factory()]);
        $requisition = \App\Models\Requisition::factory()->create();
        $order = \App\Models\PurchaseOrder::factory()->create(['requisition_id' => $requisition->id, 'status' => 'PENDING_APPROVAL']);
        foreach ([true, false] as $exempt) {
            $item = \App\Models\RequisitionItem::factory()->create(['requisition_id' => $requisition->id, 'cost_center_id' => $center->id, 'budget_exempt_non_inventory' => $exempt]);
            \App\Models\PurchaseOrderItem::factory()->create(['purchase_order_id' => $order->id, 'requisition_item_id' => $item->id]);
        }
        $flow = app(CostCenterApprovalFlowService::class);
        $flow->initialize($order);
        $this->assertSame($maribel->id, $order->fresh()->assigned_approver_id);
        $this->assertFalse($flow->advance($order->fresh(), $maribel, null));
        $this->assertSame($regular->id, $order->fresh()->assigned_approver_id);
        $this->assertTrue($flow->advance($order->fresh(), $regular, null));
    }

    public function test_scoped_quotation_approval_cannot_change_other_parties_quantities(): void
    {
        $summary = \App\Models\QuotationSummary::factory()->create();
        $non = \App\Models\RequisitionItem::factory()->create(['budget_exempt_non_inventory' => true]);
        $regular = \App\Models\RequisitionItem::factory()->create(['budget_exempt_non_inventory' => false]);
        $nonResponse = \App\Models\RfqResponse::factory()->create(['requisition_item_id' => $non->id]);
        $regularResponse = \App\Models\RfqResponse::factory()->create(['requisition_item_id' => $regular->id]);
        $createItem = fn ($item, $response) => \App\Models\QuotationSummaryItem::create([
            'quotation_summary_id' => $summary->id, 'requisition_item_id' => $item->id,
            'rfq_response_id' => $response->id, 'quoted_quantity' => 10, 'approved_quantity' => 10,
            'unit_price' => 100, 'iva_rate' => 16,
        ]);
        $nonLine = $createItem($non, $nonResponse);
        $regularLine = $createItem($regular, $regularResponse);
        app(\App\Services\QuotationSummaryItemService::class)->applyApproval($summary, [
            ['id' => $nonLine->id, 'approved_quantity' => 5, 'approver_notes' => 'Ajuste'],
            ['id' => $regularLine->id, 'approved_quantity' => 0, 'approver_notes' => 'Intento'],
        ], fn ($item) => $item->requisitionItem?->budget_exempt_non_inventory === true);
        $this->assertEquals(5, $nonLine->fresh()->approved_quantity);
        $this->assertEquals(10, $regularLine->fresh()->approved_quantity);
        $this->assertSame('pending', $regularLine->fresh()->approval_status);
    }

    public function test_maribel_first_stage_of_mixed_quotation_does_not_emit_order(): void
    {
        $maribel = User::factory()->create(['email' => 'maribel.garcia@totalgas.com', 'is_active' => true]);
        $regular = User::factory()->create();
        $this->app->instance(AuthorizerResolutionService::class, Mockery::mock(AuthorizerResolutionService::class, function ($mock) use ($regular) {
            $mock->shouldReceive('resolveForRequester')->andReturn(['approver_user' => $regular]);
        }));
        $center = CostCenter::factory()->create(['responsible_user_id' => User::factory(), 'budget_type' => 'FREE_CONSUMPTION']);
        $req = \App\Models\Requisition::factory()->create(['status' => 'IN_APPROVAL']);
        $rfq = \App\Models\Rfq::factory()->create(['requisition_id' => $req->id, 'status' => 'EVALUATED']);
        $supplier = \App\Models\Supplier::factory()->create();
        $summary = \App\Models\QuotationSummary::factory()->create(['requisition_id' => $req->id, 'rfq_id' => $rfq->id, 'selected_supplier_id' => $supplier->id, 'total' => 2320]);
        $lines = [];
        foreach ([true, false] as $exempt) {
            $item = \App\Models\RequisitionItem::factory()->create(['requisition_id' => $req->id, 'cost_center_id' => $center->id, 'budget_exempt_non_inventory' => $exempt]);
            $response = \App\Models\RfqResponse::factory()->create(['rfq_id' => $rfq->id, 'supplier_id' => $supplier->id, 'requisition_item_id' => $item->id, 'status' => 'SUBMITTED', 'not_available' => false]);
            $lines[] = \App\Models\QuotationSummaryItem::create(['quotation_summary_id' => $summary->id, 'requisition_item_id' => $item->id, 'rfq_response_id' => $response->id, 'quoted_quantity' => 10, 'approved_quantity' => 10, 'unit_price' => 100]);
        }
        app(CostCenterApprovalFlowService::class)->initialize($summary);
        $this->actingAs($maribel);
        $request = \Illuminate\Http\Request::create('/', 'POST', ['status' => 'approved', 'items' => [
            ['id' => $lines[0]->id, 'approved_quantity' => 5, 'approver_notes' => 'Ajuste'],
            ['id' => $lines[1]->id, 'approved_quantity' => 0, 'approver_notes' => 'No autorizado'],
        ]]);
        app(\App\Http\Controllers\QuotationApprovalController::class)->handle($request, $summary->fresh());

        $this->assertEquals(5, $lines[0]->fresh()->approved_quantity);
        $this->assertEquals(10, $lines[1]->fresh()->approved_quantity);
        $this->assertSame($regular->id, $summary->fresh()->current_approver_user_id);
        $this->assertDatabaseMissing('purchase_orders', ['quotation_summary_id' => $summary->id]);
    }
}

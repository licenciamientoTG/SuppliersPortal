<?php

namespace Tests\Feature;

use App\Livewire\ContractRequisitionForm;
use App\Models\AnnualBudget;
use App\Models\BudgetCedula;
use App\Models\BudgetMonthlyDistribution;
use App\Models\BudgetProfile;
use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractProduct;
use App\Models\CostCenter;
use App\Models\Department;
use App\Models\ExpenseCategory;
use App\Models\ProductService;
use App\Models\PurchaseOrder;
use App\Models\ReceivingLocation;
use App\Models\Requisition;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\PurchaseOrderIssuedNotification;
use App\Services\ContractPurchaseOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class ContractRequisitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_creates_one_issued_po_per_supplier_and_notifies_supplier(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $supplier = Supplier::factory()->create();
        $company = Company::factory()->create(['is_active' => true]);
        $contract = Contract::factory()->create([
            'supplier_id' => $supplier->id,
            'company_id' => $company->id,
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $cp = ContractProduct::factory()->create([
            'contract_id' => $contract->id,
            'unit_price' => 200.00,
            'currency_code' => 'MXN',
        ]);

        $expenseCategory = ExpenseCategory::factory()->create();
        $budgetCedula = BudgetCedula::factory()->create(['expense_category_id' => $expenseCategory->id]);
        $costCenter = CostCenter::factory()->create([
            'company_id' => $company->id,
            'budget_type' => 'FREE_CONSUMPTION',
        ]);

        $requisition = Requisition::factory()->create([
            'source_type' => 'contract',
            'company_id' => $company->id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'requested_by' => $user->id,
        ]);

        $requisition->items()->create([
            'product_service_id' => $cp->product_service_id,
            'description' => 'Producto test',
            'item_category' => 'PRODUCTO',
            'product_code' => 'TEST-001',
            'quantity' => 5,
            'unit' => 'PZA',
            'expense_category_id' => $expenseCategory->id,
            'budget_cedula_id' => $budgetCedula->id,
            'cost_center_id' => $costCenter->id,
            'contract_id' => $contract->id,
            'contract_product_id' => $cp->id,
            'unit_price' => $cp->unit_price,
            'currency_code' => 'MXN',
        ]);

        $this->actingAs($user);
        app(ContractPurchaseOrderService::class)->generateFromRequisition($requisition);

        $this->assertDatabaseCount('purchase_orders', 1);

        $po = PurchaseOrder::first();
        $this->assertEquals('contract', $po->source_type);
        $this->assertEquals($supplier->id, $po->supplier_id);
        $this->assertNull($po->quotation_summary_id);
        $this->assertSame('ISSUED', $po->status);
        $this->assertNotNull($po->approved_at);
        $this->assertNotNull($po->issued_at);
        $this->assertDatabaseCount('purchase_order_items', 1);
        $this->assertEquals(1000.00, (float) $po->subtotal);
        $this->assertEquals(160.00, (float) $po->iva_amount);
        $this->assertEquals(1160.00, (float) $po->total);
        $this->assertSame('COMPLETED', $requisition->fresh()->status->value);

        Notification::assertSentTo($supplier, PurchaseOrderIssuedNotification::class);
    }

    public function test_two_suppliers_create_two_pos(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $company = Company::factory()->create(['is_active' => true]);

        $supplier1 = Supplier::factory()->create();
        $supplier2 = Supplier::factory()->create();

        $contract1 = Contract::factory()->create([
            'supplier_id' => $supplier1->id,
            'company_id' => $company->id,
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $contract2 = Contract::factory()->create([
            'supplier_id' => $supplier2->id,
            'company_id' => $company->id,
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $cp1 = ContractProduct::factory()->create(['contract_id' => $contract1->id, 'unit_price' => 100, 'currency_code' => 'MXN']);
        $cp2 = ContractProduct::factory()->create(['contract_id' => $contract2->id, 'unit_price' => 200, 'currency_code' => 'MXN']);

        $expenseCategory = ExpenseCategory::factory()->create();
        $budgetCedula = BudgetCedula::factory()->create(['expense_category_id' => $expenseCategory->id]);
        $costCenter = CostCenter::factory()->create(['company_id' => $company->id]);

        $requisition = Requisition::factory()->create([
            'source_type' => 'contract',
            'company_id' => $company->id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'requested_by' => $user->id,
        ]);

        foreach ([$cp1, $cp2] as $cp) {
            $requisition->items()->create([
                'product_service_id' => $cp->product_service_id,
                'description' => 'Test',
                'item_category' => 'PRODUCTO',
                'product_code' => 'TEST-'.$cp->id,
                'quantity' => 1,
                'unit' => 'PZA',
                'expense_category_id' => $expenseCategory->id,
                'budget_cedula_id' => $budgetCedula->id,
                'cost_center_id' => $costCenter->id,
                'contract_id' => $cp->contract_id,
                'contract_product_id' => $cp->id,
                'unit_price' => $cp->unit_price,
                'currency_code' => 'MXN',
            ]);
        }

        $this->actingAs($user);
        app(ContractPurchaseOrderService::class)->generateFromRequisition($requisition);

        $this->assertDatabaseCount('purchase_orders', 2);
        $this->assertDatabaseCount('purchase_order_items', 2);
        $this->assertDatabaseHas('purchase_orders', ['supplier_id' => $supplier1->id, 'status' => 'ISSUED']);
        $this->assertDatabaseHas('purchase_orders', ['supplier_id' => $supplier2->id, 'status' => 'ISSUED']);
    }

    public function test_service_blocks_mixed_currencies_for_same_supplier(): void
    {
        Notification::fake();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No se permite mezclar monedas distintas para el mismo proveedor');

        $user = User::factory()->create();
        $supplier = Supplier::factory()->create();
        $company = Company::factory()->create(['is_active' => true]);
        $contract = Contract::factory()->create([
            'supplier_id' => $supplier->id,
            'company_id' => $company->id,
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        $cp1 = ContractProduct::factory()->create(['contract_id' => $contract->id, 'unit_price' => 100, 'currency_code' => 'MXN']);
        $cp2 = ContractProduct::factory()->create(['contract_id' => $contract->id, 'unit_price' => 50, 'currency_code' => 'USD']);

        $expenseCategory = ExpenseCategory::factory()->create();
        $budgetCedula = BudgetCedula::factory()->create(['expense_category_id' => $expenseCategory->id]);
        $costCenter = CostCenter::factory()->create(['company_id' => $company->id]);

        $requisition = Requisition::factory()->create([
            'source_type' => 'contract',
            'company_id' => $company->id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'requested_by' => $user->id,
        ]);

        foreach ([$cp1, $cp2] as $cp) {
            $requisition->items()->create([
                'product_service_id' => $cp->product_service_id,
                'description' => 'Test',
                'item_category' => 'PRODUCTO',
                'product_code' => 'TEST-'.$cp->id,
                'quantity' => 1,
                'unit' => 'PZA',
                'expense_category_id' => $expenseCategory->id,
                'budget_cedula_id' => $budgetCedula->id,
                'cost_center_id' => $costCenter->id,
                'contract_id' => $cp->contract_id,
                'contract_product_id' => $cp->id,
                'unit_price' => $cp->unit_price,
                'currency_code' => $cp->currency_code,
            ]);
        }

        $this->actingAs($user);
        app(ContractPurchaseOrderService::class)->generateFromRequisition($requisition);
    }

    public function test_service_blocks_purchase_order_for_expired_contract(): void
    {
        $contract = Contract::factory()->expired()->create();

        $this->assertServiceRejectsContract($contract);
    }

    public function test_service_blocks_purchase_order_for_cancelled_contract(): void
    {
        $contract = Contract::factory()->cancelled()->create();

        $this->assertServiceRejectsContract($contract);
    }

    private function assertServiceRejectsContract(Contract $contract): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $cp = ContractProduct::factory()->create(['contract_id' => $contract->id, 'unit_price' => 100, 'currency_code' => 'MXN']);
        $expenseCategory = ExpenseCategory::factory()->create();
        $budgetCedula = BudgetCedula::factory()->create(['expense_category_id' => $expenseCategory->id]);
        $costCenter = CostCenter::factory()->create(['company_id' => $contract->company_id]);

        $requisition = Requisition::factory()->create([
            'source_type' => 'contract',
            'company_id' => $contract->company_id,
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'requested_by' => $user->id,
        ]);

        $requisition->items()->create([
            'product_service_id' => $cp->product_service_id,
            'description' => 'Test',
            'item_category' => 'PRODUCTO',
            'product_code' => 'TEST-'.$cp->id,
            'quantity' => 1,
            'unit' => 'PZA',
            'expense_category_id' => $expenseCategory->id,
            'budget_cedula_id' => $budgetCedula->id,
            'cost_center_id' => $costCenter->id,
            'contract_id' => $contract->id,
            'contract_product_id' => $cp->id,
            'unit_price' => $cp->unit_price,
            'currency_code' => 'MXN',
        ]);

        $this->actingAs($user);

        try {
            app(ContractPurchaseOrderService::class)->generateFromRequisition($requisition);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                "El contrato {$contract->folio} ya no esta vigente o el proveedor fue inactivado. No se puede generar la orden de compra.",
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('purchase_orders', 0);
    }

    public function test_livewire_submit_creates_completed_requisition_and_issued_po(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $department = Department::create([
            'name' => 'Compras por contrato',
            'abbreviated' => 'CPC',
            'is_active' => true,
        ]);
        $user->update(['department_id' => $department->id]);
        $company = Company::factory()->create(['is_active' => true]);
        $location = ReceivingLocation::factory()->create(['company_id' => $company->id]);
        $supplier = Supplier::factory()->create();

        $costCenter = CostCenter::factory()->create([
            'company_id' => $company->id,
            'budget_type' => 'ANNUAL',
            'created_by' => $user->id,
        ]);
        $user->companies()->attach($company->id);
        $user->costCenters()->attach($costCenter->id, [
            'is_default' => true,
            'is_active' => true,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $expenseCategory = ExpenseCategory::factory()->create();
        $budgetCedula = BudgetCedula::factory()->create(['expense_category_id' => $expenseCategory->id]);

        $annualBudget = AnnualBudget::create([
            'cost_center_id' => $costCenter->id,
            'fiscal_year' => (int) now()->year,
            'total_annual_amount' => 50000,
            'status' => 'APROBADO',
            'approved_by' => $user->id,
            'approved_at' => now(),
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        BudgetMonthlyDistribution::create([
            'annual_budget_id' => $annualBudget->id,
            'budget_cedula_id' => $budgetCedula->id,
            'expense_category_id' => $expenseCategory->id,
            'month' => (int) now()->month,
            'assigned_amount' => 50000,
            'consumed_amount' => 0,
            'committed_amount' => 0,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $product = ProductService::factory()->create([
            'product_type' => 'PRODUCTO',
            'code' => 'PROD-001',
            'short_name' => 'Bomba industrial',
            'technical_description' => 'Bomba industrial modelo X',
            'created_by' => $user->id,
        ]);

        // Clasificación presupuestal requerida por classificationForProduct()
        $account = \App\Models\Account::factory()->create([
            'legacy_expense_category_id' => $expenseCategory->id,
        ]);
        $subaccount = \App\Models\Subaccount::factory()->create([
            'account_id' => $account->id,
            'legacy_budget_cedula_id' => $budgetCedula->id,
        ]);
        $product->subaccounts()->sync([$subaccount->id]);
        $user->subaccounts()->sync([$subaccount->id]);

        $contract = Contract::factory()->create([
            'supplier_id' => $supplier->id,
            'company_id' => $company->id,
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $contractProduct = ContractProduct::factory()->create([
            'contract_id' => $contract->id,
            'product_service_id' => $product->id,
            'unit_price' => 500,
            'currency_code' => 'MXN',
            'unit_of_measure' => 'PZA',
        ]);

        $this->actingAs($user);

        Livewire::test(ContractRequisitionForm::class)
            ->set('company_id', $company->id)
            ->set('required_date', now()->addDay()->toDateString())
            ->set('receiving_location_id', $location->id)
            ->set('newItem.contract_id', $contract->id)
            ->set('newItem.contract_product_id', $contractProduct->id)
            ->set('newItem.quantity', 2)
            ->set('newItem.cost_center_id', $costCenter->id)
            ->set('newItem.expense_category_id', $expenseCategory->id)
            ->set('newItem.budget_cedula_id', $budgetCedula->id)
            ->call('addItem')
            ->assertSet('items.0.product_name', 'Bomba industrial')
            ->call('submit')
            ->assertHasNoErrors();

        $requisition = Requisition::first();
        $this->assertNotNull($requisition);
        $this->assertSame('contract', $requisition->source_type);
        $this->assertSame('COMPLETED', $requisition->status->value);
        $this->assertDatabaseCount('requisition_items', 1);
        $this->assertDatabaseHas('requisition_items', [
            'requisition_id' => $requisition->id,
            'item_category' => 'PRODUCTO',
            'product_code' => 'PROD-001',
            'description' => 'Bomba industrial modelo X',
            'budget_cedula_id' => $budgetCedula->id,
            'cost_center_id' => $costCenter->id,
        ]);
        $this->assertDatabaseHas('purchase_orders', [
            'requisition_id' => $requisition->id,
            'supplier_id' => $supplier->id,
            'status' => 'ISSUED',
            'source_type' => 'contract',
        ]);
        Notification::assertSentTo($supplier, PurchaseOrderIssuedNotification::class);
    }

    public function test_non_inventoriable_contract_requisition_does_not_need_budget(): void
    {
        $user = User::factory()->create();
        $maribel = User::factory()->create(['email' => 'maribel.garcia@totalgas.com', 'is_active' => true]);
        $company = Company::factory()->create(['is_active' => true]);
        $location = ReceivingLocation::factory()->create(['company_id' => $company->id]);
        $center = CostCenter::factory()->create(['company_id' => $company->id, 'budget_type' => 'ANNUAL', 'status' => 'ACTIVO']);
        $user->companies()->attach($company->id);
        $user->costCenters()->attach($center->id, ['is_active' => true]);
        $product = ProductService::factory()->create(['is_inventoriable' => false]);
        $contract = Contract::factory()->create(['company_id' => $company->id, 'supplier_id' => Supplier::factory(), 'status' => 'active']);
        $contractProduct = ContractProduct::factory()->create(['contract_id' => $contract->id, 'product_service_id' => $product->id, 'currency_code' => 'MXN']);
        $this->actingAs($user);

        Livewire::test(ContractRequisitionForm::class)
            ->set('company_id', $company->id)->set('receiving_location_id', $location->id)
            ->set('newItem.contract_id', $contract->id)->set('newItem.contract_product_id', $contractProduct->id)
            ->set('newItem.quantity', 1)->set('newItem.cost_center_id', $center->id)
            ->call('addItem')->assertHasNoErrors()->call('submit')->assertHasNoErrors();

        $this->assertDatabaseHas('requisition_items', ['product_service_id' => $product->id, 'budget_exempt_non_inventory' => true,
            'expense_category_id' => null, 'budget_cedula_id' => null]);
        $this->assertDatabaseCount('budget_commitments', 0);
        $this->assertDatabaseHas('purchase_orders', ['assigned_approver_id' => $maribel->id, 'status' => 'PENDING_APPROVAL']);
        $order = \App\Models\PurchaseOrder::query()->where('assigned_approver_id', $maribel->id)->firstOrFail();
        $this->actingAs($maribel);
        app(\App\Http\Controllers\PurchaseOrderController::class)->approve(
            $order, app(\App\Services\BudgetAllocationService::class), app(\App\Services\ApprovalDelegationService::class),
            app(\App\Services\ApprovalDecisionService::class), app(\App\Services\CostCenterApprovalFlowService::class),
        );
        $this->assertSame('ISSUED', $order->fresh()->status);
        $this->assertDatabaseCount('budget_commitments', 0);
    }

    public function test_livewire_contract_catalog_is_scoped_to_user_access(): void
    {
        $user = User::factory()->create();
        $department = Department::create([
            'name' => 'Compras por contrato',
            'abbreviated' => 'CPC',
            'is_active' => true,
        ]);
        $user->update(['department_id' => $department->id]);

        $profile = BudgetProfile::factory()->create([
            'department_id' => $department->id,
        ]);
        $allowedSubaccount = \App\Models\Subaccount::factory()->create();
        $blockedSubaccount = \App\Models\Subaccount::factory()->create();
        $profile->subaccounts()->sync([$allowedSubaccount->id]);
        $user->budgetProfiles()->sync([$profile->id]);

        $assignedCompany = Company::factory()->create();
        $unassignedCompany = Company::factory()->create();
        $user->companies()->attach($assignedCompany->id);

        $assignedCostCenter = CostCenter::factory()->create([
            'company_id' => $assignedCompany->id,
        ]);
        $unassignedCostCenter = CostCenter::factory()->create([
            'company_id' => $assignedCompany->id,
        ]);
        $user->costCenters()->attach($assignedCostCenter->id, [
            'is_active' => true,
        ]);

        $allowedProduct = ProductService::factory()->create();
        $allowedProduct->subaccounts()->sync([$allowedSubaccount->id]);
        $blockedProduct = ProductService::factory()->create();
        $blockedProduct->subaccounts()->sync([$blockedSubaccount->id]);

        $supplier = Supplier::factory()->create();
        $allowedContract = Contract::factory()->create([
            'company_id' => $assignedCompany->id,
            'supplier_id' => $supplier->id,
        ]);
        ContractProduct::factory()->create([
            'contract_id' => $allowedContract->id,
            'product_service_id' => $allowedProduct->id,
        ]);

        $blockedContract = Contract::factory()->create([
            'company_id' => $assignedCompany->id,
            'supplier_id' => $supplier->id,
        ]);
        ContractProduct::factory()->create([
            'contract_id' => $blockedContract->id,
            'product_service_id' => $blockedProduct->id,
        ]);

        $otherCompanyContract = Contract::factory()->create([
            'company_id' => $unassignedCompany->id,
            'supplier_id' => $supplier->id,
        ]);
        ContractProduct::factory()->create([
            'contract_id' => $otherCompanyContract->id,
            'product_service_id' => $allowedProduct->id,
        ]);

        $this->actingAs($user);

        $component = Livewire::test(ContractRequisitionForm::class);

        $this->assertSame(
            [$assignedCompany->id],
            $component->instance()->companies->pluck('id')->all()
        );

        $component
            ->set('company_id', $assignedCompany->id)
            ->assertSet('eligibleContracts', function ($contracts) use ($allowedContract, $blockedContract, $otherCompanyContract) {
                $ids = collect($contracts)->pluck('id')->all();

                return in_array($allowedContract->id, $ids, true)
                    && ! in_array($blockedContract->id, $ids, true)
                    && ! in_array($otherCompanyContract->id, $ids, true);
            });

        $this->assertSame(
            [$assignedCostCenter->id],
            $component->instance()->availableCostCenters->pluck('id')->all()
        );

        $component->set('newItem.contract_id', $allowedContract->id);

        $this->assertSame(
            [$allowedProduct->id],
            $component->instance()->newItemContractProducts->pluck('product_service_id')->all()
        );
        $this->assertNotContains($unassignedCostCenter->id, $component->instance()->availableCostCenters->pluck('id')->all());
    }
}

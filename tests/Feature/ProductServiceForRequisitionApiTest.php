<?php

namespace Tests\Feature;

use App\Enum\ProductServiceStatus;
use App\Models\Account;
use App\Models\BudgetCedula;
use App\Models\Category;
use App\Models\Company;
use App\Models\CostCenter;
use App\Models\ExpenseCategory;
use App\Models\ProductService;
use App\Models\Subaccount;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductServiceForRequisitionApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_staff_can_load_active_products_for_an_assigned_cost_center(): void
    {
        $context = $this->createContext();

        $response = $this->actingAs($context['user'])
            ->getJson(route('products-services.api.active-for-requisitions', [
                'company_id' => $context['company']->id,
                'cost_center_id' => $context['costCenter']->id,
            ]));

        $response->assertOk();
        $response->assertJsonFragment([
            'id' => $context['product']->id,
            'code' => 'PROD-000001',
            'short_name' => 'Licencia M365',
        ]);
    }

    public function test_non_inventoriable_product_without_subaccount_is_selectable(): void
    {
        $context = $this->createContext();
        $product = ProductService::factory()->create([
            'short_name' => 'Aditivo sin subcuenta', 'is_inventoriable' => false,
            'status' => ProductServiceStatus::ACTIVE->value, 'is_active' => true,
        ]);

        $this->actingAs($context['user'])->getJson(route('products-services.api.active-for-requisitions', [
            'company_id' => $context['company']->id, 'cost_center_id' => $context['costCenter']->id,
            'search' => 'Aditivo sin subcuenta',
        ]))->assertOk()->assertJsonFragment(['id' => $product->id, 'is_inventoriable' => false]);
    }

    public function test_new_requisition_can_save_non_inventoriable_without_budget_classification(): void
    {
        $context = $this->createContext();
        $product = ProductService::factory()->create([
            'is_inventoriable' => false, 'status' => ProductServiceStatus::ACTIVE->value, 'is_active' => true,
        ]);
        $location = \App\Models\ReceivingLocation::factory()->create(['company_id' => $context['company']->id]);
        $this->actingAs($context['user']);

        \Livewire\Livewire::test(\App\Livewire\RequisitionForm::class)
            ->set('company_id', $context['company']->id)
            ->set('receiving_location_id', $location->id)
            ->call('addItem', [
                'product_id' => $product->id, 'product_name' => $product->short_name,
                'quantity' => 1, 'unit' => 'LITRO', 'cost_center_id' => $context['costCenter']->id,
                'cost_center_name' => $context['costCenter']->name, 'purchase_type' => 'Gasto Staff',
            ])
            ->call('saveDraft');

        $this->assertDatabaseHas('requisition_items', [
            'product_service_id' => $product->id, 'budget_exempt_non_inventory' => true,
            'expense_category_id' => null, 'budget_cedula_id' => null,
        ]);
    }

    public function test_purchase_order_user_can_load_products_without_requisition_view_access(): void
    {
        $context = $this->createContext();
        $context['user']->roles()->first()->syncPermissions(['ordenes_compra.ver']);

        $this->actingAs($context['user'])
            ->getJson(route('products-services.api.active-for-requisitions', [
                'company_id' => $context['company']->id,
                'cost_center_id' => $context['costCenter']->id,
            ]))
            ->assertOk()
            ->assertJsonFragment(['id' => $context['product']->id]);
    }

    public function test_staff_cannot_load_products_for_an_unassigned_cost_center(): void
    {
        $context = $this->createContext();

        $otherUser = User::factory()->create();
        $otherUser->assignRole('staff');
        $otherUser->companies()->attach($context['company']->id);

        $response = $this->actingAs($otherUser)
            ->getJson(route('products-services.api.active-for-requisitions', [
                'company_id' => $context['company']->id,
                'cost_center_id' => $context['costCenter']->id,
            ]));

        $response->assertForbidden();
        $response->assertJsonFragment([
            'success' => false,
            'message' => 'No tienes permiso para consultar este centro de costo.',
        ]);
    }

    public function test_staff_can_load_global_products_by_allowed_subaccount_from_any_assigned_company(): void
    {
        $context = $this->createContext();

        $expenseCategory = ExpenseCategory::factory()->create([
            'code' => 'TEC',
            'name' => 'Tecnologia',
            'status' => 'ACTIVO',
        ]);
        $budgetCedula = BudgetCedula::factory()->create([
            'expense_category_id' => $expenseCategory->id,
            'name' => 'Apps y software',
            'status' => 'ACTIVO',
        ]);
        $account = Account::factory()->create([
            'legacy_expense_category_id' => $expenseCategory->id,
            'name' => 'Tecnologia',
        ]);
        $subaccount = Subaccount::factory()->create([
            'account_id' => $account->id,
            'legacy_budget_cedula_id' => $budgetCedula->id,
            'name' => 'Apps y software',
        ]);

        $appSoftwareProduct = ProductService::create([
            'code' => 'PROD-APP001',
            'technical_description' => 'Servicio de suscripcion para aplicaciones y software.',
            'short_name' => 'App y Software',
            'product_type' => 'SERVICIO',
            'unit_of_measure' => 'SERVICIO',
            'estimated_price' => 1500,
            'currency_code' => 'MXN',
            'status' => ProductServiceStatus::ACTIVE->value,
            'is_active' => true,
            'account_major' => '6000',
            'account_sub' => '6100',
            'account_subsub' => '6101',
            'created_by' => $context['user']->id,
        ]);
        $appSoftwareProduct->subaccounts()->sync([$subaccount->id]);

        $context['user']->subaccounts()->sync([$subaccount->id]);

        $response = $this->actingAs($context['user'])
            ->getJson(route('products-services.api.active-for-requisitions', [
                'company_id' => $context['company']->id,
                'cost_center_id' => $context['costCenter']->id,
            ]));

        $response->assertOk();
        $response->assertJsonFragment([
            'id' => $appSoftwareProduct->id,
            'short_name' => 'App y Software',
        ]);
        $response->assertJsonFragment([
            'expense_category_name' => 'Tecnologia',
            'budget_cedula_name' => 'Apps y software',
        ]);
    }

    private function createContext(): array
    {
        $user = User::factory()->create();
        $user->assignRole('staff');

        $company = Company::create([
            'code' => 'DGA',
            'name' => 'Diaz Gas',
            'legal_name' => 'Diaz Gas SA',
            'is_active' => true,
        ]);

        $category = Category::create([
            'name' => 'TECNOLOGIA',
            'description' => 'Tecnologia',
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $costCenter = CostCenter::create([
            'code' => '00184',
            'name' => 'APLICACIONES Y SOFTWARE',
            'purchase_type' => 'Gasto Staff',
            'category_id' => $category->id,
            'company_id' => $company->id,
            'responsible_user_id' => $user->id,
            'budget_type' => 'ANNUAL',
            'status' => 'ACTIVO',
            'created_by' => $user->id,
        ]);

        $product = ProductService::create([
            'code' => 'PROD-000001',
            'technical_description' => 'Licencia Microsoft 365 Business Standard anual.',
            'short_name' => 'Licencia M365',
            'product_type' => 'SERVICIO',
            'unit_of_measure' => 'SERVICIO',
            'estimated_price' => 1000,
            'currency_code' => 'MXN',
            'status' => ProductServiceStatus::ACTIVE->value,
            'is_active' => true,
            'account_major' => '6000',
            'account_sub' => '6100',
            'account_subsub' => '6101',
            'created_by' => $user->id,
        ]);

        $expenseCategory = ExpenseCategory::factory()->create([
            'status' => 'ACTIVO',
        ]);
        $budgetCedula = BudgetCedula::factory()->create([
            'expense_category_id' => $expenseCategory->id,
            'status' => 'ACTIVO',
        ]);
        $account = Account::factory()->create([
            'legacy_expense_category_id' => $expenseCategory->id,
        ]);
        $subaccount = Subaccount::factory()->create([
            'account_id' => $account->id,
            'legacy_budget_cedula_id' => $budgetCedula->id,
        ]);
        $product->subaccounts()->sync([$subaccount->id]);
        $user->subaccounts()->sync([$subaccount->id]);

        $user->companies()->attach($company->id);
        $user->costCenters()->attach($costCenter->id, [
            'is_active' => true,
            'is_default' => true,
        ]);

        return [
            'user' => $user,
            'company' => $company,
            'category' => $category,
            'costCenter' => $costCenter,
            'product' => $product,
        ];
    }
}

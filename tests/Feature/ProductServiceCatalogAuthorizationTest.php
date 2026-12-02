<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckLockScreen;
use App\Http\Middleware\ModuleAccess;
use App\Models\ProductService;
use App\Models\Subaccount;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductServiceCatalogAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([ModuleAccess::class, CheckLockScreen::class]);
        $this->seed(RolePermissionSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_buyer_cannot_change_status_or_delete_products(): void
    {
        $buyer = $this->userWithRole('buyer');
        $pending = ProductService::factory()->create(['status' => 'PENDING', 'is_active' => false]);
        $active = ProductService::factory()->create();

        $this->actingAs($buyer)->postJson(route('products-services.approve', $pending))->assertForbidden();
        $this->actingAs($buyer)->postJson(route('products-services.reject', $pending), [
            'rejection_reason' => 'Motivo suficientemente largo',
        ])->assertForbidden();
        $this->actingAs($buyer)->postJson(route('products-services.deactivate', $active))->assertForbidden();
        $this->actingAs($buyer)->deleteJson(route('products-services.destroy', $active))->assertForbidden();

        $this->assertSame('PENDING', $pending->fresh()->status);
        $this->assertSame('ACTIVE', $active->fresh()->status);
        $this->assertNotSoftDeleted($active);
    }

    public function test_catalog_admin_changes_status_through_json_without_leaving_the_list(): void
    {
        $admin = $this->userWithRole('catalog_admin');
        $product = ProductService::factory()->create();

        $this->actingAs($admin)
            ->postJson(route('products-services.deactivate', $product))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame('INACTIVE', $product->fresh()->status);

        $pending = ProductService::factory()->create(['status' => 'PENDING', 'is_active' => false]);

        $this->actingAs($admin)
            ->postJson(route('products-services.reject', $pending), ['rejection_reason' => 'corto'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('rejection_reason');

        $this->actingAs($admin)
            ->postJson(route('products-services.reject', $pending), ['rejection_reason' => 'Falta la ficha técnica del proveedor'])
            ->assertOk();

        $this->assertSame('REJECTED', $pending->fresh()->status);
    }

    public function test_catalog_admin_can_delete_unused_product_via_json(): void
    {
        $admin = $this->userWithRole('catalog_admin');
        $product = ProductService::factory()->create();

        $this->actingAs($admin)->deleteJson(route('products-services.destroy', $product))->assertOk();

        $this->assertSoftDeleted($product);
    }

    public function test_index_only_offers_status_actions_to_catalog_admins(): void
    {
        $this->actingAs($this->userWithRole('buyer'))
            ->get(route('products-services.index'))
            ->assertOk()
            ->assertSee('"manageStatus":false', false)
            ->assertSee('"delete":false', false);

        $this->actingAs($this->userWithRole('catalog_admin'))
            ->get(route('products-services.index'))
            ->assertOk()
            ->assertSee('"manageStatus":true', false)
            ->assertSee('"delete":true', false);
    }

    public function test_datatable_marks_active_products_without_subaccount_as_incomplete_and_omits_internal_fields(): void
    {
        $admin = $this->userWithRole('superadmin');

        $complete = ProductService::factory()->create(['code' => 'PROD-COMPLETO', 'internal_notes' => 'secreto']);
        $complete->subaccounts()->sync([Subaccount::factory()->create(['is_active' => true])->id]);

        ProductService::factory()->create(['code' => 'PROD-SINSUB']);
        ProductService::factory()->create(['code' => 'PROD-PEND', 'status' => 'PENDING', 'is_active' => false]);

        $rows = collect($this->actingAs($admin)->getJson(route('products-services.datatable'))
            ->assertOk()
            ->json('data'))->keyBy('code');

        $this->assertSame('ACTIVE', $rows['PROD-COMPLETO']['state']);
        $this->assertSame('INCOMPLETE', $rows['PROD-SINSUB']['state']);
        $this->assertSame('PENDING', $rows['PROD-PEND']['state']);
        $this->assertArrayNotHasKey('internal_notes', $rows['PROD-COMPLETO']);
        $this->assertArrayNotHasKey('actions', $rows['PROD-COMPLETO']);
    }
}

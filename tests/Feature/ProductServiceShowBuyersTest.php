<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckLockScreen;
use App\Http\Middleware\ModuleAccess;
use App\Models\BudgetProfile;
use App\Models\Department;
use App\Models\ProductService;
use App\Models\Subaccount;
use App\Models\User;
use App\Services\BudgetAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductServiceShowBuyersTest extends TestCase
{
    use RefreshDatabase;

    private function department(string $name): Department
    {
        return Department::create(['name' => $name, 'abbreviated' => substr($name, 0, 4), 'is_active' => true]);
    }

    public function test_buyers_for_product_mirrors_the_user_access_rule(): void
    {
        $compras = $this->department('Compras');
        $otro = $this->department('Operaciones');

        $sub = Subaccount::factory()->create(['is_active' => true]);
        $otherSub = Subaccount::factory()->create(['is_active' => true]);

        $profile = BudgetProfile::factory()->create(['department_id' => $compras->id, 'name' => 'Perfil Compras', 'is_active' => true]);
        $profile->subaccounts()->sync([$sub->id]);

        $eligible = User::factory()->create(['name' => 'Ana Elegible', 'department_id' => $compras->id, 'is_active' => true]);
        $wrongDept = User::factory()->create(['name' => 'Beto Otro Depto', 'department_id' => $otro->id, 'is_active' => true]);
        $inactive = User::factory()->create(['name' => 'Ciro Inactivo', 'department_id' => $compras->id, 'is_active' => false]);
        $profile->users()->sync([$eligible->id, $wrongDept->id, $inactive->id]);

        $direct = User::factory()->create(['name' => 'Dora Directa', 'department_id' => $otro->id, 'is_active' => true]);
        $direct->subaccounts()->sync([$sub->id]);

        $unrelated = BudgetProfile::factory()->create(['department_id' => $compras->id, 'is_active' => true]);
        $unrelated->subaccounts()->sync([$otherSub->id]);

        $product = ProductService::factory()->create();
        $product->subaccounts()->sync([$sub->id]);

        $access = app(BudgetAccessService::class)->buyersForProduct($product);

        $buyerIds = $access['buyers']->pluck('user.id')->sort()->values()->all();
        $this->assertSame(collect([$eligible->id, $direct->id])->sort()->values()->all(), $buyerIds);
        $this->assertSame([$profile->id], $access['profiles']->pluck('id')->all());
        $this->assertSame([$wrongDept->id], $access['profiles']->first()->blocked_users->pluck('id')->all());

        // Debe coincidir con la regla directa usuario → producto.
        $service = app(BudgetAccessService::class);
        $this->assertTrue($service->userCanUseProduct($eligible, $product->id));
        $this->assertTrue($service->userCanUseProduct($direct, $product->id));
        $this->assertFalse($service->userCanUseProduct($wrongDept, $product->id));
    }

    public function test_show_page_lists_profiles_and_users_with_access(): void
    {
        $this->withoutMiddleware([ModuleAccess::class, CheckLockScreen::class]);

        $compras = $this->department('Compras');
        $sub = Subaccount::factory()->create(['is_active' => true]);
        $profile = BudgetProfile::factory()->create(['department_id' => $compras->id, 'name' => 'Perfil Compras', 'is_active' => true]);
        $profile->subaccounts()->sync([$sub->id]);
        $buyer = User::factory()->create(['name' => 'Ana Elegible', 'department_id' => $compras->id, 'is_active' => true]);
        $profile->users()->sync([$buyer->id]);

        $product = ProductService::factory()->create();
        $product->subaccounts()->sync([$sub->id]);

        $this->actingAs(User::factory()->create())
            ->get(route('products-services.show', $product))
            ->assertOk()
            ->assertSee('Quién puede solicitarlo')
            ->assertSee('Perfil Compras')
            ->assertSee('Ana Elegible');
    }

    public function test_show_page_warns_when_product_has_no_subaccounts(): void
    {
        $this->withoutMiddleware([ModuleAccess::class, CheckLockScreen::class]);

        $product = ProductService::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('products-services.show', $product))
            ->assertOk()
            ->assertSee('Nadie puede solicitar este producto');
    }
}

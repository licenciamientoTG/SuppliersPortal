<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckLockScreen;
use App\Http\Middleware\ModuleAccess;
use App\Models\Company;
use App\Models\CostCenter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyListManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([ModuleAccess::class, CheckLockScreen::class]);
        $this->actingAs(User::factory()->create());
    }

    public function test_company_in_use_is_not_deleted_and_the_reason_is_explained(): void
    {
        $company = Company::factory()->create(['name' => 'Gasomex']);
        CostCenter::factory()->count(2)->create(['company_id' => $company->id]);
        $company->users()->attach(User::factory()->create());

        $this->deleteJson(route('companies.destroy', $company))
            ->assertStatus(422)
            ->assertJsonPath('in_use', true)
            ->assertJsonPath('message', 'No se puede eliminar Gasomex: tiene 2 centros de costo y 1 usuario asignado. Desactívala para que deje de usarse.');

        $this->assertModelExists($company);
        $this->assertSame(1, $company->users()->count());
    }

    public function test_unused_company_can_be_deleted(): void
    {
        $company = Company::factory()->create();

        $this->deleteJson(route('companies.destroy', $company))->assertOk()->assertJsonPath('success', true);

        $this->assertModelMissing($company);
    }

    public function test_company_can_be_deactivated_and_reactivated_from_the_list(): void
    {
        $company = Company::factory()->create(['is_active' => true]);

        $this->patchJson(route('companies.toggle-active', $company))->assertOk()->assertJsonPath('active', false);
        $this->assertFalse($company->fresh()->is_active);

        $this->patchJson(route('companies.toggle-active', $company))->assertOk()->assertJsonPath('active', true);
    }

    public function test_datatable_reports_usage_missing_fiscal_data_and_sends_plain_text(): void
    {
        $used = Company::factory()->create(['name' => '<img src=x onerror=alert(1)>', 'legal_name' => null, 'rfc' => 'TGA010101AAA']);
        CostCenter::factory()->create(['company_id' => $used->id]);
        $unused = Company::factory()->create();

        $rows = collect($this->getJson(route('companies.datatable'))->assertOk()->json('data'))->keyBy('id');

        $this->assertSame(['id', 'ui'], array_keys($rows[$used->id]));
        $this->assertSame('<img src=x onerror=alert(1)>', $rows[$used->id]['ui']['name']);
        $this->assertSame('1 centro de costo', $rows[$used->id]['ui']['in_use']);
        $this->assertContains('razón social', $rows[$used->id]['ui']['missing']);
        $this->assertNotContains('RFC', $rows[$used->id]['ui']['missing']);
        $this->assertSame('', $rows[$unused->id]['ui']['in_use']);
    }
}

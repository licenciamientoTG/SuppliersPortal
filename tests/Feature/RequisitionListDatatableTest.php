<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckLockScreen;
use App\Http\Middleware\ModuleAccess;
use App\Models\QuotationSummary;
use App\Models\Requisition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RequisitionListDatatableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckLockScreen::class, ModuleAccess::class]);
    }

    private function rows(User $user): Collection
    {
        return collect($this->actingAs($user)
            ->getJson(route('requisitions.datatable'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data'))
            ->keyBy('id');
    }

    private function actionKeys(array $row): array
    {
        return array_column($row['ui']['actions'], 'key');
    }

    public function test_rows_only_send_what_the_list_shows_as_plain_text(): void
    {
        $requester = User::factory()->create(['name' => 'Ana & <Compras>']);
        $requisition = Requisition::factory()->create([
            'requested_by' => $requester->id,
            'created_by' => $requester->id,
            'status' => 'PENDING',
            'description' => 'Tóner & papel <urgente>',
            'created_at' => '2026-11-24 10:00:00',
        ]);

        $row = $this->rows($requester)[$requisition->id];

        $this->assertSame(['id', 'ui'], array_keys($row));
        $this->assertSame('Tóner & papel <urgente>', $row['ui']['title']);
        $this->assertSame('Ana & <Compras>', $row['ui']['requester']);
        $this->assertSame('VALIDATE', $row['ui']['state']['group']);
        $this->assertSame('Pendiente de validación', $row['ui']['state']['label']);
        $this->assertSame('Compras la valida', $row['ui']['state']['next']);
        $this->assertSame('2026-11-24', $row['ui']['fecha_iso']);
        $this->assertArrayNotHasKey('items', $row);
        $this->assertArrayNotHasKey('rfqs', $row);
    }

    public function test_mine_marks_where_the_current_user_has_the_next_step(): void
    {
        $requester = User::factory()->create();
        $draft = Requisition::factory()->create(['requested_by' => $requester->id, 'created_by' => $requester->id, 'status' => 'DRAFT']);
        $pending = Requisition::factory()->create(['requested_by' => $requester->id, 'created_by' => $requester->id, 'status' => 'PENDING']);

        $rows = $this->rows($requester);
        $this->assertTrue($rows[$draft->id]['ui']['mine']);
        $this->assertFalse($rows[$pending->id]['ui']['mine']);

        $buyer = User::factory()->create()->assignRole(Role::findOrCreate('buyer', 'web'));
        $rows = $this->rows($buyer);
        $this->assertTrue($rows[$pending->id]['ui']['mine']);
        $this->assertFalse($rows[$draft->id]['ui']['mine']);
    }

    public function test_assigned_approver_sees_the_requisition_as_pending_and_named_in_the_next_step(): void
    {
        $approver = User::factory()->create(['name' => 'Laura Directora']);
        $requisition = Requisition::factory()->create(['status' => 'IN_APPROVAL']);
        QuotationSummary::factory()->create([
            'requisition_id' => $requisition->id,
            'current_approver_user_id' => $approver->id,
            'approval_status' => 'pending',
        ]);

        $ui = $this->rows($approver)[$requisition->id]['ui'];

        $this->assertTrue($ui['mine']);
        $this->assertSame('APPROVE', $ui['state']['group']);
        $this->assertSame('Autoriza Laura Directora', $ui['state']['next']);
    }

    public function test_edit_is_only_offered_where_the_edit_form_accepts_it(): void
    {
        $owner = User::factory()->create();
        $draft = Requisition::factory()->create(['requested_by' => $owner->id, 'created_by' => $owner->id, 'status' => 'DRAFT']);
        $paused = Requisition::factory()->create(['requested_by' => $owner->id, 'created_by' => $owner->id, 'status' => 'PAUSED']);

        $rows = $this->rows($owner);

        $this->assertContains('edit', $this->actionKeys($rows[$draft->id]));
        $this->assertNotContains('edit', $this->actionKeys($rows[$paused->id]));
        $this->assertContains('cancel', $this->actionKeys($rows[$paused->id]));

        // Compras ve la requisición, pero solo quien la solicitó puede cancelarla.
        $buyer = User::factory()->create()->assignRole(Role::findOrCreate('buyer', 'web'));
        $this->assertSame(['show'], $this->actionKeys($this->rows($buyer)[$paused->id]));
    }

    public function test_cancellation_reason_needs_at_least_ten_characters_on_the_server(): void
    {
        $owner = User::factory()->create();
        $requisition = Requisition::factory()->create(['requested_by' => $owner->id, 'created_by' => $owner->id, 'status' => 'PENDING']);

        $this->actingAs($owner)
            ->from(route('requisitions.index'))
            ->put(route('requisitions.cancel', $requisition), ['cancellation_reason' => 'corto'])
            ->assertSessionHasErrors('cancellation_reason');

        $this->assertSame('PENDING', $requisition->fresh()->status->value);
    }
}

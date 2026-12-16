<?php

namespace Tests\Feature;

use App\Models\QuotationSummary;
use App\Models\Requisition;
use App\Models\Rfq;
use App\Models\User;
use App\Services\AuthorizationInboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CancelledRequisitionQuotationApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_cancelled_requisition_is_excluded_from_inbox_and_cannot_be_approved(): void
    {
        $user = User::factory()->create();
        $cancelled = $this->summaryFor($user, 'CANCELLED', 'EVALUATED');
        $active = $this->summaryFor($user, 'IN_APPROVAL', 'EVALUATED');

        $this->assertEquals([$active->id], QuotationSummary::query()->actionable()->pluck('id')->all());
        $this->assertSame(1, app(AuthorizationInboxService::class)->countFor($user));
        $this->withoutMiddleware();
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $this->actingAs($user)->get(route('approvals.quotations.index'))
            ->assertOk()->assertSee($active->rfq->folio)->assertDontSee($cancelled->rfq->folio);
        $this->actingAs($user)->post(route('approvals.quotations.handle', $cancelled), ['status' => 'approved'])
            ->assertRedirect(route('approvals.quotations.index'));
        $this->assertSame('pending', $cancelled->fresh()->approval_status);
    }

    public function test_cancelled_rfq_is_not_actionable(): void
    {
        $user = User::factory()->create();
        $summary = $this->summaryFor($user, 'IN_APPROVAL', 'CANCELLED');

        $this->assertFalse(QuotationSummary::query()->actionable()->whereKey($summary->id)->exists());
    }

    private function summaryFor(User $user, string $requisitionStatus, string $rfqStatus): QuotationSummary
    {
        $requisition = Requisition::factory()->create(['status' => $requisitionStatus]);
        $rfq = Rfq::factory()->create(['requisition_id' => $requisition->id, 'status' => $rfqStatus]);

        return QuotationSummary::factory()->create([
            'requisition_id' => $requisition->id,
            'rfq_id' => $rfq->id,
            'current_approver_user_id' => $user->id,
        ]);
    }
}

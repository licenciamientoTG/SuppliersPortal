<?php

namespace App\Services;

use App\Models\CostCenterApprovalStep;
use App\Models\DirectPurchaseOrder;
use App\Models\PurchaseOrder;
use App\Models\QuotationSummary;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CostCenterApprovalFlowService
{
    public const NON_INVENTORY = 'NON_INVENTORY';

    /**
     * Indica si el expediente puede resolverse por responsables de centro de costo,
     * sin crear pasos ni modificar el aprobable.
     */
    public function canResolve(Model $approvable): bool
    {
        return $this->approvalStepsFor($approvable) !== [];
    }

    public function initialize(Model $approvable): bool
    {
        $steps = $this->approvalStepsFor($approvable);

        if ($steps === []) {
            // La nueva ronda se resolverá fuera de este flujo (p. ej. por jerarquía):
            // los pasos de la ronda anterior no deben seguir pendientes, o la
            // aprobación intentaría avanzar un paso que ya no corresponde.
            $approvable->approvalSteps()->update(['status' => CostCenterApprovalStep::SUPERSEDED]);

            return false;
        }

        DB::transaction(function () use ($approvable, $steps): void {
            // La ronda anterior se conserva como historial en lugar de borrarse.
            $approvable->approvalSteps()->update(['status' => CostCenterApprovalStep::SUPERSEDED]);
            $round = (int) $approvable->approvalStepHistory()->max('round') + 1;

            foreach ($steps as $index => $step) {
                $approvable->approvalSteps()->create([
                    'step_order' => $index + 1,
                    'round' => $round,
                    'cost_center_id' => $step['center']->id,
                    'responsible_user_id' => $step['manager']->id,
                    'principal_user_id' => $step['resolution']['user']->id,
                    'source' => $step['resolution']['source'],
                ]);
            }

            $first = $approvable->approvalSteps()->orderBy('step_order')->first();
            $this->assign($approvable, $first);
        });

        return true;
    }

    public function advance(Model $approvable, User $actor, ?string $comments): bool
    {
        $step = $approvable->approvalSteps()
            ->where('status', 'PENDING')
            ->orderBy('step_order')
            ->firstOrFail();
        $context = app(ApprovalDelegationService::class)->contextFor($actor, $step->principal_user_id);

        if (! $context && ! $actor->hasRole('superadmin')) {
            abort(403);
        }

        $step->update([
            'status' => 'APPROVED',
            'acted_by_user_id' => $actor->id,
            'approval_delegation_id' => $context['delegation']->id ?? null,
            'comments' => $comments,
            'acted_at' => now(),
        ]);

        app(ApprovalDecisionService::class)->record(
            $approvable,
            $step->principal_user_id,
            $actor,
            'APPROVED',
            $comments
        );

        $next = $approvable->approvalSteps()
            ->where('status', 'PENDING')
            ->orderBy('step_order')
            ->first();

        if ($next) {
            $this->assign($approvable, $next);

            return false;
        }

        return true;
    }

    /**
     * @return array<int, array{center:object, manager:User, resolution:array{user:User, source:string}}>
     */
    private function approvalStepsFor(Model $approvable): array
    {
        if ($approvable instanceof DirectPurchaseOrder) {
            $items = $approvable->items()->with('costCenter.responsible')->get();
        } elseif ($approvable instanceof PurchaseOrder) {
            $items = $approvable->items()->with('requisitionItem.costCenter.responsible')->get()->pluck('requisitionItem')->filter();
        } else {
            $items = $approvable->rfq->rfqResponses()->where('supplier_id', $approvable->selected_supplier_id)
                ->where('status', 'SUBMITTED')->where('not_available', false)
                ->with('requisitionItem.costCenter.responsible')->get()->pluck('requisitionItem')->filter();
            if ($items->isEmpty()) {
                $items = $approvable->requisition->items()->with('costCenter.responsible')->get();
            }
        }

        $nonInventory = $items->filter(fn ($item) => $item->budget_exempt_non_inventory === true);
        if ($nonInventory->isNotEmpty()) {
            $approver = User::query()->whereRaw('LOWER(email) = ?', ['maribel.garcia@totalgas.com'])
                ->where('is_active', true)->first();
            if (! $approver) {
                throw new \RuntimeException('No está disponible la autorizadora de partidas no inventariables.');
            }
            $center = $nonInventory->first()->costCenter;
            if (! $center) {
                throw new \RuntimeException('La partida no inventariable no tiene centro de costo.');
            }
            $steps = [[
                'center' => $center, 'manager' => $approver,
                'resolution' => ['user' => $approver, 'source' => self::NON_INVENTORY],
            ]];
            $regular = $items->filter(fn ($item) => $item->budget_exempt_non_inventory !== true);
            if ($regular->isEmpty()) {
                return $steps;
            }

            $regularApprover = app(ExpenseCategoryApproverOverrideService::class)->approverFor($regular);
            if ($regularApprover) {
                $steps[] = ['center' => $regular->first()->costCenter, 'manager' => $regularApprover,
                    'resolution' => ['user' => $regularApprover, 'source' => 'EXPENSE_SUBCATEGORY']];

                return $steps;
            }
            if ($regular->contains(fn ($item) => ! $item->costCenter)) {
                throw new \RuntimeException('Una partida inventariable no tiene centro de costo.');
            }
            foreach ($regular->pluck('costCenter')->unique('id') as $center) {
                $manager = $center->responsible;
                if ($manager) {
                    $resolution = $this->resolve($manager, (float) $approvable->total);
                } else {
                    $manager = $approvable instanceof DirectPurchaseOrder ? $approvable->creator : $approvable->requisition?->requester;
                    if (! $manager) {
                        throw new \RuntimeException('No se encontró el solicitante para autorizar las partidas inventariables.');
                    }
                    $resolved = app(AuthorizerResolutionService::class)->resolveForRequester($manager, (float) $approvable->total);
                    $resolution = ['user' => $resolved['approver_user'], 'source' => 'HIERARCHY'];
                }
                $steps[] = ['center' => $center, 'manager' => $manager, 'resolution' => $resolution];
            }

            return $steps;
        }

        $specialApprover = app(ExpenseCategoryApproverOverrideService::class)->approverFor($items);
        $specialCostCenter = $items->first()?->costCenter;
        if ($specialApprover && $specialCostCenter) {
            return [[
                'center' => $specialCostCenter,
                'manager' => $specialApprover,
                'resolution' => ['user' => $specialApprover, 'source' => 'EXPENSE_SUBCATEGORY'],
            ]];
        }

        $amount = (float) $approvable->total;
        $centers = $items->pluck('costCenter')->filter()->unique('id');

        if ($centers->isEmpty()) {
            return [];
        }

        $steps = [];

        foreach ($centers as $center) {
            $manager = $center->responsible;

            if (! $manager) {
                continue;
            }

            $resolution = $this->resolve($manager, $amount);
            $steps[$resolution['user']->id] ??= [
                'center' => $center,
                'manager' => $manager,
                'resolution' => $resolution,
            ];
        }

        return array_values($steps);
    }

    /**
     * @return array{user:User, source:string}
     */
    private function resolve(User $manager, float $amount): array
    {
        $assignment = $manager->authorizerAssignment?->loadMissing('authorizerRole');
        $role = $assignment?->authorizerRole;
        $limit = $manager->activeAuthorizerException?->approval_limit ?? $role?->approval_limit;

        if (
            $manager->is_active
            && $role
            && ($role->approval_limit === null || ($limit !== null && $limit + 0.000001 >= $amount))
        ) {
            return ['user' => $manager, 'source' => 'COST_CENTER'];
        }

        $resolution = app(AuthorizerResolutionService::class)->resolveForRequester($manager, $amount);

        return ['user' => $resolution['approver_user'], 'source' => 'HIERARCHY'];
    }

    private function assign(Model $approvable, CostCenterApprovalStep $step): void
    {
        if ($approvable instanceof QuotationSummary) {
            $approvable->update(['current_approver_user_id' => $step->principal_user_id]);

            return;
        }

        $approvable->update(['assigned_approver_id' => $step->principal_user_id]);
    }
}

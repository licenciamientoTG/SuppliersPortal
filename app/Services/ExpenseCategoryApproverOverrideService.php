<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;

class ExpenseCategoryApproverOverrideService
{
    private const APPROVER_EMAIL = 'maribel.garcia@totalgas.com';

    private const EXPENSE_CATEGORY = 'Gastos de Operacion';

    private const BUDGET_SUBCATEGORY = 'Traslado de Valores';

    /**
     * Returns the special approver only when every line belongs to the exact
     * category/subcategory pair. Mixed orders keep the regular approval flow.
     */
    public function approverFor(Collection $items): ?User
    {
        if ($items->isEmpty()) {
            return null;
        }

        $matches = $items->every(function ($item): bool {
            $item->loadMissing(['expenseCategory', 'budgetCedula']);

            return $item->expenseCategory?->name === self::EXPENSE_CATEGORY
                && $item->budgetCedula?->name === self::BUDGET_SUBCATEGORY;
        });

        if (! $matches) {
            return null;
        }

        return User::query()
            ->whereRaw('LOWER(email) = ?', [strtolower(self::APPROVER_EMAIL)])
            ->where('is_active', true)
            ->first();
    }
}

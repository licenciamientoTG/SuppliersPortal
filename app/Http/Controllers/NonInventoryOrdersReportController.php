<?php

namespace App\Http\Controllers;

use App\Models\DirectPurchaseOrderItem;
use App\Models\PurchaseOrderItem;
use Illuminate\Http\Request;

class NonInventoryOrdersReportController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->hasRole('report_viewer'), 403);
        $filters = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'center' => ['nullable', 'integer'], 'supplier' => ['nullable', 'integer'],
            'state' => ['nullable', 'in:issued,pending,cancelled'],
        ]);
        $centerOptions = $request->user()->costCenters()->wherePivot('is_active', true)->orderBy('cost_centers.name')->get(['cost_centers.id', 'cost_centers.name']);
        $centers = $centerOptions->pluck('id');
        $direct = DirectPurchaseOrderItem::query()->where('budget_exempt_non_inventory', true)
            ->whereIn('cost_center_id', $centers)->with(['directPurchaseOrder.supplier', 'costCenter', 'productService'])->get()
            ->map(fn ($item) => $this->row($item, $item->directPurchaseOrder, $item->costCenter, 'OCD'));
        $regular = PurchaseOrderItem::query()->whereHas('requisitionItem', fn ($q) => $q->where('budget_exempt_non_inventory', true)->whereIn('cost_center_id', $centers))
            ->with(['purchaseOrder.supplier', 'requisitionItem.costCenter', 'requisitionItem.productService'])->get()
            ->map(fn ($item) => $this->row($item, $item->purchaseOrder, $item->requisitionItem?->costCenter, 'OC'));
        $allRows = $direct->concat($regular);
        $suppliers = $allRows->pluck('order.supplier')->filter()->unique('id')->sortBy('company_name');
        $rows = $allRows->filter(function ($row) use ($filters) {
            if (! $row['order']) {
                return false;
            }
            if (! empty($filters['center']) && $row['center_id'] !== (int) $filters['center']) {
                return false;
            }
            if (! empty($filters['supplier']) && (int) $row['order']->supplier_id !== (int) $filters['supplier']) {
                return false;
            }
            if (! empty($filters['state']) && $row['state'] !== $filters['state']) {
                return false;
            }
            $date = $row['date']?->toDateString();
            if (! empty($filters['from']) && (! $date || $date < $filters['from'])) {
                return false;
            }

            return empty($filters['to']) || ($date && $date <= $filters['to']);
        })->sortByDesc('date')->values();
        $totals = $rows->where('state', 'issued')->groupBy('currency')->map(fn ($group) => [
            'subtotal' => $group->sum('subtotal'), 'iva' => $group->sum('iva'), 'total' => $group->sum('total'),
        ]);

        return view('reports.non-inventory-orders', compact('rows', 'totals', 'filters', 'centerOptions', 'suppliers'));
    }

    private function row($item, $order, $center, string $type): array
    {
        $state = $order?->status === 'CANCELLED' ? 'cancelled' : ($order?->issued_at ? 'issued' : 'pending');

        return ['order' => $order, 'type' => $type, 'center' => $center?->name, 'center_id' => (int) $center?->id,
            'date' => $order?->issued_at ?? $order?->created_at, 'state' => $state,
            'currency' => $order?->currency ?? 'MXN', 'description' => $item->description,
            'subtotal' => (float) $item->subtotal, 'iva' => (float) $item->iva_amount, 'total' => (float) $item->total];
    }
}

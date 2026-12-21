<?php

namespace App\Http\Controllers;

use App\Models\DirectPurchaseOrder;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\RequisitionItem;
use App\Models\User;
use App\Notifications\ContractPurchaseOrderRejectedNotification;
use App\Notifications\PurchaseOrderIssuedNotification;
use App\Policies\ReceivingLocationPolicy;
use App\Services\ApprovalDecisionService;
use App\Services\ApprovalDelegationService;
use App\Services\BudgetAllocationService;
use App\Services\BudgetImpactSnapshotService;
use App\Support\PurchaseOrderListStatus;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Yajra\DataTables\Facades\DataTables;

class PurchaseOrderController extends Controller
{
    // Solicitado por el negocio: solo estos usuarios pueden reactivar OC/OCD cerradas por inactividad.
    private const REACTIVATION_ALLOWED_USER_IDS = [2, 3, 20];

    public function cancel(Request $request, PurchaseOrder $purchaseOrder, BudgetAllocationService $budgetAllocationService)
    {
        return $this->cancelOrder($request, $purchaseOrder, $budgetAllocationService);
    }

    public function cancelDirect(Request $request, DirectPurchaseOrder $directPurchaseOrder, BudgetAllocationService $budgetAllocationService)
    {
        return $this->cancelOrder($request, $directPurchaseOrder, $budgetAllocationService);
    }

    private function cancelOrder(Request $request, PurchaseOrder|DirectPurchaseOrder $order, BudgetAllocationService $budgetAllocationService)
    {
        $user = $request->user();
        abort_unless(
            $user && ($user->hasAnyRole(['buyer', 'superadmin'])
                || (int) $order->approved_by === (int) $user->id
                || $order->isApproverFor($user)),
            403
        );
        $validated = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);

        try {
            DB::transaction(function () use ($order, $budgetAllocationService, $validated) {
                $locked = $order instanceof DirectPurchaseOrder
                    ? DirectPurchaseOrder::query()->lockForUpdate()->findOrFail($order->id)
                    : PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

                abort_unless(! in_array($locked->status, ['CANCELLED', 'RECEIVED', 'PAID'], true), 422,
                    'La orden ya está cancelada o completada y no puede cancelarse.');
                if ($locked instanceof DirectPurchaseOrder) {
                    $budgetAllocationService->releaseDirectPurchaseOrder($locked);
                } else {
                    $budgetAllocationService->releaseOrder($locked);
                }

                $locked->forceFill([
                    'status' => 'CANCELLED',
                    'cancelled_by' => Auth::id(),
                    'cancelled_at' => now(),
                    'cancellation_reason' => $validated['reason'],
                    'closed_at' => now(),
                ])->save();
            });
        } catch (\RuntimeException $exception) {
            return back()->withInput()->with('error', 'No fue posible cancelar la orden ni liberar el presupuesto: '.$exception->getMessage());
        }

        $route = $order instanceof DirectPurchaseOrder ? 'direct-purchase-orders.show' : 'purchase-orders.show';

        return redirect()->route($route, $order)->with('success', "{$order->folio} cancelada. El motivo y el responsable quedaron registrados y el presupuesto pendiente fue liberado.");
    }

    /**
     * Vista principal con tabs para OC Regulares y OCD
     */
    public function index()
    {
        // Obtenemos contadores para mostrar en los tabs
        $regularCount = PurchaseOrder::visibleTo(Auth::user())->count();
        $directCount = DirectPurchaseOrder::visibleTo(Auth::user())->count();

        return view('purchase-orders.index', [
            'regularCount' => $regularCount,
            'directCount' => $directCount,
            'regularGroups' => PurchaseOrderListStatus::groupsFor(false),
            'directGroups' => PurchaseOrderListStatus::groupsFor(true),
        ]);
    }

    /**
     * Autoriza una OC de contrato (convenio de precios) — solo el aprobador asignado.
     */
    public function approve(
        PurchaseOrder $purchaseOrder,
        BudgetAllocationService $budgetAllocationService,
        ApprovalDelegationService $approvalDelegations,
        ApprovalDecisionService $approvalDecisions,
        \App\Services\CostCenterApprovalFlowService $costCenterApprovalFlow
    ) {
        abort_unless($purchaseOrder->isApproverFor(Auth::user()), 403);
        abort_unless($purchaseOrder->isPendingApproval(), 422, 'La OC no está pendiente de autorización.');

        $principalId = (int) $purchaseOrder->assigned_approver_id;
        $expectedStepId = $purchaseOrder->approvalSteps()->where('status', 'PENDING')->orderBy('step_order')->value('id');

        $advancedOnly = false;
        DB::transaction(function () use (&$purchaseOrder, $budgetAllocationService, $approvalDelegations, $approvalDecisions, $principalId, $expectedStepId, $costCenterApprovalFlow, &$advancedOnly) {
            $purchaseOrder = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            abort_unless($purchaseOrder->isPendingApproval(), 422, 'Esta autorización ya fue resuelta por otro integrante.');
            abort_unless((int) $purchaseOrder->assigned_approver_id === $principalId, 409, 'La etapa de autorización cambió; actualiza la pantalla.');
            abort_unless($purchaseOrder->approvalSteps()->where('status', 'PENDING')->orderBy('step_order')->value('id') === $expectedStepId, 409, 'La etapa de autorización cambió; actualiza la pantalla.');
            abort_unless($approvalDelegations->canAct(Auth::user(), $principalId), 403);
            if ($purchaseOrder->approvalSteps()->where('status', 'PENDING')->exists()) {
                if (! $costCenterApprovalFlow->advance($purchaseOrder, Auth::user(), null)) {
                    $advancedOnly = true;

                    return;
                }
            }
            $now = now();

            $budgetAllocationService->commitOrder($purchaseOrder);

            $purchaseOrder->forceFill([
                'status' => 'ISSUED',
                'approved_by' => Auth::id(),
                'approved_at' => $now,
                'issued_at' => $now,
            ])->save();

            $purchaseOrder->approvals()->create([
                'approver_user_id' => Auth::id(),
                'action' => 'APPROVED',
                'approved_at' => $now,
            ]);
            if (! $purchaseOrder->approvalSteps()->exists()) {
                $approvalDecisions->record($purchaseOrder, $principalId, Auth::user(), 'APPROVED');
            }

            DB::afterCommit(function () use ($purchaseOrder) {
                try {
                    $purchaseOrder->loadMissing('supplier', 'creator');
                    app(\App\Services\SafeNotificationService::class)->notify(
                        new PurchaseOrderIssuedNotification($purchaseOrder),
                        User::role('buyer')->get()->concat(array_filter([$purchaseOrder->supplier])),
                        'de OC de contrato emitida',
                        $purchaseOrder->folio,
                        null,
                        true,
                    );
                } catch (\Throwable $exception) {
                    Log::error('Failed to notify supplier about approved contract purchase order.', [
                        'purchase_order_id' => $purchaseOrder->id,
                        'exception' => $exception,
                    ]);
                }
            });
        });

        if ($advancedOnly) {
            try {
                $purchaseOrder->refresh()->load('assignedApprover');
                $principal = $purchaseOrder->assignedApprover;
                if ($principal) {
                    foreach ($approvalDelegations->recipientsForPrincipal($principal) as $recipient) {
                        app(\App\Services\SafeNotificationService::class)->notify(
                            new \App\Notifications\ContractPurchaseOrderPendingApprovalNotification(
                                $purchaseOrder, (int) $recipient->id === (int) $principal->id ? null : $principal
                            ), [$recipient], 'de OC de contrato pendiente de aprobación', $purchaseOrder->folio
                        );
                    }
                }
            } catch (\Throwable $exception) {
                \Illuminate\Support\Facades\Log::warning('No se pudo notificar la siguiente aprobación de la OC.', ['exception' => $exception]);
            }

            return redirect()->route('purchase-orders.show', $purchaseOrder)->with('success', 'Aprobación registrada; la orden avanzó al siguiente responsable.');
        }

        return redirect()->route('purchase-orders.show', $purchaseOrder)
            ->with('success', "OC {$purchaseOrder->folio} autorizada y emitida al proveedor.");
    }

    /**
     * Rechaza una OC de contrato pendiente — solo el aprobador asignado.
     */
    public function reject(
        Request $request,
        PurchaseOrder $purchaseOrder,
        ApprovalDelegationService $approvalDelegations,
        ApprovalDecisionService $approvalDecisions
    ) {
        abort_unless($purchaseOrder->isApproverFor(Auth::user()), 403);
        abort_unless($purchaseOrder->isPendingApproval(), 422, 'La OC no está pendiente de autorización.');

        $principalId = (int) $purchaseOrder->assigned_approver_id;

        $request->validate([
            'comments' => ['required', 'string', 'min:50', 'max:500'],
        ]);

        DB::transaction(function () use (&$purchaseOrder, $request, $approvalDelegations, $approvalDecisions, $principalId) {
            $purchaseOrder = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
            abort_unless($purchaseOrder->isPendingApproval(), 422, 'Esta autorización ya fue resuelta por otro integrante.');
            abort_unless($approvalDelegations->canAct(Auth::user(), $principalId), 403);
            $purchaseOrder->forceFill([
                'status' => 'REJECTED',
                'rejected_by' => Auth::id(),
                'rejected_at' => now(),
                'assigned_approver_id' => null,
            ])->save();

            $purchaseOrder->approvals()->create([
                'approver_user_id' => Auth::id(),
                'action' => 'REJECTED',
                'comments' => $request->comments,
                'approved_at' => now(),
            ]);
            $approvalDecisions->record(
                $purchaseOrder,
                $principalId,
                Auth::user(),
                'REJECTED',
                $request->comments
            );

            DB::afterCommit(function () use ($purchaseOrder, $request) {
                try {
                    $notification = new ContractPurchaseOrderRejectedNotification($purchaseOrder, $request->comments);
                    $purchaseOrder->loadMissing('creator');
                    app(\App\Services\SafeNotificationService::class)->notify(
                        $notification,
                        array_filter([$purchaseOrder->creator]),
                        'de rechazo de OC de contrato',
                        $purchaseOrder->folio,
                    );

                    User::role('buyer')->get()
                        ->reject(fn (User $u) => $u->id === Auth::id() || $u->id === $purchaseOrder->created_by)
                        ->each(fn (User $user) => app(\App\Services\SafeNotificationService::class)->notify(
                            $notification,
                            [$user],
                            'de rechazo de OC de contrato',
                            $purchaseOrder->folio,
                        ));
                } catch (\Throwable $exception) {
                    Log::error('Failed to notify about rejected contract purchase order.', [
                        'purchase_order_id' => $purchaseOrder->id,
                        'exception' => $exception,
                    ]);
                }
            });
        });

        return redirect()->route('purchase-orders.show', $purchaseOrder)
            ->with('success', "OC {$purchaseOrder->folio} rechazada.");
    }

    /**
     * Reactiva una OC estándar cerrada por inactividad, regresándola a Emitida
     * y re-comprometiendo su presupuesto. Restringido a usuarios autorizados.
     */
    public function reactivate(PurchaseOrder $purchaseOrder, BudgetAllocationService $budgetAllocationService)
    {
        abort_unless(in_array((int) Auth::id(), self::REACTIVATION_ALLOWED_USER_IDS, true), 403);
        abort_unless($purchaseOrder->canBeReactivated(), 422, 'Solo se pueden reactivar OC cerradas por inactividad.');

        try {
            DB::transaction(function () use (&$purchaseOrder, $budgetAllocationService) {
                $purchaseOrder = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseOrder->id);
                abort_unless($purchaseOrder->canBeReactivated(), 422, 'Esta OC ya no está cerrada por inactividad.');

                $purchaseOrder->forceFill([
                    'status' => 'ISSUED',
                    'closed_at' => null,
                    'inactivity_warning_sent_at' => null,
                    'issued_at' => now(),
                ])->save();

                $budgetAllocationService->commitOrder($purchaseOrder);
            });
        } catch (\RuntimeException $exception) {
            return back()->with('error', "No fue posible reactivar la OC {$purchaseOrder->folio}: {$exception->getMessage()}");
        }

        return back()->with('success', "OC {$purchaseOrder->folio} reactivada. Se restableció el plazo de inactividad.");
    }

    /**
     * Reactiva una OCD cerrada por inactividad, regresándola a Pendiente de
     * Autorización y re-comprometiendo fondos. El aprobador debe reasignarse
     * manualmente. Restringido a usuarios autorizados.
     */
    public function reactivateDirect(DirectPurchaseOrder $directPurchaseOrder, BudgetAllocationService $budgetAllocationService)
    {
        abort_unless(in_array((int) Auth::id(), self::REACTIVATION_ALLOWED_USER_IDS, true), 403);
        abort_unless($directPurchaseOrder->canBeReactivated(), 422, 'Solo se pueden reactivar OCD cerradas por inactividad.');

        try {
            DB::transaction(function () use (&$directPurchaseOrder, $budgetAllocationService) {
                $directPurchaseOrder = DirectPurchaseOrder::query()->lockForUpdate()->findOrFail($directPurchaseOrder->id);
                abort_unless($directPurchaseOrder->canBeReactivated(), 422, 'Esta OCD ya no está cerrada por inactividad.');

                $directPurchaseOrder->forceFill([
                    'status' => 'PENDING_APPROVAL',
                    'closed_at' => null,
                    'inactivity_warning_sent_at' => null,
                    'submitted_at' => now(),
                ])->save();

                $budgetAllocationService->reserveDirectPurchaseOrder($directPurchaseOrder);
            });
        } catch (\RuntimeException $exception) {
            return back()->with('error', "No fue posible reactivar la OCD {$directPurchaseOrder->folio}: {$exception->getMessage()}");
        }

        return back()->with('success', "OCD {$directPurchaseOrder->folio} reactivada. Asigna un aprobador para continuar el flujo.");
    }

    /** Anexa una instrucción de Compras a la nota existente de una partida. */
    public function appendSupplierNote(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderItem $purchaseOrderItem)
    {
        abort_unless($request->user()?->hasAnyRole(['buyer', 'superadmin']), 403);
        abort_unless(in_array($purchaseOrder->status, [
            'ISSUED',
            'PARTIALLY_RECEIVED',
            'DELIVERED_PENDING_RECEPTION',
        ], true), 422, 'Solo es posible anexar notas a una OC emitida que sigue en proceso.');

        $data = $request->validate([
            'note' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $item = $purchaseOrder->items()
            ->whereKey($purchaseOrderItem->id)
            ->firstOrFail();

        abort_unless($item->requisition_item_id, 422, 'La partida no está vinculada a una requisición.');

        DB::transaction(function () use ($data, $item, $purchaseOrder, $request): void {
            $requisitionItem = RequisitionItem::query()
                ->lockForUpdate()
                ->findOrFail($item->requisition_item_id);

            $originalNote = trim((string) $requisitionItem->notes);
            $appendedNote = trim($data['note']);
            $entry = sprintf(
                'Nota adicional de Compras · %s · %s%s%s',
                now()->format('d/m/Y H:i'),
                $request->user()->name,
                PHP_EOL,
                $appendedNote,
            );

            $requisitionItem->update([
                'notes' => $originalNote === '' ? $entry : $originalNote.PHP_EOL.PHP_EOL.$entry,
            ]);

            activity('purchase_orders')
                ->performedOn($purchaseOrder)
                ->causedBy($request->user())
                ->event('supplier_note_appended')
                ->withProperties([
                    'purchase_order_item_id' => $item->id,
                    'requisition_item_id' => $requisitionItem->id,
                    'note' => $appendedNote,
                ])
                ->log('Compras anexó una nota para el proveedor en la partida '.$item->id.'.');
        });

        return back()->with('success', 'La nota adicional de Compras fue anexada a la partida.');
    }

    /**
     * DataTable para Órdenes de Compra REGULARES (Requisición → Cotizaciones → OC)
     *
     * Cada fila trae una columna "ui" con lo que pinta el listado (textos sin
     * HTML, estado agrupado, fecha ordenable y acciones permitidas). La vista
     * escapa y arma el HTML en el navegador.
     */
    public function datatableRegular(Request $request)
    {
        if ($request->ajax()) {
            $user = $request->user();
            $purchaseOrders = PurchaseOrder::visibleTo($user)
                ->with(['supplier', 'requisition', 'creator'])
                ->select('purchase_orders.*');

            return DataTables::of($purchaseOrders)
                ->addColumn('ui', function ($po) use ($user) {
                    $actions = [['key' => 'show', 'label' => 'Ver detalle', 'url' => route('purchase-orders.show', $po->id)]];

                    if ($po->canGeneratePdf()) {
                        $actions[] = ['key' => 'pdf', 'label' => 'Ver PDF', 'url' => route('purchase-orders.pdf.view', $po->id), 'blank' => true];
                    }

                    if ($po->canBeReceived() && $this->canReceive($user, $po)) {
                        $actions[] = ['key' => 'receive', 'label' => 'Registrar recepción', 'url' => route('receptions.create', $po->id)];
                    }

                    if ($po->canBeReactivated() && in_array((int) $user->id, self::REACTIVATION_ALLOWED_USER_IDS, true)) {
                        $actions[] = ['key' => 'reactivate', 'label' => 'Reactivar', 'url' => route('purchase-orders.reactivate', $po->id), 'method' => 'POST'];
                    }

                    return $this->listRow($po, [
                        'folio' => $po->folio ?: 'Sin folio',
                        'requisicion' => $po->requisition?->folio,
                    ], $actions);
                })
                // La vista escapa todo lo que pinta (solo usa "ui"); escapar aquí
                // también produciría &amp;lt; visibles en nombres con < o &.
                ->escapeColumns([])
                ->make(true);
        }
    }

    /**
     * DataTable para Órdenes de Compra DIRECTAS (sin proceso de cotización)
     */
    public function datatableDirect(Request $request)
    {
        if ($request->ajax()) {
            $user = $request->user();
            $directOrders = DirectPurchaseOrder::visibleTo($user)
                ->with(['supplier', 'creator', 'items.costCenter'])
                ->select('odc_direct_purchase_orders.*');

            return DataTables::of($directOrders)
                ->addColumn('ui', function ($ocd) use ($user) {
                    $actions = [['key' => 'show', 'label' => 'Ver detalle', 'url' => route('direct-purchase-orders.show', $ocd->id)]];

                    if ($ocd->status === 'RETURNED' && (int) $ocd->created_by === (int) $user->id) {
                        $actions[] = ['key' => 'edit', 'label' => 'Corregir y reenviar', 'url' => route('direct-purchase-orders.edit', $ocd->id)];
                    }

                    if ($ocd->canGeneratePdf()) {
                        $actions[] = ['key' => 'pdf', 'label' => 'Ver PDF', 'url' => route('direct-purchase-orders.pdf.view', $ocd->id), 'blank' => true];
                    }

                    if ($ocd->canBeReceived() && $this->canReceive($user, $ocd)) {
                        $actions[] = ['key' => 'receive', 'label' => 'Registrar recepción', 'url' => route('receptions.create-direct', $ocd->id)];
                    }

                    if ($ocd->canBeReactivated() && in_array((int) $user->id, self::REACTIVATION_ALLOWED_USER_IDS, true)) {
                        $actions[] = ['key' => 'reactivate', 'label' => 'Reactivar', 'url' => route('direct-purchase-orders.reactivate', $ocd->id), 'method' => 'POST'];
                    }

                    return $this->listRow($ocd, [
                        'folio' => $ocd->folio ?: 'Sin folio',
                        'solicitante' => $ocd->creator?->name,
                        'centro_costo' => $ocd->primaryCostCenterLabel(),
                    ], $actions);
                })
                // La vista escapa todo lo que pinta (solo usa "ui"); escapar aquí
                // también produciría &amp;lt; visibles en nombres con < o &.
                ->escapeColumns([])
                ->make(true);
        }
    }

    /**
     * Datos comunes de una fila del listado de OC/OCD.
     */
    private function listRow(PurchaseOrder|DirectPurchaseOrder $order, array $fields, array $actions): array
    {
        return $fields + [
            'fecha' => $order->created_at?->format('d/m/Y H:i'),
            'fecha_ts' => $order->created_at?->getTimestamp() ?? 0,
            'proveedor' => $order->supplier?->company_name,
            'total' => format_money($order->total, $order->currency),
            'total_value' => (float) $order->total,
            'currency' => strtoupper((string) ($order->currency ?: 'MXN')),
            'state' => PurchaseOrderListStatus::for($order->status),
            'actions' => $actions,
        ];
    }

    /**
     * Misma regla que aplica ReceptionController al abrir la captura.
     */
    private function canReceive(User $user, PurchaseOrder|DirectPurchaseOrder $order): bool
    {
        return app(ReceivingLocationPolicy::class)->receiveOrder($user, $order)->allowed();
    }

    /**
     * Ver detalle de OC Regular
     */
    public function show(PurchaseOrder $purchaseOrder)
    {
        $this->authorize('view', $purchaseOrder);

        $purchaseOrder->load([
            'items.requisitionItem',
            'supplier',
            'creator',
            'receivingLocation',
            'receiver',
            'requisition.department',
            'requisition.items.costCenter',
            'requisition.company',
            'requisition.requester',
            'receptions.items.receivableItem',
            'receptions.receiver',
            'receptions.receivingLocation',
            'assignedApprover',
            'authorizerRole',
            'approvals.approver',
            'approvalDecisions.actor',
            'approvalDecisions.principal',
        ]);

        return view('purchase-orders.show', compact('purchaseOrder'));
    }

    /** Download the formal purchase order document once it has been issued. */
    public function downloadPdf(PurchaseOrder $purchaseOrder): Response
    {
        return $this->purchaseOrderPdf($purchaseOrder)->download('orden-de-compra-'.$purchaseOrder->folio.'.pdf');
    }

    /** Show the formal purchase order document inline so the browser opens it in a new tab. */
    public function viewPdf(PurchaseOrder $purchaseOrder): Response
    {
        return $this->purchaseOrderPdf($purchaseOrder)->stream('orden-de-compra-'.$purchaseOrder->folio.'.pdf');
    }

    /** Download the formal direct purchase order document once it has been issued. */
    public function downloadDirectPdf(DirectPurchaseOrder $directPurchaseOrder): Response
    {
        return $this->directPurchaseOrderPdf($directPurchaseOrder)->download('orden-de-compra-directa-'.$directPurchaseOrder->folio.'.pdf');
    }

    /** Show the formal direct purchase order document inline so the browser opens it in a new tab. */
    public function viewDirectPdf(DirectPurchaseOrder $directPurchaseOrder): Response
    {
        return $this->directPurchaseOrderPdf($directPurchaseOrder)->stream('orden-de-compra-directa-'.$directPurchaseOrder->folio.'.pdf');
    }

    private function purchaseOrderPdf(PurchaseOrder $purchaseOrder): DomPdf
    {
        $this->authorize('view', $purchaseOrder);

        abort_unless($purchaseOrder->canGeneratePdf(), 422, 'La orden de compra debe estar emitida antes de generar su PDF.');

        $purchaseOrder->load([
            'items.requisitionItem.costCenter',
            'supplier',
            'creator',
            'approver',
            'assignedApprover',
            'quotationSummary.approver',
            'quotationSummary.selector',
            'quotationSummary.rfq.creator',
            'receivingLocation',
            'requisition.company',
            'requisition.requester',
        ]);

        return $this->renderPurchaseOrderPdf('purchase-orders.pdf', [
            'purchaseOrder' => $purchaseOrder,
        ]);
    }

    private function directPurchaseOrderPdf(DirectPurchaseOrder $directPurchaseOrder): DomPdf
    {
        $this->authorize('view', $directPurchaseOrder);

        abort_unless($directPurchaseOrder->canGeneratePdf(), 422, 'La orden de compra directa debe estar emitida antes de generar su PDF.');

        $directPurchaseOrder->load([
            'items.costCenter.company', 'items.expenseCategory', 'items.budgetCedula',
            'supplier', 'creator', 'approver', 'receiver', 'authorizerRole', 'receivingLocation',
        ]);

        return $this->renderPurchaseOrderPdf('purchase-orders.direct-pdf', [
            'directPurchaseOrder' => $directPurchaseOrder,
            'company' => $directPurchaseOrder->items->pluck('costCenter.company')->filter()->first(),
        ]);
    }

    /** Render an OC/OCD view as a letter PDF with the brand logo and "Página X de Y" in the footer. */
    private function renderPurchaseOrderPdf(string $view, array $data): DomPdf
    {
        $pdf = Pdf::loadView($view, $data + [
            'logoPath' => public_path('images/logos/logo_TotalGas_hor.png'),
        ])->setPaper('letter');

        $pdf->render();
        $pdf->getDomPDF()->getCanvas()->page_text(540, 772, 'Página {PAGE_NUM} de {PAGE_COUNT}', 'Helvetica', 6.5, [0.6, 0.63, 0.68]);

        return $pdf;
    }

    /**
     * Ver detalle de OCD
     */
    public function showDirect(DirectPurchaseOrder $directPurchaseOrder, BudgetImpactSnapshotService $budgetImpactSnapshotService)
    {
        $this->authorize('view', $directPurchaseOrder);

        $directPurchaseOrder->load([
            'items.expenseCategory',
            'items.costCenter.company',
            'items.budgetCedula',
            'supplier',
            'creator',
            'receivingLocation',
            'assignedApprover',
            'authorizerRole',
            'approver',
            'rejector',
            'approvals.approver',
            'approvalDecisions.actor',
            'approvalDecisions.principal',
            'documents',
            'receptions.items.receivableItem',
            'receptions.receiver',
            'receptions.receivingLocation',
        ]);

        $budgetSnapshot = $budgetImpactSnapshotService->forDirectPurchaseOrder($directPurchaseOrder);
        $budgetExceptions = \App\Models\BudgetException::query()->where('document_type', 'direct_purchase_order')
            ->where('document_id', $directPurchaseOrder->id)->get()->keyBy('document_line_id');

        $issuingCompany = $directPurchaseOrder->items
            ->pluck('costCenter.company')
            ->filter()
            ->first();

        return view('purchase-orders.show-direct', compact('directPurchaseOrder', 'budgetSnapshot', 'issuingCompany', 'budgetExceptions'));
    }
}

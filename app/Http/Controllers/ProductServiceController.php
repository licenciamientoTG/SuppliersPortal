<?php

namespace App\Http\Controllers;

use App\Enum\ProductServiceStatus;
use App\Http\Requests\SaveProductServiceRequest;
use App\Models\Account;
use App\Models\BudgetCedula;
use App\Models\ContractProduct;
use App\Models\Department;
use App\Models\ExpenseCategory;
use App\Models\ProductService;
use App\Models\RequisitionItem;
use App\Models\Subaccount;
use App\Models\Supplier;
use App\Services\BudgetAccessService;
use App\Services\ProductBudgetClassificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

/**
 * ProductServiceController
 * Gestiona el Catálogo de Productos y Servicios
 * según ESPECIFICACIONES_TECNICAS_SISTEMA_CONTROL_PRESUPUESTAL.md
 */
class ProductServiceController extends Controller
{
    /**
     * Muestra la vista principal del catálogo
     */
    public function index(): View
    {
        $user = auth()->user();

        return view('products_services.index', [
            'catalogStates' => ProductService::CATALOG_STATES,
            'catalogPermissions' => [
                'manageStatus' => (bool) $user?->can('manageStatus', ProductService::class),
                'delete' => (bool) $user?->can('delete', ProductService::class),
            ],
        ]);
    }

    /**
     * Datos del listado. La vista los carga completos (sin serverSide) para que
     * filtros y exportaciones operen sobre todo el catálogo, así que solo se
     * envían las columnas que se muestran; badges y acciones se arman en el navegador.
     */
    public function datatable(Request $request)
    {
        $query = ProductService::query()
            ->select([
                'products_services.id',
                'products_services.code',
                'products_services.short_name',
                'products_services.technical_description',
                'products_services.product_type',
                'products_services.sat_product_code',
                'products_services.unit_of_measure',
                'products_services.estimated_price',
                'products_services.currency_code',
                'products_services.status',
                'products_services.is_active',
                'products_services.rejection_reason',
            ])
            ->with(['subaccounts' => fn ($q) => $q
                ->select('subaccounts.id', 'subaccounts.account_id', 'subaccounts.name', 'subaccounts.is_active')
                ->with('account:id,name'),
            ]);

        $user = $request->user();
        $canManageCatalog = $user?->can('productos.administrar')
            || $user?->hasAnyRole(['catalog_admin', 'superadmin']);

        if (! $canManageCatalog) {
            $allowedSubaccounts = app(BudgetAccessService::class)->subaccountIdsFor($user);
            $query->withAllowedSubaccounts($allowedSubaccounts);
        }

        return DataTables::of($query)
            // La columna "Descripción" muestra short_name cuando está disponible.
            // Incluirlo también en la búsqueda para que lo visible y lo buscable
            // coincidan.
            ->filterColumn('technical_description', function ($query, $keyword) {
                $query->where(function ($descriptionQuery) use ($keyword) {
                    $descriptionQuery
                        ->where('technical_description', 'like', "%{$keyword}%")
                        ->orWhere('short_name', 'like', "%{$keyword}%");
                });
            })
            ->addColumn('description', fn ($p) => $p->short_name ?: Str::limit($p->technical_description, 90))
            ->addColumn('cuenta_subcuenta', fn ($p) => $p->subaccounts
                ->filter(fn ($subaccount) => $subaccount->account)
                ->map(fn ($subaccount) => $subaccount->account->name.' · '.$subaccount->name)
                ->values()
                ->all())
            ->addColumn('state', fn ($p) => $p->catalogState())
            ->editColumn('estimated_price', fn ($p) => (float) $p->estimated_price)
            ->editColumn('rejection_reason', fn ($p) => $p->status === ProductServiceStatus::REJECTED->value ? $p->rejection_reason : null)
            ->only([
                'id', 'code', 'description', 'technical_description', 'product_type', 'sat_product_code',
                'unit_of_measure', 'estimated_price', 'currency_code', 'cuenta_subcuenta', 'state', 'rejection_reason',
            ])
            ->make(true);
    }

    /**
     * Muestra el formulario de creación
     */
    public function create(): View
    {
        $productService = new ProductService([
            'status' => ProductServiceStatus::PENDING->value,
            'currency_code' => 'MXN',
            'product_type' => 'PRODUCTO',
            'unit_of_measure' => 'PIEZA',
        ]);

        $suppliers = Supplier::active()->orderBy('company_name')->get(['id', 'company_name']);
        $statusOpts = ProductServiceStatus::options();

        // Unidades de medida comunes
        $unitsOfMeasure = [
            'PIEZA' => 'Pieza',
            'SERVICIO' => 'Servicio',
            'KG' => 'Kilogramo',
            'LITRO' => 'Litro',
            'METRO' => 'Metro',
            'CAJA' => 'Caja',
            'PAQUETE' => 'Paquete',
            'HORA' => 'Hora',
            'MES' => 'Mes',
        ];

        $budgetCedulas = \App\Models\BudgetCedula::active()->notDeleted()
            ->whereHas('expenseCategory', fn ($q) => $q->active())
            ->with(['expenseCategory:id,code,name', 'subaccount:id,legacy_budget_cedula_id,code'])
            ->get()
            ->sortBy([['expenseCategory.code', 'asc'], ['name', 'asc']])
            ->values();
        $departments = Department::active()->orderBy('name')->get(['id', 'name', 'abbreviated']);
        $departmentsByCedula = app(ProductBudgetClassificationService::class)
            ->eligibleDepartmentsByCedula($budgetCedulas->pluck('id'));
        $departmentAssignments = [];

        return view('products_services.create', compact(
            'productService',
            'suppliers',
            'statusOpts',
            'unitsOfMeasure',
            'budgetCedulas',
            'departments',
            'departmentsByCedula',
            'departmentAssignments'
        ));
    }

    /**
     * Almacena un nuevo producto/servicio
     */
    public function store(SaveProductServiceRequest $request): RedirectResponse
    {
        return DB::transaction(function () use ($request) {
            $data = $request->validated();

            $productService = new ProductService;
            $productService->fill([
                // Identificación
                'code' => ProductService::nextCode(),
                'technical_description' => $data['technical_description'] ?? null,
                'short_name' => $data['short_name'] ?? null,
                'sat_product_code' => $data['sat_product_code'] ?? null,
                'product_type' => $data['product_type'],

                // Clasificación presupuestal
                'is_inventoriable' => $request->boolean('is_inventoriable'),

                // Especificaciones técnicas
                'brand' => $data['brand'] ?? null,
                'model' => $data['model'] ?? null,
                'unit_of_measure' => $data['unit_of_measure'],
                'specifications' => $data['specifications'] ?? null,

                // Información comercial
                'estimated_price' => $data['estimated_price'],
                'currency_code' => $data['currency_code'] ?? 'MXN',
                'default_vendor_id' => $data['default_vendor_id'] ?? null,
                'minimum_quantity' => $data['minimum_quantity'] ?? null,
                'maximum_quantity' => $data['maximum_quantity'] ?? null,
                'lead_time_days' => $data['lead_time_days'] ?? null,

                // Estado
                'status' => ProductServiceStatus::PENDING->value,
                'is_active' => false, // Se activa al aprobar

                // Observaciones
                'observations' => $data['observations'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,

                // Auditoría
                'created_by' => Auth::id(),
            ]);
            $productService->save();

            $this->syncBudgetRelations($productService, $data);

            app(ProductBudgetClassificationService::class)->ensureProductHasBudgetClassification($productService);

            return redirect()
                ->route('products-services.show', $productService)
                ->with('success', 'Producto/Servicio registrado correctamente. Estado: Pendiente de Validación.');
        });
    }

    /**
     * Muestra los detalles de un producto/servicio
     */
    public function show(ProductService $productService): View
    {
        $productService->load([
            'defaultVendor',
            'creator',
            'approver',
            'expenseCategories',
            'budgetCedulas',
        ]);

        $access = app(\App\Services\BudgetAccessService::class)->buyersForProduct($productService);
        $canSeeUsers = app(\App\Services\ModuleAccessService::class)
            ->userCanAccessModule(auth()->user(), 'staff_users');

        return view('products_services.show', compact('productService', 'access', 'canSeeUsers'));
    }

    /**
     * Muestra el formulario de edición
     */
    public function edit(ProductService $productService): View
    {
        $suppliers = Supplier::active()->orderBy('company_name')->get(['id', 'company_name']);
        $statusOpts = ProductServiceStatus::options();

        $unitsOfMeasure = [
            'PIEZA' => 'Pieza',
            'SERVICIO' => 'Servicio',
            'KG' => 'Kilogramo',
            'LITRO' => 'Litro',
            'METRO' => 'Metro',
            'CAJA' => 'Caja',
            'PAQUETE' => 'Paquete',
            'HORA' => 'Hora',
            'MES' => 'Mes',
        ];

        $budgetCedulas = \App\Models\BudgetCedula::active()->notDeleted()
            ->whereHas('expenseCategory', fn ($q) => $q->active())
            ->with(['expenseCategory:id,code,name', 'subaccount:id,legacy_budget_cedula_id,code'])
            ->get()
            ->sortBy([['expenseCategory.code', 'asc'], ['name', 'asc']])
            ->values();

        $selectedBudgetCedulaIds = $productService->budgetCedulas->pluck('id')->all();
        $departments = Department::active()->orderBy('name')->get(['id', 'name', 'abbreviated']);
        $departmentsByCedula = app(ProductBudgetClassificationService::class)
            ->eligibleDepartmentsByCedula($budgetCedulas->pluck('id'));
        $departmentAssignments = $productService->departmentSubaccountMappings()
            ->with('subaccount:id,legacy_budget_cedula_id')
            ->get()
            ->groupBy(fn ($mapping) => (int) $mapping->subaccount->legacy_budget_cedula_id)
            ->map(fn ($mappings) => $mappings->pluck('department_id')->map(fn ($id) => (int) $id)->all())
            ->all();

        return view('products_services.edit', compact(
            'productService',
            'suppliers',
            'statusOpts',
            'unitsOfMeasure',
            'budgetCedulas',
            'selectedBudgetCedulaIds',
            'departments',
            'departmentsByCedula',
            'departmentAssignments'
        ));
    }

    /**
     * Actualiza un producto/servicio existente
     */
    public function update(SaveProductServiceRequest $request, ProductService $productService): RedirectResponse
    {

        return DB::transaction(function () use ($request, $productService) {
            $data = $request->validated();

            $productService->fill([
                // Identificación
                'technical_description' => $data['technical_description'] ?? null,
                'short_name' => $data['short_name'] ?? null,
                'sat_product_code' => $data['sat_product_code'] ?? null,
                'product_type' => $data['product_type'],

                // Clasificación presupuestal
                'is_inventoriable' => $request->boolean('is_inventoriable'),

                // Especificaciones técnicas
                'brand' => $data['brand'] ?? null,
                'model' => $data['model'] ?? null,
                'unit_of_measure' => $data['unit_of_measure'],
                'specifications' => $data['specifications'] ?? null,

                // Información comercial
                'estimated_price' => $data['estimated_price'],
                'currency_code' => $data['currency_code'] ?? 'MXN',
                'default_vendor_id' => $data['default_vendor_id'] ?? null,
                'minimum_quantity' => $data['minimum_quantity'] ?? null,
                'maximum_quantity' => $data['maximum_quantity'] ?? null,
                'lead_time_days' => $data['lead_time_days'] ?? null,

                // Observaciones
                'observations' => $data['observations'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,

                // Auditoría
                'updated_by' => Auth::id(),
            ]);

            // Si estaba REJECTED, volver a PENDING
            if ($productService->status === ProductServiceStatus::REJECTED->value) {
                $productService->status = ProductServiceStatus::PENDING->value;
                $productService->rejection_reason = null;
            }

            $productService->save();

            $this->syncBudgetRelations($productService, $data);

            app(ProductBudgetClassificationService::class)->ensureProductHasBudgetClassification($productService);

            return redirect()
                ->route('products-services.show', $productService)
                ->with('success', 'Producto/Servicio actualizado correctamente.');
        });
    }

    private function syncBudgetRelations(ProductService $productService, array $data): void
    {
        $budgetCedulaIds = collect($data['budget_cedula_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        $productService->budgetCedulas()->sync($budgetCedulaIds);

        $expenseCategoryIds = \App\Models\BudgetCedula::whereIn('id', $budgetCedulaIds)
            ->pluck('expense_category_id')
            ->unique();
        $productService->expenseCategories()->sync($expenseCategoryIds);

        $subaccounts = Subaccount::query()
            ->whereIn('legacy_budget_cedula_id', $budgetCedulaIds)
            ->get(['id', 'legacy_budget_cedula_id']);
        $productService->subaccounts()->sync($subaccounts->pluck('id'));

        $accountIds = Account::query()
            ->whereIn('legacy_expense_category_id', $expenseCategoryIds)
            ->pluck('id');
        $productService->accounts()->sync($accountIds);

        $productService->departmentSubaccountMappings()->delete();
        if ($budgetCedulaIds->count() <= 1) {
            return;
        }

        $subaccountsByCedula = $subaccounts->keyBy('legacy_budget_cedula_id');
        $assignments = $data['department_subaccount_assignments'] ?? [];
        foreach ($budgetCedulaIds as $budgetCedulaId) {
            $subaccount = $subaccountsByCedula->get((int) $budgetCedulaId);
            foreach ($assignments[$budgetCedulaId] ?? [] as $departmentId) {
                $productService->departmentSubaccountMappings()->create([
                    'department_id' => (int) $departmentId,
                    'subaccount_id' => $subaccount->id,
                ]);
            }
        }
    }

    /**
     * Elimina (soft delete) un producto/servicio
     */
    public function destroy(Request $request, ProductService $productService): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $productService);

        $usageMessage = $this->usageBlockingMessage($productService);

        if ($usageMessage) {
            return $this->catalogActionResponse($request, $productService, false, $usageMessage, 'products-services.index');
        }

        $productService->deleted_by = Auth::id();
        $productService->save();
        $productService->delete();

        return $this->catalogActionResponse($request, $productService, true,
            'Producto/Servicio eliminado correctamente.', 'products-services.index');
    }

    /**
     * Si el producto/servicio está en uso, regresa el mensaje explicando dónde.
     * Si no está en uso, regresa null.
     */
    protected function usageBlockingMessage(ProductService $productService): ?string
    {
        $requisitionItem = RequisitionItem::with('requisition')
            ->where('product_service_id', $productService->id)
            ->first();

        if ($requisitionItem) {
            $folio = $requisitionItem->requisition?->folio ?? "#{$requisitionItem->requisition_id}";

            return "No se puede eliminar el producto/servicio \"{$productService->code}\": está registrado como partida en la requisición {$folio}.";
        }

        $contractProduct = ContractProduct::with('contract')
            ->where('product_service_id', $productService->id)
            ->first();

        if ($contractProduct) {
            $folio = $contractProduct->contract?->folio ?? "#{$contractProduct->contract_id}";

            return "No se puede eliminar el producto/servicio \"{$productService->code}\": está registrado como parte del contrato {$folio}.";
        }

        return null;
    }

    /**
     * Aprueba un producto/servicio (Administrador del Catálogo)
     */
    public function approve(Request $request, ProductService $productService): RedirectResponse|JsonResponse
    {
        $this->authorize('manageStatus', $productService);

        if ($productService->status !== ProductServiceStatus::PENDING->value) {
            return $this->statusActionResponse($request, $productService, false,
                'Solo se pueden aprobar productos en estado Pendiente.');
        }

        try {
            app(ProductBudgetClassificationService::class)->ensureProductHasBudgetClassification($productService);
            $productService->refresh();
        } catch (\RuntimeException $exception) {
            return $this->statusActionResponse($request, $productService, false, $exception->getMessage());
        }

        if (! $productService->budgetCedulas()->exists()) {
            return $this->statusActionResponse($request, $productService, false,
                'El producto debe tener al menos una subcuenta asignada para ser aprobado.');
        }

        DB::transaction(function () use ($productService) {
            $productService->status = ProductServiceStatus::ACTIVE->value;
            $productService->is_active = true;
            $productService->approved_by = Auth::id();
            $productService->approved_at = now();
            $productService->rejection_reason = null;
            $productService->save();
        });

        return $this->statusActionResponse($request, $productService, true,
            'Producto/Servicio aprobado correctamente. Ahora está disponible para requisiciones.');
    }

    /**
     * Rechaza un producto/servicio (Administrador del Catálogo)
     */
    public function reject(Request $request, ProductService $productService): RedirectResponse|JsonResponse
    {
        $this->authorize('manageStatus', $productService);

        $request->validate([
            'rejection_reason' => 'required|string|min:10|max:500',
        ]);

        if ($productService->status !== ProductServiceStatus::PENDING->value) {
            return $this->statusActionResponse($request, $productService, false,
                'Solo se pueden rechazar productos en estado Pendiente.');
        }

        $productService->status = ProductServiceStatus::REJECTED->value;
        $productService->rejection_reason = $request->rejection_reason;
        $productService->updated_by = Auth::id();
        $productService->save();

        return $this->statusActionResponse($request, $productService, true, 'Producto/Servicio rechazado.');
    }

    /**
     * Desactiva un producto/servicio (Administrador del Catálogo)
     */
    public function deactivate(Request $request, ProductService $productService): RedirectResponse|JsonResponse
    {
        $this->authorize('manageStatus', $productService);

        if ($productService->status !== ProductServiceStatus::ACTIVE->value) {
            return $this->statusActionResponse($request, $productService, false,
                'Solo se pueden desactivar productos en estado Activo.');
        }

        $productService->status = ProductServiceStatus::INACTIVE->value;
        $productService->is_active = false;
        $productService->updated_by = Auth::id();
        $productService->save();

        return $this->statusActionResponse($request, $productService, true,
            'Producto/Servicio desactivado. Ya no aparecerá en nuevas requisiciones.');
    }

    /**
     * Reactiva un producto/servicio (Administrador del Catálogo)
     */
    public function reactivate(Request $request, ProductService $productService): RedirectResponse|JsonResponse
    {
        $this->authorize('manageStatus', $productService);

        if ($productService->status !== ProductServiceStatus::INACTIVE->value) {
            return $this->statusActionResponse($request, $productService, false,
                'Solo se pueden reactivar productos en estado Inactivo.');
        }

        try {
            app(ProductBudgetClassificationService::class)->ensureProductHasBudgetClassification($productService);
            $productService->refresh();
        } catch (\RuntimeException $exception) {
            return $this->statusActionResponse($request, $productService, false,
                $exception->getMessage());
        }

        if (! $productService->budgetCedulas()->exists()) {
            return $this->statusActionResponse($request, $productService, false,
                'El producto debe tener al menos una subcuenta asignada para reactivarse.');
        }

        $productService->status = ProductServiceStatus::ACTIVE->value;
        $productService->is_active = true;
        $productService->updated_by = Auth::id();
        $productService->save();

        return $this->statusActionResponse($request, $productService, true,
            'Producto/Servicio reactivado. Ya está disponible para requisiciones nuevamente.');
    }

    /**
     * Responde en JSON si la petición es AJAX (catálogo en tabla), o redirige
     * al detalle del producto/servicio si es un envío de formulario normal.
     */
    protected function statusActionResponse(Request $request, ProductService $productService, bool $success, string $message): RedirectResponse|JsonResponse
    {
        return $this->catalogActionResponse($request, $productService, $success, $message, 'products-services.show');
    }

    protected function catalogActionResponse(Request $request, ProductService $productService, bool $success, string $message, string $redirectRoute): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['success' => $success, 'message' => $message], $success ? 200 : 422);
        }

        $target = $redirectRoute === 'products-services.show'
            ? redirect()->route($redirectRoute, $productService)
            : redirect()->route($redirectRoute);

        return $target->with($success ? 'success' : 'error', $message);
    }

    /**
     * API: Productos activos para requisiciones
     */
    public function apiActiveForRequisitions(Request $request): JsonResponse
    {
        $user = $request->user();
        $moduleAccess = app(\App\Services\ModuleAccessService::class);
        abort_unless(
            $moduleAccess->userCanAccessModule($user, 'requisitions')
                || $moduleAccess->userCanAccessModule($user, 'purchase_orders'),
            403
        );

        $companyId = (int) $request->input('company_id');
        $costCenterId = (int) $request->input('cost_center_id');

        if (! $companyId || ! $costCenterId) {
            return response()->json([
                'success' => false,
                'message' => 'La compania y el centro de costo son obligatorios.',
                'products' => [],
            ], 400);
        }

        $assignedCompany = $user?->companies()
            ->where('companies.id', $companyId)
            ->exists();

        if (! $assignedCompany) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para consultar esta compania.',
                'products' => [],
            ], 403);
        }

        $assignedCostCenter = $user?->costCenters()
            ->where('cost_centers.id', $costCenterId)
            ->where('cost_centers.company_id', $companyId)
            ->where('cost_centers.status', 'ACTIVO')
            ->whereNull('cost_centers.deleted_at')
            ->where('cost_center_user.is_active', true)
            ->exists();

        if (! $assignedCostCenter) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permiso para consultar este centro de costo.',
                'products' => [],
            ], 403);
        }

        $departmentId = (int) $user->department_id;

        $query = ProductService::active()
            ->select([
                'id', 'code', 'technical_description', 'short_name', 'product_type',
                'brand', 'model', 'unit_of_measure', 'estimated_price', 'currency_code',
                'default_vendor_id', 'minimum_quantity', 'maximum_quantity', 'lead_time_days', 'is_inventoriable',
            ])
            ->with([
                'defaultVendor:id,first_name,last_name,company_name',
                'subaccounts:id,account_id,legacy_budget_cedula_id,code,name,is_fixed_asset',
                'subaccounts.account:id,legacy_expense_category_id,code,name,is_fixed_asset',
                'departmentSubaccountMappings' => fn ($query) => $query
                    ->where('department_id', $departmentId)
                    ->with('subaccount:id,account_id,legacy_budget_cedula_id,code,name,is_fixed_asset'),
                'departmentSubaccountMappings.subaccount.account:id,legacy_expense_category_id,code,name,is_fixed_asset',
            ]);

        $allowedSubaccounts = app(BudgetAccessService::class)->subaccountIdsFor($user);
        $query->where(fn ($q) => $q->where('is_inventoriable', false)
            ->orWhere(fn ($q) => $q->withAllowedSubaccounts($allowedSubaccounts)));

        // Búsqueda por término (para Select2)
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('short_name', 'like', "%{$search}%")
                    ->orWhere('technical_description', 'like', "%{$search}%");
            });
        }

        $query->orderBy('code');

        // Livewire recibe 15 resultados por página; `all` se conserva para formularios legacy.
        $perPage = 15;
        $page = max(1, (int) $request->input('page', 1));
        $isLegacyFullLoad = $request->boolean('all', false);
        $products = $isLegacyFullLoad
            ? $query->get()
            : $query->offset(($page - 1) * $perPage)->limit($perPage + 1)->get();
        $hasMore = ! $isLegacyFullLoad && $products->count() > $perPage;

        if ($hasMore) {
            $products->pop();
        }

        $subaccounts = $products->flatMap->subaccounts;
        $budgetCedulas = BudgetCedula::query()
            ->whereKey($subaccounts->pluck('legacy_budget_cedula_id')->filter()->unique())
            ->get(['id', 'expense_category_id', 'name'])
            ->keyBy('id');
        $expenseCategories = ExpenseCategory::query()
            ->whereKey($subaccounts->pluck('account.legacy_expense_category_id')->filter()->unique())
            ->get(['id', 'name'])
            ->keyBy('id');

        return response()->json([
            'products' => $products->map(function ($p) use ($allowedSubaccounts, $budgetCedulas, $expenseCategories) {
                $budgetClassification = $this->requisitionBudgetClassification(
                    $p,
                    $budgetCedulas,
                    $expenseCategories,
                );

                if ($p->is_inventoriable !== false && (! $budgetClassification
                    || ! $allowedSubaccounts->contains($budgetClassification['subaccount_id']))) {
                    return null;
                }

                return [
                    'id' => $p->id,
                    'code' => $p->code,
                    'description' => $p->technical_description,
                    'short_name' => $p->short_name,
                    'product_type' => $p->product_type,
                    'brand' => $p->brand,
                    'model' => $p->model,
                    'unit_of_measure' => $p->unit_of_measure,
                    'estimated_price' => (float) $p->estimated_price,
                    'currency_code' => $p->currency_code,
                    'default_vendor_id' => $p->default_vendor_id,
                    'default_vendor_name' => $p->defaultVendor?->name,
                    'minimum_quantity' => $p->minimum_quantity ? (float) $p->minimum_quantity : null,
                    'maximum_quantity' => $p->maximum_quantity ? (float) $p->maximum_quantity : null,
                    'lead_time_days' => $p->lead_time_days,
                    'budget_classification' => $budgetClassification,
                    'is_inventoriable' => $p->is_inventoriable,
                ];
            })->filter()->values(),
            'pagination' => [
                'more' => $hasMore,
            ],
        ]);
    }

    /**
     * Resuelve la clasificación con relaciones ya precargadas para evitar consultas por producto.
     */
    private function requisitionBudgetClassification(
        ProductService $product,
        \Illuminate\Support\Collection $budgetCedulas,
        \Illuminate\Support\Collection $expenseCategories,
    ): ?array {
        $subaccounts = $product->subaccounts
            ->filter(fn (Subaccount $subaccount) => $subaccount->legacy_budget_cedula_id)
            ->sortBy('id')
            ->values();

        if ($subaccounts->isEmpty()) {
            return null;
        }

        $subaccount = $subaccounts->count() === 1
            ? $subaccounts->first()
            : $product->departmentSubaccountMappings
                ->pluck('subaccount')
                ->first(fn (?Subaccount $mappingSubaccount) => $mappingSubaccount
                    && $subaccounts->contains('id', $mappingSubaccount->id));

        $account = $subaccount?->account;
        $budgetCedula = $budgetCedulas->get($subaccount?->legacy_budget_cedula_id);
        $expenseCategory = $expenseCategories->get($account?->legacy_expense_category_id);

        if (! $subaccount || ! $account || ! $budgetCedula || ! $expenseCategory
            || (int) $budgetCedula->expense_category_id !== (int) $expenseCategory->id) {
            return null;
        }

        return [
            'account_id' => (int) $account->id,
            'account_code' => $account->code,
            'account_name' => $account->name,
            'subaccount_id' => (int) $subaccount->id,
            'subaccount_code' => $subaccount->code,
            'subaccount_name' => $subaccount->name,
            'expense_category_id' => (int) $expenseCategory->id,
            'expense_category_name' => $expenseCategory->name,
            'budget_cedula_id' => (int) $budgetCedula->id,
            'budget_cedula_name' => $budgetCedula->name,
            'is_fixed_asset' => (bool) ($subaccount->is_fixed_asset || $account->is_fixed_asset),
        ];
    }
}

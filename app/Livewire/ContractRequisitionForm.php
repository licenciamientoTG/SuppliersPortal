<?php

namespace App\Livewire;

use App\Enum\RequisitionStatus;
use App\Models\BudgetCedula;
use App\Models\Contract;
use App\Models\ContractProduct;
use App\Models\CostCenter;
use App\Models\ExpenseCategory;
use App\Models\ProductService;
use App\Models\ReceivingLocation;
use App\Models\Requisition;
use App\Services\BudgetAccessService;
use App\Services\BudgetAllocationService;
use App\Services\BudgetCedulaCatalogService;
use App\Services\ContractPurchaseOrderService;
use App\Services\ProductBudgetClassificationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use RuntimeException;
use Throwable;

class ContractRequisitionForm extends Component
{
    public $company_id;

    public $required_date;

    public $receiving_location_id;

    public $notes = '';

    public array $items = [];

    public $companies = [];

    public $locations = [];

    public $eligibleContracts = [];

    public $availableCostCenters = [];

    public $expenseCategories = [];

    public $availableBudgetCedulas = [];

    public ?array $newItemBudgetClassification = null;

    public int $fiscalYear;

    public $newItem = [
        'contract_id' => '',
        'contract_product_id' => '',
        'quantity' => 1,
        'cost_center_id' => '',
        'budget_cedula_id' => '',
        'expense_category_id' => '',
        'notes' => '',
    ];

    public $newItemContractProducts = [];

    public $newItemSnapshotPrice = null;

    public $newItemCurrency = 'MXN';

    public function mount(): void
    {
        $user = Auth::user();

        $this->fiscalYear = (int) now()->year;
        $this->required_date = now()->toDateString();
        $this->companies = $user
            ? $user->companies()
                ->where('companies.is_active', true)
                ->orderBy('companies.name')
                ->get()
            : collect();
        $this->locations = collect();
        $this->expenseCategories = ExpenseCategory::orderBy('name')->get();
    }

    public function updatedCompanyId(): void
    {
        $user = Auth::user();
        $companyId = (int) $this->company_id;

        if (! $companyId || ! $this->userHasCompany($companyId)) {
            $this->company_id = null;
            $this->eligibleContracts = [];
            $this->availableCostCenters = [];
            $this->refreshLocations();
            $this->resetNewItemState();

            return;
        }

        $allowedSubaccounts = app(BudgetAccessService::class)->subaccountIdsFor($user);

        $this->eligibleContracts = Contract::eligible()
            ->byCompany($companyId)
            ->whereHas('products.product', fn ($query) => $query
                ->active()
                ->where(fn ($q) => $q->where('is_inventoriable', false)->orWhere(fn ($q) => $q->withAllowedSubaccounts($allowedSubaccounts))))
            ->with('supplier')
            ->get();

        $this->availableCostCenters = $user
            ? $user->costCenters()
                ->where('cost_centers.company_id', $companyId)
                ->where('cost_centers.status', 'ACTIVO')
                ->whereNull('cost_centers.deleted_at')
                ->wherePivot('is_active', true)
                ->orderBy('cost_centers.name')
                ->get([
                    'cost_centers.id',
                    'cost_centers.code',
                    'cost_centers.name',
                    'cost_centers.company_id',
                    'cost_centers.budget_type',
                ])
            : collect();

        $this->refreshLocations();
        $this->resetNewItemState();
    }

    public function updatedNewItemContractId($value): void
    {
        if (! $value) {
            $this->newItemContractProducts = [];
            $this->newItemSnapshotPrice = null;

            return;
        }

        $allowedSubaccounts = app(BudgetAccessService::class)->subaccountIdsFor(Auth::user());

        $this->newItemContractProducts = ContractProduct::where('contract_id', $value)
            ->whereHas('contract', fn ($query) => $query
                ->eligible()
                ->where('company_id', (int) $this->company_id))
            ->whereHas('product', fn ($query) => $query
                ->active()
                ->where(fn ($q) => $q->where('is_inventoriable', false)->orWhere(fn ($q) => $q->withAllowedSubaccounts($allowedSubaccounts))))
            ->with('product')
            ->get();

        $this->newItem['contract_product_id'] = '';
        $this->newItemSnapshotPrice = null;
    }

    public function updatedNewItemContractProductId($value): void
    {
        if (! $value) {
            $this->newItemSnapshotPrice = null;

            return;
        }

        $cp = ContractProduct::find($value);
        $this->newItemSnapshotPrice = $cp?->unit_price;
        $this->newItemCurrency = $cp?->currency_code ?? 'MXN';
        $this->applyProductBudgetClassification($cp?->product);
    }

    public function updatedNewItemCostCenterId(): void
    {
        $this->refreshBudgetCedulas();
    }

    public function updatedNewItemExpenseCategoryId(): void
    {
        $this->refreshBudgetCedulas();
    }

    public function addItem(): void
    {
        $this->validate([
            'newItem.contract_id' => ['required', 'integer'],
            'newItem.contract_product_id' => ['required', 'integer'],
            'newItem.quantity' => ['required', 'numeric', 'min:0.001'],
            'newItem.cost_center_id' => ['required', 'integer'],
        ], [
            'newItem.contract_id.required' => 'Selecciona un contrato.',
            'newItem.contract_product_id.required' => 'Selecciona un producto.',
            'newItem.quantity.required' => 'Ingresa la cantidad.',
            'newItem.cost_center_id.required' => 'Selecciona un centro de costo.',
        ]);

        $contract = Contract::eligible()
            ->whereKey((int) $this->newItem['contract_id'])
            ->where('company_id', (int) $this->company_id)
            ->first();
        if (! $contract || ! $contract->isEligible()) {
            $this->addError('newItem.contract_id', 'El contrato seleccionado no es valido para la empresa elegida.');

            return;
        }

        $cp = ContractProduct::where('id', $this->newItem['contract_product_id'])
            ->where('contract_id', $this->newItem['contract_id'])
            ->whereHas('product', fn ($query) => $query
                ->active()
                ->where(fn ($q) => $q->where('is_inventoriable', false)->orWhere(fn ($q) => $q->withAllowedSubaccounts(app(BudgetAccessService::class)->subaccountIdsFor(Auth::user())))))
            ->with('product')
            ->first();

        if (! $cp) {
            $this->addError('newItem.contract_product_id', 'El producto no pertenece al contrato seleccionado.');

            return;
        }

        $product = $cp->product;
        $costCenter = CostCenter::find($this->newItem['cost_center_id']);

        if (! $costCenter) {
            $this->addError('newItem.cost_center_id', 'El centro de costo seleccionado no existe.');

            return;
        }

        if (! $this->userHasAssignedCostCenter($costCenter)) {
            $this->addError('newItem.cost_center_id', 'El centro de costo no esta asignado a tu usuario.');

            return;
        }

        $classification = $this->classificationForProduct($product);
        $exempt = $product->is_inventoriable === false;
        if (! $exempt && ! app(BudgetAccessService::class)->subaccountIdsFor(Auth::user())->contains($classification['subaccount_id'])) {
            $this->addError('newItem.contract_product_id', 'El producto no corresponde a una subcuenta permitida para tu perfil presupuestal.');

            return;
        }
        $budgetCedula = BudgetCedula::find($classification['budget_cedula_id']);

        if (! $exempt && ! $budgetCedula) {
            $this->addError('newItem.contract_product_id', 'El producto no tiene subcuenta presupuestal asignada.');

            return;
        }

        $daysLeft = Carbon::today()->diffInDays($contract->end_date, false);

        $this->items[] = [
            'contract_id' => $contract->id,
            'contract_folio' => $contract->folio,
            'supplier_id' => $contract->supplier_id,
            'supplier_name' => $contract->supplier->company_name,
            'contract_product_id' => $cp->id,
            'product_name' => $this->resolveProductDisplayName($product, $cp),
            'product_service_id' => $cp->product_service_id,
            'description' => $this->resolveProductDescription($product, $cp),
            'product_code' => $product?->code,
            'item_category' => $product?->product_type,
            'unit_price' => (float) $cp->unit_price,
            'currency_code' => $cp->currency_code,
            'unit_of_measure' => $cp->unit_of_measure,
            'quantity' => (float) $this->newItem['quantity'],
            'cost_center_id' => (int) $this->newItem['cost_center_id'],
            'cost_center_name' => trim(($costCenter->code ? "{$costCenter->code} - " : '').$costCenter->name),
            'budget_cedula_id' => $classification['budget_cedula_id'],
            'budget_cedula_name' => $classification['budget_cedula_name'],
            'expense_category_id' => $classification['expense_category_id'],
            'expense_category_name' => $classification['expense_category_name'],
            'account_name' => $classification['account_name'],
            'subaccount_name' => $classification['subaccount_name'],
            'notes' => $this->newItem['notes'],
            'expiry_warning' => $daysLeft <= 30 ? $contract->end_date->format('d/m/Y') : null,
        ];

        $this->resetNewItemState();
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function submit(): void
    {
        $this->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'receiving_location_id' => ['required', 'integer', 'exists:receiving_locations,id'],
            'items' => ['required', 'array', 'min:1'],
        ]);

        if (! $this->userHasCompany((int) $this->company_id)) {
            throw ValidationException::withMessages([
                'company_id' => 'No tienes permiso para usar esta empresa.',
            ]);
        }

        if (! $this->receivingLocationBelongsToCompany()) {
            throw ValidationException::withMessages([
                'receiving_location_id' => 'La ubicación de recepción no pertenece a la empresa seleccionada.',
            ]);
        }

        try {
            DB::transaction(function () {
                $validatedItems = $this->validateSubmissionItems();

                $requisition = Requisition::create([
                    'folio' => Requisition::nextFolio(),
                    'company_id' => $this->company_id,
                    'required_date' => now()->toDateString(),
                    'receiving_location_id' => $this->receiving_location_id,
                    'description' => $this->notes,
                    'source_type' => 'contract',
                    'status' => RequisitionStatus::COMPLETED->value,
                    'created_by' => Auth::id(),
                    'updated_by' => Auth::id(),
                    'requested_by' => Auth::id(),
                ]);

                foreach ($validatedItems as $itemData) {
                    $requisition->items()->create([
                        'product_service_id' => $itemData['product_service_id'],
                        'description' => $itemData['description'],
                        'item_category' => $itemData['item_category'],
                        'product_code' => $itemData['product_code'],
                        'quantity' => $itemData['quantity'],
                        'unit' => $itemData['unit_of_measure'],
                        'suggested_vendor_id' => $itemData['suggested_vendor_id'],
                        'contract_id' => $itemData['contract_id'],
                        'contract_product_id' => $itemData['contract_product_id'],
                        'unit_price' => $itemData['unit_price'],
                        'currency_code' => $itemData['currency_code'],
                        'cost_center_id' => $itemData['cost_center_id'],
                        'budget_cedula_id' => $itemData['budget_cedula_id'],
                        'expense_category_id' => $itemData['expense_category_id'],
                        'budget_exempt_non_inventory' => $itemData['budget_exempt_non_inventory'],
                        'notes' => $itemData['notes'] ?? null,
                    ]);
                }

                $purchaseOrders = app(ContractPurchaseOrderService::class)->generateFromRequisition($requisition);

                $successMessage = "Requisicion {$requisition->folio} generada correctamente.";

                $issued = $purchaseOrders->reject->isPendingApproval();
                $pending = $purchaseOrders->filter->isPendingApproval();

                if ($issued->isNotEmpty()) {
                    $successMessage .= ' ';
                    $successMessage .= $issued->count() === 1
                        ? "Se emitio la OC {$issued->first()->folio}."
                        : "Se emitieron {$issued->count()} ordenes de compra.";
                }

                if ($pending->isNotEmpty()) {
                    $successMessage .= ' ';
                    $successMessage .= $pending->count() === 1
                        ? "La OC {$pending->first()->folio} quedo pendiente de autorizacion de {$pending->first()->assignedApprover?->name} (contrato por convenio)."
                        : "{$pending->count()} ordenes de compra quedaron pendientes de autorizacion (contratos por convenio).";
                }

                session()->flash('status', $successMessage);
                $this->redirectRoute('contracts.requisition.create');
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            Log::error('Contract requisition runtime failure.', [
                'company_id' => $this->company_id,
                'receiving_location_id' => $this->receiving_location_id,
                'items_count' => count($this->items),
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);

            throw ValidationException::withMessages([
                'items' => $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            Log::error('Contract requisition submission failed.', [
                'company_id' => $this->company_id,
                'receiving_location_id' => $this->receiving_location_id,
                'items_count' => count($this->items),
                'exception' => $exception,
            ]);

            throw ValidationException::withMessages([
                'items' => 'No se pudo generar la requisicion y la OC. Verifica las migraciones recientes de compras por contrato y vuelve a intentar.',
            ]);
        }
    }

    protected function refreshBudgetCedulas(): void
    {
        $this->availableBudgetCedulas = [];
        $this->newItem['budget_cedula_id'] = '';

        $costCenterId = (int) ($this->newItem['cost_center_id'] ?? 0);
        $expenseCategoryId = (int) ($this->newItem['expense_category_id'] ?? 0);

        if (! $costCenterId || ! $expenseCategoryId) {
            return;
        }

        $this->availableBudgetCedulas = app(BudgetCedulaCatalogService::class)
            ->getValidCedulas($costCenterId, $expenseCategoryId, $this->fiscalYear);
    }

    protected function validateSubmissionItems(): array
    {
        $user = Auth::user();
        $budgetAllocationService = app(BudgetAllocationService::class);
        $budgetCedulaCatalogService = app(BudgetCedulaCatalogService::class);

        if (! $user) {
            throw ValidationException::withMessages([
                'items' => 'Debes iniciar sesion para crear una requisicion por contrato.',
            ]);
        }

        $this->validateCurrencyConsistency();

        $validatedItems = [];
        $month = (int) now()->month;
        $allowedSubaccounts = app(BudgetAccessService::class)->subaccountIdsFor($user);

        foreach ($this->items as $index => $item) {
            $contract = Contract::with('supplier')->find($item['contract_id']);
            $contractProduct = ContractProduct::with('product')->find($item['contract_product_id']);
            $costCenter = CostCenter::find($item['cost_center_id']);
            $budgetCedula = BudgetCedula::find($item['budget_cedula_id']);
            $product = ProductService::active()->find($item['product_service_id']);
            $classification = $this->classificationForProduct($product);

            if (! $contract || ! $contract->isEligible()) {
                throw ValidationException::withMessages([
                    'items' => "El contrato {$item['contract_folio']} ya no esta activo o el proveedor fue inactivado.",
                ]);
            }

            if (! $contractProduct
                || (int) $contractProduct->contract_id !== (int) $contract->id
                || (int) $contract->company_id !== (int) $this->company_id) {
                throw ValidationException::withMessages([
                    'items' => 'La partida '.($index + 1).' ya no tiene un producto de contrato valido para la empresa seleccionada.',
                ]);
            }

            if (! $product) {
                throw ValidationException::withMessages([
                    'items' => 'La partida '.($index + 1).' no tiene un producto valido en el catalogo.',
                ]);
            }

            $exempt = $product->is_inventoriable === false;
            if (! $exempt && ($allowedSubaccounts->isEmpty()
                || ! $allowedSubaccounts->contains($classification['subaccount_id']))) {
                throw ValidationException::withMessages([
                    'items' => 'La partida '.($index + 1).' usa un producto fuera de tu perfil presupuestal.',
                ]);
            }

            if (! $costCenter || (int) $costCenter->company_id !== (int) $this->company_id) {
                throw ValidationException::withMessages([
                    'items' => 'La partida '.($index + 1).' tiene un centro de costo invalido para la empresa seleccionada.',
                ]);
            }

            $assignedToUser = $user->costCenters()
                ->where('cost_centers.id', $costCenter->id)
                ->where('cost_centers.status', 'ACTIVO')
                ->whereNull('cost_centers.deleted_at')
                ->wherePivot('is_active', true)
                ->exists();

            if (! $assignedToUser) {
                throw ValidationException::withMessages([
                    'items' => 'La partida '.($index + 1).' usa un centro de costo no asignado a tu usuario.',
                ]);
            }

            if (! $exempt && ! $costCenter->hasAnnualBudget($this->fiscalYear)) {
                throw ValidationException::withMessages([
                    'items' => 'La partida '.($index + 1)." usa un centro de costo sin presupuesto configurado para {$this->fiscalYear}.",
                ]);
            }

            if (! $exempt && (! $budgetCedula || (int) $budgetCedula->id !== (int) $classification['budget_cedula_id'])) {
                throw ValidationException::withMessages([
                    'items' => 'La partida '.($index + 1).' tiene una subcuenta distinta a la inferida por producto.',
                ]);
            }

            if (! $exempt && ! $budgetCedulaCatalogService->isValidCedulaForContext(
                (int) $costCenter->id,
                (int) $classification['expense_category_id'],
                (int) $budgetCedula->id,
                $this->fiscalYear
            )) {
                throw ValidationException::withMessages([
                    'items' => 'La partida '.($index + 1).' usa una subcuenta no permitida para ese centro de costo.',
                ]);
            }

            $lineSubtotal = round((float) $contractProduct->unit_price * (float) $item['quantity'], 2);
            $budgetCheck = $exempt ? ['available' => true] : $budgetAllocationService->checkAvailability(
                (int) $costCenter->id,
                $this->fiscalYear,
                $month,
                (int) $classification['expense_category_id'],
                $lineSubtotal,
                (int) $budgetCedula->id
            );

            if (! ($budgetCheck['available'] ?? false)) {
                throw ValidationException::withMessages([
                    'items' => 'La partida '.($index + 1).' no tiene presupuesto suficiente. '.($budgetCheck['message'] ?? ''),
                ]);
            }

            $validatedItems[] = array_merge($item, [
                'supplier_id' => $contract->supplier_id,
                'unit_price' => (float) $contractProduct->unit_price,
                'currency_code' => $contractProduct->currency_code,
                'unit_of_measure' => $contractProduct->unit_of_measure,
                'product_name' => $this->resolveProductDisplayName($product, $contractProduct),
                'description' => $this->resolveProductDescription($product, $contractProduct),
                'product_code' => $product->code,
                'item_category' => $product->product_type,
                'budget_cedula_id' => $exempt ? null : (int) $budgetCedula->id,
                'expense_category_id' => $exempt ? null : (int) $classification['expense_category_id'],
                'budget_exempt_non_inventory' => $exempt,
                'suggested_vendor_id' => $product->default_vendor_id,
            ]);
        }

        return $validatedItems;
    }

    protected function validateCurrencyConsistency(): void
    {
        $currenciesBySupplier = collect($this->items)
            ->groupBy('supplier_id')
            ->map(fn ($items) => collect($items)->pluck('currency_code')->filter()->unique()->values());

        $hasMixedCurrency = $currenciesBySupplier->contains(fn ($currencies) => $currencies->count() > 1);

        if ($hasMixedCurrency) {
            throw ValidationException::withMessages([
                'items' => 'No se permite mezclar monedas distintas para el mismo proveedor dentro de una requisicion por contrato.',
            ]);
        }
    }

    protected function resetNewItemState(): void
    {
        $this->reset(['newItem', 'newItemContractProducts', 'newItemSnapshotPrice', 'newItemCurrency', 'availableBudgetCedulas', 'newItemBudgetClassification']);
        $this->newItem = [
            'contract_id' => '',
            'contract_product_id' => '',
            'quantity' => 1,
            'cost_center_id' => '',
            'budget_cedula_id' => '',
            'expense_category_id' => '',
            'notes' => '',
        ];
        $this->newItemCurrency = 'MXN';
    }

    protected function refreshLocations(): void
    {
        $this->locations = $this->company_id
            ? ReceivingLocation::active()
                ->portalUnblocked()
                ->forCompany($this->company_id)
                ->orderBy('name')
                ->get()
            : collect();

        if ($this->receiving_location_id && ! $this->receivingLocationBelongsToCompany()) {
            $this->receiving_location_id = null;
        }
    }

    protected function receivingLocationBelongsToCompany(): bool
    {
        if (! $this->company_id || ! $this->receiving_location_id) {
            return false;
        }

        return ReceivingLocation::query()
            ->whereKey((int) $this->receiving_location_id)
            ->where('company_id', (int) $this->company_id)
            ->exists();
    }

    protected function userHasCompany(int $companyId): bool
    {
        return (bool) Auth::user()?->companies()
            ->where('companies.id', $companyId)
            ->where('companies.is_active', true)
            ->exists();
    }

    protected function userHasAssignedCostCenter(?CostCenter $costCenter): bool
    {
        if (! $costCenter || ! $this->company_id) {
            return false;
        }

        return Auth::user()?->costCenters()
            ->where('cost_centers.id', $costCenter->id)
            ->where('cost_centers.company_id', (int) $this->company_id)
            ->where('cost_centers.status', 'ACTIVO')
            ->whereNull('cost_centers.deleted_at')
            ->wherePivot('is_active', true)
            ->exists() ?? false;
    }

    protected function resolveProductDisplayName(?ProductService $product, ContractProduct $contractProduct): string
    {
        $displayName = $product?->getDisplayName();

        return is_string($displayName) && trim($displayName) !== ''
            ? trim($displayName)
            : "Producto #{$contractProduct->product_service_id}";
    }

    protected function resolveProductDescription(?ProductService $product, ContractProduct $contractProduct): string
    {
        $description = $product?->getRequisitionDescription();

        return is_string($description) && trim($description) !== ''
            ? trim($description)
            : $this->resolveProductDisplayName($product, $contractProduct);
    }

    private function classificationForProduct(?ProductService $product): array
    {
        if (! $product) {
            throw ValidationException::withMessages([
                'newItem.contract_product_id' => 'El producto seleccionado no existe.',
            ]);
        }

        if ($product->is_inventoriable === false) {
            return ['subaccount_id' => null, 'budget_cedula_id' => null, 'expense_category_id' => null,
                'budget_cedula_name' => 'No inventariable', 'expense_category_name' => 'No inventariable',
                'account_name' => 'No inventariable', 'subaccount_name' => 'No inventariable'];
        }

        try {
            return app(ProductBudgetClassificationService::class)->resolveForProduct($product, Auth::user()?->department_id);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'newItem.contract_product_id' => $exception->getMessage(),
            ]);
        }
    }

    private function applyProductBudgetClassification(?ProductService $product): void
    {
        if (! $product) {
            $this->newItem['expense_category_id'] = '';
            $this->newItem['budget_cedula_id'] = '';
            $this->newItemBudgetClassification = null;

            return;
        }

        if ($product->is_inventoriable === false) {
            $this->newItem['expense_category_id'] = '';
            $this->newItem['budget_cedula_id'] = '';
            $this->newItemBudgetClassification = $this->classificationForProduct($product);

            return;
        }

        try {
            $classification = app(ProductBudgetClassificationService::class)->resolveForProduct($product, Auth::user()?->department_id);
            $this->newItem['expense_category_id'] = $classification['expense_category_id'];
            $this->newItem['budget_cedula_id'] = $classification['budget_cedula_id'];
            $this->newItemBudgetClassification = $classification;
        } catch (RuntimeException) {
            $this->newItem['expense_category_id'] = '';
            $this->newItem['budget_cedula_id'] = '';
            $this->newItemBudgetClassification = null;
        }
    }

    public function render()
    {
        return view('livewire.contract-requisition-form');
    }
}

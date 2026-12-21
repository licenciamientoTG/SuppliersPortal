<?php

namespace App\Livewire;

use App\Enum\PurchaseType;
use App\Enum\RequisitionStatus;
use App\Models\BudgetCedula;
use App\Models\ProductService;
use App\Models\ReceivingLocation;
use App\Models\Requisition;
use App\Models\RequisitionItem;
use App\Services\BudgetAccessService;
use App\Services\ProductBudgetClassificationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\WithFileUploads;

class RequisitionForm extends Component
{
    use WithFileUploads;

    // ===== PROPIEDADES DE MODO =====
    public $isEditMode = false;

    public $requisitionId;

    public $folio;

    // ===== PROPIEDADES DEL FORMULARIO =====
    public $company_id;

    public $required_date;

    public $description = '';

    public array $itemAttachments = [];

    // ===== COLECCIONES =====
    public $companies = [];

    public $receivingLocations = [];

    public $costCenterCatalog = [];

    // ===== UBICACIÓN DE RECEPCIÓN =====
    public $receiving_location_id;

    // ===== CONTADOR DE CARACTERES =====
    public $descriptionMaxLength = 500;

    public $descriptionRemainingChars = 500;

    // ===== PARTIDAS =====
    public $items = [];

    public $editingItemIndex = null;

    /**
     * Inicialización del componente.
     * Soporta modo CREACIÓN y EDICIÓN.
     */
    public function mount($requisition = null)
    {
        // Cargar solo las compañías del usuario autenticado
        $this->companies = Auth::user()->companies()->orderBy('name')->get();

        // Cargar ubicaciones de recepción activas
        $this->costCenterCatalog = Auth::user()->costCenters()
            ->select([
                'cost_centers.id',
                'cost_centers.company_id',
                'cost_centers.purchase_type',
                'cost_centers.code',
                'cost_centers.name',
            ])
            ->where('cost_centers.status', 'ACTIVO')
            ->whereNull('cost_centers.deleted_at')
            ->wherePivot('is_active', true)
            ->orderBy('cost_centers.code')
            ->get()
            ->map(function ($costCenter) {
                return [
                    'id' => (string) $costCenter->id,
                    'company_id' => (string) $costCenter->company_id,
                    'purchase_type' => $costCenter->purchase_type instanceof PurchaseType
                        ? $costCenter->purchase_type->value
                        : (string) $costCenter->purchase_type,
                    'code' => $costCenter->code,
                    'name' => $costCenter->name,
                    'is_default' => (bool) ($costCenter->pivot->is_default ?? false),
                ];
            })
            ->values()
            ->toArray();

        if ($requisition && $requisition->exists) {
            // ===== MODO EDICIÓN =====
            $this->isEditMode = true;
            $this->requisitionId = $requisition->id;
            $this->folio = $requisition->folio;

            // Validar que sea editable (solo DRAFT)
            if ($requisition->status->value !== RequisitionStatus::DRAFT->value && $requisition->status->value !== RequisitionStatus::REJECTED->value) {
                session()->flash('error', 'Solo se pueden editar requisiciones en estado Borrador o Rechazada.');

                return redirect()->route('requisitions.index');
            }

            // Cargar datos del formulario
            $this->company_id = $requisition->company_id;
            $this->description = $requisition->description;
            $this->required_date = now()->toDateString();

            // Cargar ubicación de recepción de la cabecera
            $this->receiving_location_id = $requisition->receiving_location_id;

            // Cargar partidas existentes
            $this->items = $requisition->items->map(function ($item) {
                return [
                    'product_id' => $item->product_service_id,
                    'product_name' => $item->productService->short_name ?? $item->description,
                    'description' => filled($item->description)
                        ? $item->description
                        : $item->productService?->getRequisitionDescription(),
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                    'expense_category_id' => $item->expense_category_id,
                    'expense_category_name' => $item->expenseCategory->name ?? 'N/A',
                    'budget_cedula_id' => $item->budget_cedula_id,
                    'budget_cedula_name' => $item->budgetCedula->name ?? 'N/A',
                    'cost_center_id' => $item->cost_center_id,
                    'cost_center_name' => $item->costCenter?->name ?? 'N/A',
                    'purchase_type' => $item->costCenter?->purchase_type instanceof \App\Enum\PurchaseType
                        ? $item->costCenter->purchase_type->value
                        : (string) ($item->costCenter?->purchase_type ?? ''),
                    'notes' => $item->notes ?? '',
                ];
            })->toArray();

            // Actualizar contador de caracteres
            $this->updatedDescription($this->description);
        } else {
            // ===== MODO CREACIÓN =====
            $this->isEditMode = false;
            $this->required_date = now()->toDateString();
            $this->items = [];

            if ($this->companies->count() === 1) {
                $this->company_id = $this->companies->first()->id;
            }
        }

        $this->refreshReceivingLocations();
    }

    // =====================================================
    // MÉTODOS DE GUARDADO
    // =====================================================

    /**
     * Guardar como borrador.
     */
    public function saveDraft()
    {
        $this->save('draft');
    }

    /**
     * Enviar a Compras.
     */
    public function submit()
    {
        $this->save('pending');
    }

    /**
     * Método privado para guardar/actualizar la requisición.
     */
    private function save($status = 'draft')
    {
        // Validar campos obligatorios
        $this->validate([
            'company_id' => 'required|exists:companies,id',
            'receiving_location_id' => 'required|exists:receiving_locations,id',
            'description' => 'nullable|string|max:500',
            'itemAttachments.*' => 'nullable|file|mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg|max:10240',
        ], [
            'company_id.required' => 'La compañía es obligatoria.',
            'receiving_location_id.required' => 'La ubicación de recepción es obligatoria.',
        ]);

        // Validar que tenga al menos una partida (RN-003)
        if (empty($this->items)) {
            $this->dispatch('validation-error', message: 'Debe agregar al menos una partida a la requisición (RN-003).');

            return;
        }

        foreach ($this->items as $item) {
            $validationError = $this->validateItemPayload($item);

            if ($validationError !== null) {
                $this->dispatch(
                    'validation-error',
                    message: $validationError
                );

                return;
            }
        }

        $this->items = array_map(fn ($item) => $this->enrichItemWithBudgetClassification($item), $this->items);

        if (! $this->receivingLocationBelongsToCompany()) {
            $this->addError('receiving_location_id', 'La ubicación de recepción no pertenece a la compañía seleccionada.');
            $this->dispatch('validation-error', message: 'La ubicación de recepción no pertenece a la compañía seleccionada.');

            return;
        }

        try {
            DB::beginTransaction();

            if ($this->isEditMode) {
                // ===== MODO EDICIÓN =====
                $requisition = Requisition::findOrFail($this->requisitionId);
                $existingExemptions = $requisition->items()->get()->keyBy('product_service_id');
                $newFlow = $existingExemptions->contains(fn ($item) => $item->budget_exempt_non_inventory !== null);
                $existingAttachments = $requisition->items()
                    ->with('attachment')
                    ->orderBy('line_number')
                    ->get()
                    ->mapWithKeys(function (RequisitionItem $item): array {
                        return [$item->line_number => $item->attachment?->only([
                            'disk',
                            'path',
                            'original_name',
                            'mime_type',
                            'size',
                        ])];
                    })
                    ->all();

                // Actualizar datos principales
                $requisition->update([
                    'company_id' => $this->company_id,
                    'receiving_location_id' => $this->receiving_location_id,
                    'department_id' => Auth::user()->department_id,
                    'required_date' => now()->toDateString(),
                    'description' => $this->description,
                    'status' => $status === 'pending' ? 'draft' : $status, // Se cambiará después si es pending
                    'updated_by' => Auth::id(),
                ]);

                // Eliminar partidas existentes
                $requisition->items()->delete();

                // Recrear partidas
                foreach ($this->items as $index => $item) {
                    $product = \App\Models\ProductService::find($item['product_id']);
                    $itemDescription = $this->resolvedItemDescription($item, $product);
                    $requisitionItem = RequisitionItem::create([
                        'requisition_id' => $requisition->id,
                        'product_service_id' => $item['product_id'],
                        'line_number' => $index + 1,
                        'product_code' => $product->code,
                        'description' => $itemDescription,
                        'expense_category_id' => $item['expense_category_id'],
                        'budget_cedula_id' => $item['budget_cedula_id'],
                        'budget_exempt_non_inventory' => $existingExemptions->has($product->id)
                            ? $existingExemptions->get($product->id)->budget_exempt_non_inventory
                            : ($newFlow ? $product->is_inventoriable === false : null),
                        'cost_center_id' => $item['cost_center_id'],
                        'item_category' => $product->product_type,
                        'quantity' => $item['quantity'],
                        'unit' => $item['unit'],
                        'suggested_vendor_id' => $product->default_vendor_id ?? null,
                        'notes' => $item['notes'] ?? null,
                        // RC-01 #4: congelado al capturar, no se recalcula si el precio del catálogo cambia después.
                        'estimated_amount' => round((float) $product->estimated_price * (float) $item['quantity'], 2),
                    ]);

                    if ($attachment = $existingAttachments[$index + 1] ?? null) {
                        $requisitionItem->attachment()->create($attachment);
                    }
                }

                $message = "Requisición {$requisition->folio} actualizada correctamente";
            } else {
                // ===== MODO CREACIÓN =====
                $requisition = Requisition::create([
                    'company_id' => $this->company_id,
                    'receiving_location_id' => $this->receiving_location_id,
                    'department_id' => Auth::user()->department_id,
                    'folio' => Requisition::nextFolio(),
                    'requested_by' => Auth::id(),
                    'required_date' => now()->toDateString(),
                    'description' => $this->description,
                    'status' => 'draft',
                    'created_by' => Auth::id(),
                ]);

                // Crear partidas
                foreach ($this->items as $index => $item) {
                    $product = \App\Models\ProductService::find($item['product_id']);
                    $itemDescription = $this->resolvedItemDescription($item, $product);
                    RequisitionItem::create([
                        'requisition_id' => $requisition->id,
                        'product_service_id' => $item['product_id'],
                        'line_number' => $index + 1,
                        'product_code' => $product->code,
                        'description' => $itemDescription,
                        'expense_category_id' => $item['expense_category_id'],
                        'budget_cedula_id' => $item['budget_cedula_id'],
                        'budget_exempt_non_inventory' => $product->is_inventoriable === false,
                        'cost_center_id' => $item['cost_center_id'],
                        'item_category' => $product->product_type,
                        'quantity' => $item['quantity'],
                        'unit' => $item['unit'],
                        'suggested_vendor_id' => $product->default_vendor_id ?? null,
                        'notes' => $item['notes'] ?? null,
                        // RC-01 #4: congelado al capturar, no se recalcula si el precio del catálogo cambia después.
                        'estimated_amount' => round((float) $product->estimated_price * (float) $item['quantity'], 2),
                    ]);
                }

                $message = "Requisición creada con folio: {$requisition->folio}";
            }

            foreach ($requisition->items()->orderBy('line_number')->get() as $index => $requisitionItem) {
                $this->persistItemAttachment($requisitionItem, $this->items[$index]['attachment_key'] ?? null);
            }

            $requisition->refreshRepseFlag();

            // Si se va a enviar a Compras
            if ($status === 'pending') {
                Log::info('📤 Enviando requisición a Compras desde Livewire', [
                    'requisition_id' => $requisition->id,
                    'folio' => $requisition->folio,
                ]);

                $requisition->refresh();
                $requisition->load('requester', 'items');

                $sent = $requisition->submitToCompras();

                if (! $sent) {
                    throw new \Exception('No se pudo enviar la requisición a Compras.');
                }

                $message = "Requisición {$requisition->folio} enviada a Compras correctamente";
            }

            DB::commit();

            session()->flash('success', $message);

            return redirect()->route('requisitions.index');
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('❌ Error al guardar requisición en Livewire', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            $this->dispatch('save-error', message: 'Error al guardar la requisición: '.$e->getMessage());
        }
    }

    // =====================================================
    // LISTENERS
    // =====================================================

    public function updatedCompanyId($value)
    {
        $userCompanyIds = Auth::user()->companies()->pluck('companies.id')->toArray();

        if ($value && ! in_array($value, $userCompanyIds)) {
            $this->addError('company_id', 'No tienes permiso para usar esta compañía.');
            $this->company_id = null;
        }

        $this->receiving_location_id = null;
        $this->items = [];
        $this->editingItemIndex = null;
        $this->refreshReceivingLocations();
    }

    #[Renderless]
    public function selectCompany($value): void
    {
        $previousCompanyId = $this->company_id ? (int) $this->company_id : null;
        $newCompanyId = $value ? (int) $value : null;

        $this->company_id = $newCompanyId;

        $userCompanyIds = Auth::user()->companies()->pluck('companies.id')->map(fn ($id) => (int) $id)->all();

        if ($newCompanyId && ! in_array($newCompanyId, $userCompanyIds, true)) {
            $this->addError('company_id', 'No tienes permiso para usar esta compañía.');
            $this->company_id = null;
            $newCompanyId = null;
        }

        if ($previousCompanyId !== $newCompanyId) {
            $this->items = [];
            $this->editingItemIndex = null;
        }

        $this->receiving_location_id = null;
        $this->dispatch('company-context-changed', itemsCleared: $previousCompanyId !== $newCompanyId);
    }

    public function updatedDescription($value)
    {
        $this->descriptionRemainingChars = $this->descriptionMaxLength - strlen($value);
    }

    /**
     * La carga de un adjunto actualiza una propiedad temporal de Livewire.
     *
     * La interfaz de partidas se administra deliberadamente en JavaScript para
     * conservar los controles Select2 y el archivo seleccionado. Re-renderizar
     * el componente completo al finalizar esa carga hace que Livewire intente
     * reconciliar un DOM que no le pertenece y termina perdiendo el snapshot.
     */
    public function updatedItemAttachments(): void
    {
        $this->skipRender();
    }

    // =====================================================
    // GESTIÓN DE PARTIDAS
    // =====================================================

    #[Renderless]
    public function addItem($itemData): bool
    {
        $itemData = $this->enrichItemWithBudgetClassification($itemData);
        $itemData = $this->withResolvedItemDescription($itemData);

        $validationError = $this->validateItemPayload($itemData);

        if ($validationError !== null) {
            $this->dispatch('item-error', message: $validationError);

            return false;
        }

        $this->items[] = [
            'product_id' => $itemData['product_id'],
            'product_name' => $itemData['product_name'],
            'description' => $itemData['description'],
            'quantity' => $itemData['quantity'],
            'unit' => $itemData['unit'],
            'expense_category_id' => $itemData['expense_category_id'],
            'expense_category_name' => $itemData['expense_category_name'],
            'budget_cedula_id' => $itemData['budget_cedula_id'],
            'budget_cedula_name' => $itemData['budget_cedula_name'],
            'cost_center_id' => $itemData['cost_center_id'],
            'cost_center_name' => $itemData['cost_center_name'],
            'purchase_type' => $itemData['purchase_type'],
            'notes' => $itemData['notes'] ?? '',
            'attachment_key' => $itemData['attachment_key'] ?? null,
        ];

        $this->dispatch(
            'item-added',
            message: 'Partida agregada correctamente',
            item: end($this->items),
            items: $this->items,
        );

        return true;
    }

    #[Renderless]
    public function updateItem($index, $itemData): bool
    {
        if (! isset($this->items[$index])) {
            $this->dispatch('item-error', message: 'Partida no encontrada');

            return false;
        }

        $itemData = $this->enrichItemWithBudgetClassification($itemData);
        $itemData = $this->withResolvedItemDescription($itemData);

        $validationError = $this->validateItemPayload($itemData);

        if ($validationError !== null) {
            $this->dispatch('item-error', message: $validationError);

            return false;
        }

        $this->items[$index] = [
            'product_id' => $itemData['product_id'],
            'product_name' => $itemData['product_name'],
            'description' => $itemData['description'],
            'quantity' => $itemData['quantity'],
            'unit' => $itemData['unit'],
            'expense_category_id' => $itemData['expense_category_id'],
            'expense_category_name' => $itemData['expense_category_name'],
            'budget_cedula_id' => $itemData['budget_cedula_id'],
            'budget_cedula_name' => $itemData['budget_cedula_name'],
            'cost_center_id' => $itemData['cost_center_id'],
            'cost_center_name' => $itemData['cost_center_name'],
            'purchase_type' => $itemData['purchase_type'],
            'notes' => $itemData['notes'] ?? '',
            'attachment_key' => $itemData['attachment_key'] ?? null,
        ];

        $this->dispatch(
            'item-updated',
            message: 'Partida actualizada correctamente',
            items: $this->items,
        );

        return true;
    }

    #[Renderless]
    public function removeItem($index)
    {
        if (isset($this->items[$index])) {
            unset($this->items[$index]);
            $this->items = array_values($this->items);
            $this->dispatch('item-removed', message: 'Partida eliminada correctamente');
        }
    }

    public function getItemForEdit($index)
    {
        if (isset($this->items[$index])) {
            $this->editingItemIndex = $index;

            return $this->items[$index];
        }

        return null;
    }

    public function render()
    {
        return view('livewire.requisition-form');
    }

    private function refreshReceivingLocations(): void
    {
        $this->receivingLocations = $this->company_id
            ? ReceivingLocation::active()
                ->portalUnblocked()
                ->forCompany($this->company_id)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'city'])
            : collect();

        if ($this->receiving_location_id && ! $this->receivingLocationBelongsToCompany()) {
            $this->receiving_location_id = null;
        }
    }

    private function persistItemAttachment(RequisitionItem $item, ?string $attachmentKey): void
    {
        if (! $attachmentKey || empty($this->itemAttachments[$attachmentKey])) {
            return;
        }

        $attachment = $this->itemAttachments[$attachmentKey];
        $disk = 'local';
        $path = $attachment->store("requisition-item-attachments/{$item->id}", $disk);

        $item->attachment()->updateOrCreate([], [
            'disk' => $disk,
            'path' => $path,
            'original_name' => $attachment->getClientOriginalName(),
            'mime_type' => $attachment->getMimeType(),
            'size' => $attachment->getSize(),
        ]);
    }

    private function receivingLocationBelongsToCompany(): bool
    {
        if (! $this->company_id || ! $this->receiving_location_id) {
            return false;
        }

        return ReceivingLocation::query()
            ->whereKey((int) $this->receiving_location_id)
            ->where('company_id', (int) $this->company_id)
            ->exists();
    }

    private function withResolvedItemDescription(array $itemData): array
    {
        $itemData['description'] = $this->resolvedItemDescription($itemData);

        return $itemData;
    }

    private function resolvedItemDescription(array $itemData, ?ProductService $product = null): string
    {
        $description = trim((string) ($itemData['description'] ?? ''));

        if ($description !== '') {
            return $description;
        }

        $product ??= ProductService::find($itemData['product_id'] ?? null);

        return $product?->getRequisitionDescription() ?? 'Sin descripción';
    }

    private function validateItemPayload(array $itemData): ?string
    {
        $itemData = $this->enrichItemWithBudgetClassification($itemData);

        if (empty($itemData['product_id'])
            || empty($itemData['cost_center_id'])) {
            return 'Faltan campos obligatorios';
        }

        $product = ProductService::query()
            ->active()
            ->whereKey((int) $itemData['product_id'])
            ->first();

        if (! $product) {
            return 'El producto seleccionado no está disponible.';
        }

        $validCostCenter = Auth::user()->costCenters()
            ->where('cost_centers.id', (int) $itemData['cost_center_id'])
            ->where('cost_centers.company_id', (int) $this->company_id)
            ->where('cost_centers.status', 'ACTIVO')
            ->whereNull('cost_centers.deleted_at')
            ->wherePivot('is_active', true)->exists();
        if (! $validCostCenter) {
            return 'El centro de costo no pertenece a la compañía o no está disponible para tu usuario.';
        }

        if ($this->isExemptProduct($product)) {
            return null;
        }

        if (empty($itemData['expense_category_id']) || empty($itemData['budget_cedula_id'])) {
            return 'Faltan campos obligatorios';
        }

        $allowedSubaccounts = app(BudgetAccessService::class)->subaccountIdsFor(Auth::user());

        try {
            $classification = app(ProductBudgetClassificationService::class)
                ->resolveForProduct($product, Auth::user()?->department_id);
        } catch (\RuntimeException) {
            return 'El producto no tiene una clasificación presupuestal válida para tu usuario.';
        }

        if ($allowedSubaccounts->isEmpty()
            || ! $allowedSubaccounts->contains($classification['subaccount_id'])) {
            return 'No tienes acceso a la subcuenta presupuestal de este producto.';
        }

        $validCostCenter = Auth::user()->costCenters()
            ->where('cost_centers.id', (int) $itemData['cost_center_id'])
            ->where('cost_centers.company_id', (int) $this->company_id)
            ->where('cost_centers.status', 'ACTIVO')
            ->whereNull('cost_centers.deleted_at')
            ->wherePivot('is_active', true)
            ->exists();

        if (! $validCostCenter) {
            return 'El centro de costo no pertenece a la compañía o no está disponible para tu usuario.';
        }

        $cedula = BudgetCedula::query()
            ->whereKey((int) $itemData['budget_cedula_id'])
            ->where('expense_category_id', (int) $itemData['expense_category_id'])
            ->first();

        if (! $cedula) {
            return false;
        }

        $missingTargets = app(\App\Services\CostCenterDistributionService::class)->missingBudgetTargets(
            (int) $itemData['cost_center_id'],
            (int) $itemData['expense_category_id'],
            (int) $itemData['budget_cedula_id'],
            now()->year
        );

        if ($missingTargets->isNotEmpty()) {
            return 'Sin presupuesto asignado en: '.$missingTargets->map(fn ($center) => $center->code.' '.$center->name)->implode(', ');
        }

        return null;
    }

    private function enrichItemWithBudgetClassification(array $itemData): array
    {
        if (empty($itemData['product_id'])) {
            return $itemData;
        }

        $product = ProductService::find($itemData['product_id']);
        if ($product && $this->isExemptProduct($product)) {
            return array_merge($itemData, [
                'expense_category_id' => null, 'expense_category_name' => 'No inventariable',
                'budget_cedula_id' => null, 'budget_cedula_name' => 'No inventariable',
            ]);
        }

        try {
            $classification = app(ProductBudgetClassificationService::class)
                ->resolveForProduct((int) $itemData['product_id'], Auth::user()?->department_id);
        } catch (\RuntimeException $exception) {
            return $itemData;
        }

        return array_merge($itemData, [
            'expense_category_id' => $classification['expense_category_id'],
            'expense_category_name' => $classification['expense_category_name'],
            'budget_cedula_id' => $classification['budget_cedula_id'],
            'budget_cedula_name' => $classification['budget_cedula_name'],
            'account_name' => $classification['account_name'],
            'subaccount_name' => $classification['subaccount_name'],
        ]);
    }

    private function isExemptProduct(ProductService $product): bool
    {
        if (! $this->isEditMode) {
            return $product->is_inventoriable === false;
        }

        $items = RequisitionItem::query()->where('requisition_id', $this->requisitionId)->get();
        $existing = $items->firstWhere('product_service_id', $product->id);
        if ($existing) {
            return $existing->budget_exempt_non_inventory === true;
        }

        return $items->contains(fn ($item) => $item->budget_exempt_non_inventory !== null)
            && $product->is_inventoriable === false;
    }
}

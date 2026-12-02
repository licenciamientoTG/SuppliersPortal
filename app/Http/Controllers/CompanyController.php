<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class CompanyController extends Controller
{
    /**
     * Campos del domicilio fiscal que deben capturarse juntos (el número interior es opcional).
     */
    private const REQUIRED_FISCAL_ADDRESS_FIELDS = [
        'fiscal_street',
        'fiscal_exterior_number',
        'fiscal_neighborhood',
        'fiscal_municipality',
        'fiscal_state',
        'fiscal_postal_code',
    ];

    /**
     * Mostrar la vista principal de empresas.
     */
    public function index()
    {
        return view('companies.index', ['companyCount' => Company::count()]);
    }

    /**
     * Endpoint AJAX para DataTable. Todo va en la columna "ui" como texto plano:
     * la vista lo escapa al pintarlo.
     */
    public function datatable(Request $request)
    {
        $companies = Company::query()->get([
            'id', 'code', 'name', 'legal_name', 'rfc', 'tax_regime', 'is_active',
            'fiscal_street', 'fiscal_exterior_number', 'fiscal_interior_number',
            'fiscal_neighborhood', 'fiscal_municipality', 'fiscal_state', 'fiscal_postal_code',
        ]);
        $usage = Company::usageCounts($companies->pluck('id')->all());

        return DataTables::of($companies)
            ->addColumn('ui', function (Company $company) use ($usage) {
                $counts = $usage[$company->id] ?? [];

                return [
                    'code' => $company->code,
                    'name' => $company->name,
                    'legal_name' => $company->legal_name,
                    'rfc' => $company->rfc,
                    'tax_regime' => $company->taxRegimeLabel(),
                    'address' => implode(' · ', $company->fiscalAddressLines()),
                    'missing' => $company->fiscalMissing(),
                    'active' => (bool) $company->is_active,
                    'in_use' => Company::describeUsage($counts),
                    'edit_url' => route('companies.edit', $company),
                    'delete_url' => route('companies.destroy', $company),
                    'toggle_url' => route('companies.toggle-active', $company),
                ];
            })
            ->only(['id', 'ui'])
            ->escapeColumns([])
            ->make(true);
    }

    /**
     * Mostrar formulario de creación.
     */
    public function create()
    {
        // Instancia vacía con algunos defaults razonables
        $company = new Company([
            'locale' => app()->getLocale() ?? 'es_MX',
            'timezone' => config('app.timezone', 'America/Mexico_City'),
            'currency_code' => 'MXN',
            'is_active' => true,
        ]);
        $taxRegimes = Company::taxRegimeOptions();

        return view('companies.partials.form', compact('company', 'taxRegimes'));
    }

    /**
     * Guardar una nueva empresa.
     */
    public function store(Request $request)
    {
        $validated = $request->validate($this->rules(), [], $this->attributes());

        // Normalizar a boolean real
        $validated['is_active'] = $request->boolean('is_active');

        Company::create($validated);

        return response()->json(['success' => true]);
    }

    /**
     * Mostrar formulario de edición.
     */
    public function edit(Company $company)
    {
        $taxRegimes = Company::taxRegimeOptions();

        // Devuelve solo el HTML del formulario (partial)
        return view('companies.partials.form', compact('company', 'taxRegimes'));
    }

    /**
     * Actualizar una empresa existente.
     */
    public function update(Request $request, Company $company)
    {
        $validated = $request->validate($this->rules($company), [], $this->attributes());

        $validated['is_active'] = $request->boolean('is_active');

        $company->update($validated);

        return response()->json(['success' => true]);
    }

    /**
     * Eliminar empresa. Solo si nada la usa: si tiene centros de costo, usuarios,
     * requisiciones, etc., se responde 422 explicando qué tiene para desactivarla.
     */
    public function destroy(Company $company)
    {
        $usage = Company::usageCounts([$company->id])[$company->id] ?? [];

        if ($usage !== []) {
            return response()->json([
                'success' => false,
                'in_use' => true,
                'message' => "No se puede eliminar {$company->name}: tiene ".Company::describeUsage($usage).'. Desactívala para que deje de usarse.',
            ], 422);
        }

        $company->delete();

        return response()->json(['success' => true, 'message' => "{$company->name} se eliminó."]);
    }

    /**
     * Activar o desactivar una empresa desde el listado.
     */
    public function toggleActive(Company $company)
    {
        $company->update(['is_active' => ! $company->is_active]);

        return response()->json([
            'success' => true,
            'active' => $company->is_active,
            'message' => $company->is_active ? "{$company->name} se reactivó." : "{$company->name} se desactivó.",
        ]);
    }

    /**
     * Reglas compartidas de alta y edición. El domicilio fiscal es opcional,
     * pero si se captura cualquier dato deben completarse todos los obligatorios.
     */
    private function rules(?Company $company = null): array
    {
        $fiscalAddressRequiredWith = function (string $field): string {
            $others = array_diff([...self::REQUIRED_FISCAL_ADDRESS_FIELDS, 'fiscal_interior_number'], [$field]);

            return 'required_with:'.implode(',', $others);
        };

        return [
            'code' => 'required|string|max:20|unique:companies,code'.($company ? ','.$company->id : ''),
            'name' => 'required|string|max:150',
            'legal_name' => 'nullable|string|max:200',
            'rfc' => 'nullable|string|max:13',
            'tax_regime' => ['nullable', 'string', Rule::in(array_keys(Company::taxRegimeOptions()))],
            'fiscal_street' => ['nullable', 'string', 'max:150', $fiscalAddressRequiredWith('fiscal_street')],
            'fiscal_exterior_number' => ['nullable', 'string', 'max:20', $fiscalAddressRequiredWith('fiscal_exterior_number')],
            'fiscal_interior_number' => ['nullable', 'string', 'max:20'],
            'fiscal_neighborhood' => ['nullable', 'string', 'max:100', $fiscalAddressRequiredWith('fiscal_neighborhood')],
            'fiscal_municipality' => ['nullable', 'string', 'max:100', $fiscalAddressRequiredWith('fiscal_municipality')],
            'fiscal_state' => ['nullable', 'string', 'max:50', $fiscalAddressRequiredWith('fiscal_state')],
            'fiscal_postal_code' => ['nullable', 'digits:5', $fiscalAddressRequiredWith('fiscal_postal_code')],
            'locale' => 'nullable|string|max:10',
            'timezone' => 'nullable|string|max:50',
            'currency_code' => 'nullable|string|max:10',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'domain' => 'nullable|string|max:150',
            'website' => 'nullable|string|max:150',
            'logo_path' => 'nullable|string|max:255',
            'is_active' => 'required|boolean', // con el hidden siempre viene
        ];
    }

    /** Nombres legibles para los mensajes de validación del domicilio fiscal. */
    private function attributes(): array
    {
        return [
            'tax_regime' => 'régimen fiscal',
            'fiscal_street' => 'calle',
            'fiscal_exterior_number' => 'número exterior',
            'fiscal_interior_number' => 'número interior',
            'fiscal_neighborhood' => 'colonia',
            'fiscal_municipality' => 'municipio o alcaldía',
            'fiscal_state' => 'estado',
            'fiscal_postal_code' => 'código postal',
        ];
    }
}

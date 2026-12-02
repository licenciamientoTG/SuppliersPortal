<?php

namespace App\Models;

use App\Support\SupplierFiscalCatalog;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Company extends Model
{
    use HasFactory;

    protected $table = 'companies';

    protected $fillable = [
        'code',
        'name',
        'legal_name',
        'rfc',
        'tax_regime',
        'fiscal_street',
        'fiscal_exterior_number',
        'fiscal_interior_number',
        'fiscal_neighborhood',
        'fiscal_municipality',
        'fiscal_state',
        'fiscal_postal_code',
        'locale',
        'timezone',
        'currency_code',
        'phone',
        'email',
        'domain',
        'website',
        'logo_path',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Usuarios asignados a esta compañía.
     */
    public function users()
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Estaciones de servicio de esta compañía.
     */
    public function stations()
    {
        return $this->hasMany(Station::class);
    }

    /**
     * Centros de costo que pertenecen a esta compañía.
     */
    public function costCenters()
    {
        return $this->hasMany(CostCenter::class);
    }

    /**
     * Centros de costo activos de esta compañía.
     */
    public function activeCostCenters()
    {
        return $this->costCenters()->where('is_active', true);
    }

    /**
     * Scope: empresas visibles para un usuario (todas en las que está dado de alta).
     */
    public function scopeVisibleTo($query, User $user)
    {
        // Si manejas roles con Spatie y quieres superadmin libre, descomenta:
        // if ($user->hasRole('super-admin')) return $query;

        return $query->whereHas('users', function ($q) use ($user) {
            $q->where('users.id', $user->id);
        });
    }

    /**
     * Tablas que apuntan a una empresa, con su nombre en singular y plural.
     * Una empresa con cualquiera de estos registros no se puede eliminar.
     */
    public const USAGE_TABLES = [
        'cost_centers' => ['centro de costo', 'centros de costo'],
        'requisitions' => ['requisición', 'requisiciones'],
        'contracts' => ['contrato', 'contratos'],
        'stations' => ['estación', 'estaciones'],
        'receiving_locations' => ['ubicación de recepción', 'ubicaciones de recepción'],
        'company_user' => ['usuario asignado', 'usuarios asignados'],
        'products_services' => ['producto del catálogo', 'productos del catálogo'],
        'cfdi_validation_logs' => ['validación de CFDI', 'validaciones de CFDI'],
    ];

    /**
     * Cuántos registros de cada tabla apuntan a cada empresa.
     *
     * @return array<int, array<string, int>> [company_id => [tabla => total]]
     */
    public static function usageCounts(?array $companyIds = null): array
    {
        $usage = [];

        foreach (array_keys(self::USAGE_TABLES) as $table) {
            if (! Schema::hasColumn($table, 'company_id')) {
                continue;
            }

            DB::table($table)
                ->when($companyIds !== null, fn ($q) => $q->whereIn('company_id', $companyIds))
                ->whereNotNull('company_id')
                ->groupBy('company_id')
                ->selectRaw('company_id, COUNT(*) as total')
                ->pluck('total', 'company_id')
                ->each(function ($total, $companyId) use (&$usage, $table) {
                    $usage[(int) $companyId][$table] = (int) $total;
                });
        }

        return $usage;
    }

    /** Texto legible de lo que usa la empresa, p. ej. "12 centros de costo y 3 usuarios asignados". */
    public static function describeUsage(array $counts): string
    {
        $parts = collect($counts)
            ->filter()
            ->map(fn ($total, $table) => $total.' '.self::USAGE_TABLES[$table][$total === 1 ? 0 : 1])
            ->values();

        if ($parts->count() <= 1) {
            return (string) $parts->first();
        }

        return $parts->slice(0, -1)->implode(', ').' y '.$parts->last();
    }

    /**
     * Qué datos del membrete fiscal faltan (vacío = listo para las órdenes de compra).
     *
     * @return array<int, string>
     */
    public function fiscalMissing(): array
    {
        $addressFields = ['fiscal_street', 'fiscal_exterior_number', 'fiscal_neighborhood', 'fiscal_municipality', 'fiscal_state', 'fiscal_postal_code'];

        return array_values(array_filter([
            blank($this->legal_name) ? 'razón social' : null,
            blank($this->rfc) ? 'RFC' : null,
            blank($this->tax_regime) ? 'régimen' : null,
            collect($addressFields)->contains(fn ($field) => blank($this->{$field})) ? 'domicilio' : null,
        ]));
    }

    /**
     * Regímenes fiscales SAT seleccionables para la empresa, indexados por clave.
     *
     * @return array<string, string>
     */
    public static function taxRegimeOptions(): array
    {
        $options = [];

        foreach (SupplierFiscalCatalog::taxRegimes() as $regime) {
            $options[$regime['code']] ??= $regime['label'];
        }

        ksort($options);

        return $options;
    }

    /** Clave y descripción del régimen fiscal, p. ej. "601 · General de Ley Personas Morales". */
    public function taxRegimeLabel(): ?string
    {
        if (blank($this->tax_regime)) {
            return null;
        }

        $label = self::taxRegimeOptions()[$this->tax_regime] ?? null;

        return $label ? $this->tax_regime.' · '.$label : $this->tax_regime;
    }

    /**
     * Domicilio fiscal en dos líneas para el membrete:
     * calle, números y colonia; luego municipio, estado y C.P.
     *
     * @return array<int, string>
     */
    public function fiscalAddressLines(): array
    {
        $street = collect([
            collect([$this->fiscal_street, $this->fiscal_exterior_number])->filter()->implode(' '),
            filled($this->fiscal_interior_number) ? 'Int. '.$this->fiscal_interior_number : null,
            $this->fiscal_neighborhood,
        ])->filter()->implode(', ');

        $locality = collect([
            collect([$this->fiscal_municipality, $this->fiscal_state])->filter()->implode(', '),
            filled($this->fiscal_postal_code) ? 'C.P. '.$this->fiscal_postal_code : null,
        ])->filter()->implode(' · ');

        return array_values(array_filter([$street, $locality]));
    }
}

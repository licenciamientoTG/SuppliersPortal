@extends('layouts.zircos')

@section('title', 'Detalle Producto/Servicio')
@section('page.title', $productService->code)
@section('page.breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('products-services.index') }}">Catálogo</a></li>
    <li class="breadcrumb-item active">{{ $productService->code }}</li>
@endsection

@php
    $catalogState = $productService->catalogState();
    $canManageStatus = auth()->user()->can('manageStatus', $productService);
    $isActive = $catalogState === 'ACTIVE';

    $buyers = $access['buyers'];
    $profiles = $access['profiles'];
    $productSubaccounts = $access['subaccounts'];
    $activeSubaccounts = $productSubaccounts->where('is_active', true);
    $blockedCount = $profiles->sum(fn ($p) => $p->blocked_users->count());

    $specifications = is_string($productService->specifications)
        ? json_decode($productService->specifications, true)
        : $productService->specifications;
@endphp

@push('styles')
    @include('products_services.partials.catalog-styles')
    <style>
        .ps-detail dt {
            font-weight: 600;
            color: var(--bs-secondary-color, #6c757d);
        }

        .ps-detail dd {
            margin-bottom: .75rem;
        }

        .ps-detail dd:last-of-type {
            margin-bottom: 0;
        }

        .ps-access-table td,
        .ps-access-table th {
            vertical-align: top;
        }

        .ps-user-list {
            columns: 2 14rem;
            column-gap: 1.5rem;
            padding-left: 0;
            list-style: none;
            margin: 0;
        }

        .ps-user-list li {
            break-inside: avoid;
            padding: .125rem 0;
        }
    </style>
@endpush

@section('content')
    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    @endif

    {{-- Encabezado: identidad, estado y acciones --}}
    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap gap-3 align-items-start justify-content-between">
            <div class="me-auto" style="min-width: 0; max-width: 70ch;">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <span class="ps-badge ps-badge--{{ $catalogState }}">{{ $productService->catalogStateLabel() }}</span>
                    <span class="ps-badge ps-badge--{{ $productService->product_type === 'SERVICIO' ? 'SERVICIO' : 'PRODUCTO' }}">
                        {{ $productService->product_type === 'SERVICIO' ? 'Servicio' : 'Producto' }}
                    </span>
                    @if ($isActive)
                        <span class="small ps-ink--ok"><i class="ti ti-circle-check me-1"></i>Disponible para requisiciones</span>
                    @elseif ($catalogState === 'INCOMPLETE')
                        <span class="small ps-ink--warn"><i class="ti ti-alert-triangle me-1"></i>Sin subcuenta activa: nadie puede solicitarlo</span>
                    @else
                        <span class="small ps-ink--bad"><i class="ti ti-circle-x me-1"></i>No disponible para requisiciones</span>
                    @endif
                </div>
                <h5 class="mb-1 text-break">{{ $productService->short_name ?: $productService->technical_description }}</h5>
                <div class="text-muted small">
                    {{ $productService->code }}
                    @if ($productService->sat_product_code)
                        · SAT <span class="ps-num">{{ $productService->sat_product_code }}</span>
                    @endif
                    · {{ $productService->unit_of_measure }}
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('products-services.index') }}" class="btn btn-light">
                    <i class="ti ti-arrow-left me-1"></i>Volver al listado
                </a>

                @if ($productService->status != 'REJECTED')
                    <a href="{{ route('products-services.edit', $productService) }}" class="btn btn-primary">
                        <i class="ti ti-edit me-1"></i>Editar
                    </a>
                @endif

                @if ($canManageStatus)
                    @if ($productService->status === 'PENDING')
                        <form action="{{ route('products-services.approve', $productService) }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-success">
                                <i class="ti ti-check me-1"></i>Aprobar
                            </button>
                        </form>
                        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal"
                            data-bs-target="#rejectModal">
                            <i class="ti ti-x me-1"></i>Rechazar
                        </button>
                    @elseif ($productService->status === 'ACTIVE')
                        <form action="{{ route('products-services.deactivate', $productService) }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-outline-secondary">
                                <i class="ti ti-circle-off me-1"></i>Desactivar
                            </button>
                        </form>
                    @elseif ($productService->status === 'INACTIVE')
                        <form action="{{ route('products-services.reactivate', $productService) }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-success js-reactivate-btn">
                                <i class="ti ti-circle-check me-1"></i>Reactivar
                            </button>
                        </form>
                    @endif
                @endif
            </div>
        </div>

        @if ($productService->rejection_reason)
            <div class="card-body pt-0">
                <div class="alert alert-danger mb-0">
                    <strong><i class="ti ti-alert-triangle me-1"></i>Motivo del rechazo:</strong>
                    {{ $productService->rejection_reason }}
                </div>
            </div>
        @endif
    </div>

    <div class="row">
        {{-- Columna principal --}}
        <div class="col-lg-8">
            {{-- Quién puede comprarlo --}}
            <div class="card mb-3" id="acceso-compra">
                <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="ti ti-users me-1"></i> Quién puede solicitarlo</h5>
                    @if ($buyers->isNotEmpty())
                        <span class="text-muted small ps-num">
                            {{ $buyers->count() }} {{ $buyers->count() === 1 ? 'usuario' : 'usuarios' }}
                            · {{ $profiles->count() }} {{ $profiles->count() === 1 ? 'perfil' : 'perfiles' }}
                        </span>
                    @endif
                </div>
                <div class="card-body">
                    @if ($productSubaccounts->isEmpty())
                        <div class="alert alert-warning mb-0">
                            <strong>Nadie puede solicitar este producto.</strong>
                            No tiene subcuentas contables asignadas, y el acceso se otorga por subcuenta.
                            @if ($productService->status != 'REJECTED')
                                <a href="{{ route('products-services.edit', $productService) }}" class="alert-link">Asignar subcuentas</a>.
                            @endif
                        </div>
                    @elseif ($activeSubaccounts->isEmpty())
                        <div class="alert alert-warning mb-0">
                            <strong>Nadie puede solicitar este producto.</strong>
                            Todas sus subcuentas contables están inactivas.
                        </div>
                    @else
                        <p class="text-muted small mb-3">
                            Un usuario puede solicitarlo si pertenece a un perfil presupuestal que incluye alguna de sus
                            subcuentas (y su departamento está vinculado al perfil), o si tiene la subcuenta asignada directamente.
                        </p>

                        <ul class="nav nav-tabs mb-3" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="tab-buyers" data-bs-toggle="tab"
                                    data-bs-target="#pane-buyers" type="button" role="tab" aria-controls="pane-buyers"
                                    aria-selected="true">
                                    Usuarios <span class="badge bg-light text-dark border ms-1 ps-num">{{ $buyers->count() }}</span>
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tab-profiles" data-bs-toggle="tab"
                                    data-bs-target="#pane-profiles" type="button" role="tab" aria-controls="pane-profiles"
                                    aria-selected="false">
                                    Perfiles presupuestales <span class="badge bg-light text-dark border ms-1 ps-num">{{ $profiles->count() }}</span>
                                </button>
                            </li>
                        </ul>

                        <div class="tab-content">
                            {{-- Usuarios --}}
                            <div class="tab-pane fade show active" id="pane-buyers" role="tabpanel" aria-labelledby="tab-buyers">
                                @if ($buyers->isEmpty())
                                    <div class="text-center text-muted py-4">
                                        <i class="ti ti-user-off fs-2 d-block mb-2"></i>
                                        Ningún usuario activo tiene acceso a este producto.
                                        @if ($blockedCount > 0)
                                            <div class="small mt-1">Revisa la pestaña de perfiles: hay usuarios asignados cuyo departamento no está vinculado.</div>
                                        @endif
                                    </div>
                                @else
                                    @if ($buyers->count() > 8)
                                        <label for="buyer-filter" class="visually-hidden">Buscar usuario</label>
                                        <input type="search" id="buyer-filter" class="form-control form-control-sm mb-2"
                                            placeholder="Buscar por nombre, correo o departamento" autocomplete="off">
                                    @endif
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle mb-0 ps-access-table" id="buyer-table">
                                            <thead class="table-light">
                                                <tr>
                                                    <th scope="col">Usuario</th>
                                                    <th scope="col">Departamento</th>
                                                    <th scope="col">Acceso vía</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($buyers as $entry)
                                                    @php $u = $entry['user']; @endphp
                                                    <tr>
                                                        <td>
                                                            @if ($canSeeUsers)
                                                                <a href="{{ route('users.staff.show', $u->id) }}">{{ $u->name }}</a>
                                                            @else
                                                                {{ $u->name }}
                                                            @endif
                                                            <div class="text-muted small text-break">{{ $u->email }}</div>
                                                        </td>
                                                        <td>{{ $u->department?->name ?? '—' }}</td>
                                                        <td>
                                                            @foreach ($entry['via'] as $via)
                                                                <span class="ps-badge {{ $via === 'Asignación directa' ? 'ps-badge--direct' : 'ps-badge--neutral' }} me-1 mb-1">{{ $via }}</span>
                                                            @endforeach
                                                        </td>
                                                    </tr>
                                                @endforeach
                                                <tr class="d-none js-no-match">
                                                    <td colspan="3" class="text-center text-muted py-3">Ningún usuario coincide con la búsqueda.</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </div>

                            {{-- Perfiles --}}
                            <div class="tab-pane fade" id="pane-profiles" role="tabpanel" aria-labelledby="tab-profiles">
                                @if ($profiles->isEmpty())
                                    <div class="text-center text-muted py-4">
                                        <i class="ti ti-id-badge-off fs-2 d-block mb-2"></i>
                                        Ningún perfil presupuestal activo incluye las subcuentas de este producto.
                                        @if ($access['directUsers']->isNotEmpty())
                                            <div class="small mt-1">El acceso actual proviene solo de asignaciones directas de subcuenta.</div>
                                        @endif
                                    </div>
                                @else
                                    <div class="vstack gap-3">
                                        @foreach ($profiles as $profile)
                                            <section class="border rounded-3 p-3" aria-label="Perfil {{ $profile->name }}">
                                                <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                                                    <div>
                                                        <h6 class="mb-0">{{ $profile->name }}</h6>
                                                        <div class="text-muted small">
                                                            @if ($profile->linked_departments->isEmpty())
                                                                <span class="text-danger">Sin departamento activo vinculado</span>
                                                            @else
                                                                {{ $profile->linked_departments->pluck('name')->join(', ') }}
                                                            @endif
                                                        </div>
                                                    </div>
                                                    <span class="text-muted small ps-num">
                                                        {{ $profile->eligible_users->count() }} con acceso
                                                    </span>
                                                </div>

                                                <div class="small mb-2">
                                                    <span class="text-muted">Lo habilita:</span>
                                                    @foreach ($profile->subaccounts as $sub)
                                                        <span class="badge bg-light text-dark border me-1">
                                                            {{ $sub->account?->name ? $sub->account->name . ' · ' : '' }}{{ $sub->name }}
                                                        </span>
                                                    @endforeach
                                                </div>

                                                @if ($profile->eligible_users->isEmpty())
                                                    <p class="text-muted small mb-0">Sin usuarios con acceso en este perfil.</p>
                                                @else
                                                    <ul class="ps-user-list small">
                                                        @foreach ($profile->eligible_users as $u)
                                                            <li>
                                                                @if ($canSeeUsers)
                                                                    <a href="{{ route('users.staff.show', $u->id) }}">{{ $u->name }}</a>
                                                                @else
                                                                    {{ $u->name }}
                                                                @endif
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                @endif

                                                @if ($profile->blocked_users->isNotEmpty())
                                                    <div class="alert alert-warning small py-2 mb-0 mt-2">
                                                        <i class="ti ti-alert-triangle me-1"></i>
                                                        <strong>{{ $profile->blocked_users->count() }} asignados sin acceso</strong>
                                                        porque su departamento no está vinculado al perfil:
                                                        {{ $profile->blocked_users->map(fn ($u) => $u->name . ' (' . ($u->department?->name ?? 'sin departamento') . ')')->join(', ') }}
                                                    </div>
                                                @endif
                                            </section>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Datos del producto --}}
            <div class="card mb-3">
                <div class="card-header">
                    <h5 class="mb-0"><i class="ti ti-package me-1"></i> Datos del producto</h5>
                </div>
                <div class="card-body">
                    <dl class="row ps-detail mb-0">
                        <dt class="col-sm-4">Descripción técnica</dt>
                        <dd class="col-sm-8">{{ $productService->technical_description }}</dd>

                        @if ($productService->short_name)
                            <dt class="col-sm-4">Nombre corto</dt>
                            <dd class="col-sm-8">{{ $productService->short_name }}</dd>
                        @endif

                        <dt class="col-sm-4">Código SAT</dt>
                        <dd class="col-sm-8">
                            @if ($productService->sat_product_code)
                                <span class="ps-num">{{ $productService->sat_product_code }}</span>
                            @else
                                <span class="text-muted">Sin asignar</span>
                            @endif
                        </dd>

                        @if ($productService->brand || $productService->model)
                            <dt class="col-sm-4">Marca / modelo</dt>
                            <dd class="col-sm-8">{{ $productService->brand ?? '—' }} / {{ $productService->model ?? '—' }}</dd>
                        @endif

                        <dt class="col-sm-4">Unidad de medida</dt>
                        <dd class="col-sm-8">{{ $productService->unit_of_measure }}</dd>

                        @if (!empty($specifications))
                            <dt class="col-sm-4">Especificaciones</dt>
                            <dd class="col-sm-8">
                                <table class="table table-sm table-bordered mb-0">
                                    @foreach ((array) $specifications as $key => $value)
                                        <tr>
                                            <th scope="row" class="fw-semibold text-capitalize w-50">{{ str_replace('_', ' ', $key) }}</th>
                                            <td>{{ is_array($value) ? json_encode($value) : $value }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </dd>
                        @endif

                        @if ($productService->observations)
                            <dt class="col-sm-4">Observaciones</dt>
                            <dd class="col-sm-8">{{ $productService->observations }}</dd>
                        @endif

                        @if ($productService->internal_notes && (auth()->user()->hasRole('buyer') || auth()->user()->hasRole('superadmin')))
                            <dt class="col-sm-4">Notas internas</dt>
                            <dd class="col-sm-8">
                                <div class="alert alert-warning mb-0 py-2">
                                    <i class="ti ti-lock me-1"></i>{{ $productService->internal_notes }}
                                </div>
                            </dd>
                        @endif
                    </dl>
                </div>
            </div>

            {{-- Auditoría --}}
            <div class="card mb-3">
                <div class="card-header">
                    <h5 class="mb-0"><i class="ti ti-history me-1"></i> Auditoría</h5>
                </div>
                <div class="card-body">
                    <dl class="row ps-detail mb-0">
                        <dt class="col-sm-4">Creado por</dt>
                        <dd class="col-sm-8">
                            {{ $productService->creator?->name ?? '—' }}
                            <span class="text-muted small ps-num">{{ $productService->created_at?->format('d/m/Y H:i') }}</span>
                        </dd>

                        @if ($productService->approved_by)
                            <dt class="col-sm-4">Aprobado por</dt>
                            <dd class="col-sm-8">
                                {{ $productService->approver?->name ?? '—' }}
                                <span class="text-muted small ps-num">{{ $productService->approved_at?->format('d/m/Y H:i') }}</span>
                            </dd>
                        @endif

                        @if ($productService->updated_at && $productService->updated_at != $productService->created_at)
                            <dt class="col-sm-4">Última actualización</dt>
                            <dd class="col-sm-8 ps-num">{{ $productService->updated_at?->format('d/m/Y H:i') }}</dd>
                        @endif
                    </dl>
                </div>
            </div>
        </div>

        {{-- Columna lateral --}}
        <div class="col-lg-4">
            {{-- Precio y compra --}}
            <div class="card mb-3">
                <div class="card-header">
                    <h5 class="mb-0"><i class="ti ti-shopping-cart me-1"></i> Precio y compra</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <div class="text-muted small">Precio estimado</div>
                        <div class="fs-4 fw-semibold ps-num">
                            ${{ number_format((float) $productService->estimated_price, 2) }}
                            <span class="fs-6 fw-normal text-muted">{{ $productService->currency_code }}</span>
                        </div>
                    </div>

                    <dl class="ps-detail mb-0">
                        <dt>Proveedor sugerido</dt>
                        <dd>{{ $productService->defaultVendor?->company_name ?? '—' }}</dd>

                        <dt>Tiempo de entrega</dt>
                        <dd class="ps-num">{{ $productService->lead_time_days ? $productService->lead_time_days . ' días' : '—' }}</dd>

                        <dt>Cantidad por solicitud</dt>
                        <dd class="ps-num">
                            @if ($productService->minimum_quantity || $productService->maximum_quantity)
                                Mín. {{ $productService->minimum_quantity ?? '—' }} · Máx. {{ $productService->maximum_quantity ?? '—' }}
                            @else
                                Sin restricción
                            @endif
                        </dd>
                    </dl>
                </div>
            </div>

            {{-- Clasificación presupuestal --}}
            <div class="card mb-3">
                <div class="card-header">
                    <h5 class="mb-0"><i class="ti ti-tags me-1"></i> Clasificación presupuestal</h5>
                </div>
                <div class="card-body">
                    <dl class="ps-detail mb-0">
                        <dt>Subcuentas contables</dt>
                        <dd>
                            @forelse ($productSubaccounts as $sub)
                                <span class="badge {{ $sub->is_active ? 'bg-light text-dark' : 'bg-light text-muted text-decoration-line-through' }} border me-1 mb-1"
                                    @unless ($sub->is_active) title="Subcuenta inactiva" @endunless>
                                    {{ $sub->account?->name ? $sub->account->name . ' · ' : '' }}{{ $sub->name }}
                                </span>
                            @empty
                                <span class="text-danger">Sin asignar</span>
                            @endforelse
                        </dd>

                        <dt>Cuentas</dt>
                        <dd>
                            @forelse ($productService->expenseCategories as $category)
                                <span class="badge bg-light text-dark border me-1 mb-1">[{{ $category->code }}] {{ $category->name }}</span>
                            @empty
                                <span class="text-muted">Sin clasificar</span>
                            @endforelse
                        </dd>

                        <dt>Cédulas presupuestales</dt>
                        <dd>
                            @forelse ($productService->budgetCedulas as $cedula)
                                <span class="badge bg-light text-dark border me-1 mb-1">{{ $cedula->name }}</span>
                            @empty
                                <span class="text-muted">Sin clasificar</span>
                            @endforelse
                        </dd>

                        <dt>Inventariable</dt>
                        <dd>{{ $productService->is_inventoriable ? 'Sí' : 'No' }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal para rechazar --}}
    <div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="{{ route('products-services.reject', $productService) }}" method="POST">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="rejectModalLabel">Rechazar producto/servicio</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="rejection_reason" class="form-label">Motivo del rechazo <span
                                    class="text-danger">*</span></label>
                            <textarea class="form-control" id="rejection_reason" name="rejection_reason" rows="4" required minlength="10"
                                maxlength="500" placeholder="Explica claramente el motivo del rechazo..."></textarea>
                            <div class="form-text">Mínimo 10 caracteres, máximo 500.</div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-danger">Rechazar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(document).on('click', '.js-reactivate-btn', function(e) {
            e.preventDefault();
            const form = $(this).closest('form');

            Swal.fire({
                title: '¿Reactivar producto?',
                text: 'El producto estará disponible para requisiciones nuevamente.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, reactivar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
                customClass: {
                    confirmButton: 'btn btn-success',
                    cancelButton: 'btn btn-light'
                },
                buttonsStyling: false
            }).then((result) => {
                if (result.isConfirmed) form.submit();
            });
        });

        $(document).on('input', '#buyer-filter', function() {
            const term = this.value.trim().toLowerCase();
            const rows = $('#buyer-table tbody tr').not('.js-no-match');
            let visible = 0;

            rows.each(function() {
                const match = !term || this.textContent.toLowerCase().includes(term);
                this.classList.toggle('d-none', !match);
                if (match) visible++;
            });

            $('#buyer-table .js-no-match').toggleClass('d-none', visible > 0);
        });
    </script>
@endpush

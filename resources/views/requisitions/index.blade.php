@extends('layouts.zircos')

@section('title', 'Requisiciones')

@section('page.title', 'Requisiciones')

@section('page.breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ url('/') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Requisiciones</li>
@endsection

@push('styles')
    @include('products_services.partials.catalog-styles')
    @include('partials.list-ui-styles')
    <style>
        #requisitionsTable .rq-folio {
            white-space: nowrap;
            font-weight: 600;
            color: #2b323b;
        }

        #requisitionsTable .rq-title {
            display: block;
            min-width: 18ch;
            max-width: 40ch;
            color: #2b323b;
        }

        #requisitionsTable .rq-next {
            display: block;
            margin-top: .25rem;
            color: #5c6570;
            font-size: .8125rem;
            max-width: 32ch;
        }

        #requisitionsTable .rq-next--blocked {
            color: #9b1c27;
        }

        .ps-chip--mine[aria-pressed="false"] {
            border-color: #b9d6f3;
            background: #f2f8fe;
        }

        @media (max-width: 991.98px) {
            #requisitionsTable .rq-title {
                max-width: none;
                font-weight: 400;
            }

            #requisitionsTable td.ps-col-main {
                display: block;
            }

            #requisitionsTable .rq-next {
                max-width: none;
            }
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

    <div class="card">
        <div class="card-body ps-list">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                <div class="ps-filters" role="group" aria-label="Filtrar requisiciones" id="requisitionFilters">
                    <button type="button" class="ps-chip" data-group="" aria-pressed="true">
                        Todas <span class="ps-count ps-num" data-count-for="">–</span>
                    </button>
                    <button type="button" class="ps-chip ps-chip--attention ps-chip--mine" data-group="MINE" aria-pressed="false">
                        <i class="ti ti-user-check" aria-hidden="true"></i>Mis pendientes
                        <span class="ps-count ps-num" data-count-for="MINE">–</span>
                    </button>
                    @foreach (\App\Support\RequisitionListStatus::GROUPS as $group => $label)
                        <button type="button" class="ps-chip" data-group="{{ $group }}" aria-pressed="false">
                            {{ $label }} <span class="ps-count ps-num" data-count-for="{{ $group }}">–</span>
                        </button>
                    @endforeach
                </div>

                <a href="{{ route('requisitions.create-livewire') }}" class="btn ps-btn-primary">
                    <i class="ti ti-plus me-1"></i>Nueva requisición
                </a>
            </div>

            <p class="small ps-hint mb-3" id="filterHint">
                "Mis pendientes" muestra las requisiciones en las que te toca el siguiente paso.
            </p>

            <div class="alert alert-danger d-none" id="requisitionsError" role="alert">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span>No se pudieron cargar las requisiciones. Revisa tu conexión e inténtalo de nuevo.</span>
                    <button type="button" class="btn btn-sm btn-outline-danger" id="requisitionsRetry">Reintentar</button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle w-100 mb-0 ps-cards" id="requisitionsTable">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-export">Folio</th>
                            <th class="ps-export">Requisición</th>
                            <th class="ps-export">Centro de costo</th>
                            <th class="ps-export">Solicitante</th>
                            <th class="ps-export text-end">Partidas</th>
                            <th class="ps-export">Estado</th>
                            <th class="ps-export">Fecha</th>
                            <th class="text-end"><span class="visually-hidden">Acciones</span></th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    <div id="requisitionsLive" class="visually-hidden" aria-live="polite"></div>
@endsection

@push('scripts')
    <script>
        $(function() {
            const CSRF = document.querySelector('meta[name="csrf-token"]').content;
            let group = '';

            const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[c]));

            const announce = (msg) => {
                const live = document.getElementById('requisitionsLive');
                live.textContent = '';
                setTimeout(() => live.textContent = msg, 50);
            };

            const matches = (ui, key) => !key || (key === 'MINE' ? ui.mine : ui.state.group === key);

            const labelled = (label, def) => Object.assign(def, {
                createdCell: (td) => td.setAttribute('data-label', label)
            });

            const textCol = (label, key, extra = {}) => labelled(label, Object.assign({
                data: 'ui',
                render: (ui, type) => {
                    const value = ui?.[key];
                    if (type !== 'display') return value ?? '';
                    return value ? esc(value) : '<span class="text-muted">—</span>';
                }
            }, extra));

            $.fn.dataTable.ext.search.push((settings, data, index, row) =>
                settings.nTable.id !== 'requisitionsTable' || matches(row.ui, group));

            $.fn.dataTable.Buttons.defaults.dom.button.className = 'btn';

            const icons = {
                edit: 'ti-pencil',
                cancel: 'ti-ban'
            };

            function actionsHtml(ui) {
                const show = ui.actions.find((a) => a.key === 'show');
                const rest = ui.actions.filter((a) => a.key !== 'show').map((a) => {
                    if (a.key === 'cancel') {
                        return `<li><hr class="dropdown-divider"></li>
                            <li><button type="button" class="dropdown-item text-danger js-cancel-btn" data-url="${esc(a.url)}"
                                data-folio="${esc(ui.folio)}"><i class="ti ${icons.cancel} me-2"></i>${esc(a.label)}</button></li>`;
                    }
                    return `<li><a class="dropdown-item" href="${esc(a.url)}"><i class="ti ${icons[a.key] || 'ti-point'} me-2"></i>${esc(a.label)}</a></li>`;
                });

                const menu = rest.length ?
                    `<div class="dropdown">
                        <button type="button" class="btn btn-sm btn-light border" data-bs-toggle="dropdown"
                            data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false"
                            aria-label="Más acciones para ${esc(ui.folio)}"><i class="ti ti-dots"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end">${rest.join('')}</ul>
                    </div>` :
                    '<span class="d-none d-lg-inline-block" style="width:40px" aria-hidden="true"></span>';

                return `<div class="ps-actions">
                    <a class="btn btn-sm btn-light border" href="${esc(show?.url)}"><i class="ti ti-eye"></i>Ver</a>
                    ${menu}
                </div>`;
            }

            const table = $('#requisitionsTable').DataTable({
                processing: true,
                // Sin serverSide: llegan todas las requisiciones visibles para el usuario,
                // así los filtros y las exportaciones incluyen todos los renglones.
                ajax: {
                    url: @json(route('requisitions.datatable')),
                    type: 'GET',
                    error: function() {
                        $('#requisitionsError').removeClass('d-none');
                        $('#requisitionsTable_processing').hide();
                        announce('No se pudieron cargar las requisiciones.');
                    }
                },
                columns: [
                    labelled('Folio', {
                        data: 'ui',
                        render: (ui, type) => type === 'display' ? `<span class="rq-folio ps-num">${esc(ui.folio)}</span>` : ui.folio
                    }),
                    labelled('Requisición', {
                        data: 'ui',
                        className: 'ps-col-main',
                        render: (ui, type) => type === 'display' ? `<span class="rq-title">${esc(ui.title)}</span>` : ui.title
                    }),
                    textCol('Centro de costo', 'cost_center'),
                    textCol('Solicitante', 'requester'),
                    labelled('Partidas', {
                        data: 'ui.items',
                        className: 'text-end ps-num ps-hide-sm'
                    }),
                    labelled('Estado', {
                        data: 'ui',
                        render: (ui, type) => {
                            const s = ui.state;
                            if (type === 'filter') return `${s.label} ${s.next ?? ''}`;
                            if (type === 'export') return s.next ? `${s.label} (${s.next})` : s.label;
                            if (type !== 'display') return s.label;
                            const next = s.next ?
                                `<span class="rq-next ${s.status === 'BLOCKED' ? 'rq-next--blocked' : ''}">${esc(s.next)}</span>` : '';
                            return `<div><span class="ps-badge ps-badge--${esc(s.tone)}">${esc(s.label)}</span>${next}</div>`;
                        }
                    }),
                    labelled('Fecha', {
                        data: 'ui',
                        className: 'ps-num text-nowrap',
                        render: (ui, type) => {
                            if (type === 'sort' || type === 'type') return ui.fecha_ts;
                            if (type === 'filter') return `${ui.fecha} ${ui.fecha_iso}`;
                            return esc(ui.fecha);
                        }
                    }),
                    labelled('', {
                        data: 'ui',
                        orderable: false,
                        searchable: false,
                        className: 'ps-col-actions text-end',
                        render: (ui, type) => type === 'display' ? actionsHtml(ui) : ''
                    })
                ],
                order: [
                    [6, 'desc']
                ],
                autoWidth: false,
                responsive: false,
                pageLength: 25,
                stateSave: true,
                stateDuration: -1,
                stateSaveParams: (settings, data) => {
                    data.rqGroup = group;
                },
                stateLoadParams: (settings, data) => {
                    group = data.rqGroup || '';
                },
                dom: '<"d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"fB>rt<"d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3"lip>',
                buttons: [{
                    extend: 'collection',
                    text: '<i class="ti ti-download me-1"></i>Exportar',
                    className: 'btn-light border btn-sm',
                    buttons: ['excel', 'copy'].map((kind) => ({
                        extend: kind,
                        text: kind === 'excel' ? 'Excel' : 'Copiar',
                        exportOptions: {
                            columns: '.ps-export',
                            orthogonal: 'export'
                        }
                    }))
                }],
                language: {
                    url: @json(asset('assets/vendor/datatables.net/es-MX.json'))
                },
                initComplete: function() {
                    $('#requisitionsTable_filter input')
                        .attr('placeholder', 'Folio, título, solicitante o estado')
                        .attr('aria-label', 'Buscar requisiciones');
                    syncChips();
                },
                drawCallback: function() {
                    $('.dataTables_paginate > .pagination').addClass('pagination-rounded');
                }
            });

            function syncChips() {
                $('#requisitionFilters .ps-chip').each(function() {
                    this.setAttribute('aria-pressed', String(this.dataset.group === group));
                });
            }

            table
                .on('preXhr.dt', () => $('#requisitionsError').addClass('d-none'))
                .on('xhr.dt', (e, settings, json) => {
                    if (!json) return;
                    const counts = {};
                    $('#requisitionFilters [data-count-for]').each(function() {
                        counts[this.dataset.countFor] = 0;
                    });
                    (json.data || []).forEach(({
                        ui
                    }) => Object.keys(counts).forEach((key) => {
                        if (matches(ui, key)) counts[key] += 1;
                    }));
                    $('#requisitionFilters [data-count-for]').each(function() {
                        this.textContent = counts[this.dataset.countFor];
                    });
                });

            $('#requisitionsRetry').on('click', () => table.ajax.reload());

            $('#requisitionFilters').on('click', '.ps-chip', function() {
                group = this.dataset.group;
                syncChips();
                table.draw();
                table.state.save();
                announce(`${table.rows({ search: 'applied' }).count()} requisiciones`);
            });

            // Cancelar: pide motivo y envía el formulario (el servidor redirige con el aviso).
            $(document).on('click', '.js-cancel-btn', function() {
                const folio = this.dataset.folio;
                const url = this.dataset.url;

                Swal.fire({
                    icon: 'warning',
                    titleText: `¿Cancelar la requisición ${folio}?`,
                    html: `
                        <div class="text-start">
                            <p class="mb-2 fw-semibold">Al cancelarla:</p>
                            <ul class="small mb-3 ps-3">
                                <li>Su estado cambia a <strong>Cancelada</strong>.</li>
                                <li>Ya <strong>no se podrá modificar ni reactivar</strong>.</li>
                                <li>El registro se conserva para auditoría.</li>
                            </ul>
                            <label for="cancellation_reason" class="form-label fw-semibold">Motivo de cancelación</label>
                            <textarea id="cancellation_reason" class="form-control" rows="3" maxlength="1000"
                                aria-describedby="cancellation_reason_help"></textarea>
                            <small id="cancellation_reason_help" class="form-text ps-hint">Mínimo 10 caracteres.</small>
                        </div>`,
                    showCancelButton: true,
                    confirmButtonText: 'Sí, cancelar requisición',
                    cancelButtonText: 'No, volver',
                    width: 600,
                    reverseButtons: true,
                    focusCancel: true,
                    customClass: {
                        confirmButton: 'btn btn-danger ms-2',
                        cancelButton: 'btn btn-light border'
                    },
                    buttonsStyling: false,
                    preConfirm: () => {
                        const reason = document.getElementById('cancellation_reason').value.trim();
                        if (reason.length < 10) {
                            Swal.showValidationMessage('Escribe un motivo de al menos 10 caracteres.');
                            return false;
                        }
                        return reason;
                    }
                }).then((result) => {
                    if (!result.isConfirmed) return;

                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = url;
                    [
                        ['_token', CSRF],
                        ['_method', 'PUT'],
                        ['cancellation_reason', result.value]
                    ].forEach(([name, value]) => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = name;
                        input.value = value;
                        form.appendChild(input);
                    });
                    document.body.appendChild(form);
                    form.submit();
                });
            });
        });
    </script>
@endpush

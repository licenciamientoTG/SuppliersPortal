@extends('layouts.zircos')

@section('title', 'Catálogo de productos y servicios')
@section('page.title', 'Catálogo de productos y servicios')
@section('page.breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ url('/') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Catálogo</li>
@endsection

@push('styles')
    @include('products_services.partials.catalog-styles')
    <style>
        .ps-filters {
            display: flex;
            flex-wrap: wrap;
            gap: .5rem;
        }

        .ps-chip {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            min-height: 2.25rem;
            padding: .3rem .8rem;
            border: 1px solid #d3d7dd;
            border-radius: 999px;
            background: #fff;
            color: #343a43;
            font-size: .8125rem;
            font-weight: 500;
            line-height: 1;
            transition: background-color .15s ease-out, border-color .15s ease-out, color .15s ease-out;
        }

        .ps-chip:hover {
            border-color: #9aa3ae;
            background: #f6f7f9;
        }

        .ps-chip:focus-visible {
            outline: 2px solid #188ae2;
            outline-offset: 2px;
        }

        .ps-chip[aria-pressed="true"] {
            background: #2b323b;
            border-color: #2b323b;
            color: #fff;
        }

        .ps-chip .ps-count {
            min-width: 1.5rem;
            padding: .15rem .4rem;
            border-radius: 999px;
            background: rgba(0, 0, 0, .06);
            font-size: .75rem;
            font-weight: 600;
            text-align: center;
        }

        .ps-chip[aria-pressed="true"] .ps-count {
            background: rgba(255, 255, 255, .18);
        }

        .ps-chip--attention .ps-count {
            background: #fdebdc;
            color: #8a3700;
        }

        .ps-chip--attention[aria-pressed="true"] .ps-count {
            background: #fdebdc;
            color: #8a3700;
        }

        #productsTable td {
            vertical-align: middle;
        }

        #productsTable .ps-desc {
            min-width: 22ch;
            max-width: 38ch;
        }

        #productsTable_filter input {
            width: 20rem;
            max-width: 100%;
        }

        #productsTable .ps-reason {
            max-width: 26ch;
            margin-top: .25rem;
            font-size: .75rem;
            color: #5c6570;
        }

        .ps-actions {
            display: flex;
            justify-content: flex-end;
            gap: .375rem;
        }

        .ps-actions .btn {
            min-height: 2rem;
            display: inline-flex;
            align-items: center;
            gap: .25rem;
        }

        .ps-actions .dropdown-item.text-danger {
            color: #b42330 !important;
        }

        .is-loading .dataTables_info {
            visibility: hidden;
        }

        /* Debajo de lg cada producto se muestra como tarjeta. */
        @media (max-width: 991.98px) {
            #productsTable thead {
                display: none;
            }

            #productsTable,
            #productsTable tbody,
            #productsTable tr,
            #productsTable td {
                display: block;
                width: 100% !important;
            }

            #productsTable {
                border: 0;
            }

            #productsTable tbody tr {
                display: flex;
                flex-direction: column;
                gap: .35rem;
                margin-bottom: .75rem;
                padding: .875rem 1rem;
                border: 1px solid #dcdfe4;
                border-radius: 12px;
                background: #fff;
                box-shadow: 0 1px 2px rgba(16, 24, 40, .05);
            }

            #productsTable tbody td {
                display: flex;
                justify-content: space-between;
                gap: 1rem;
                padding: 0;
                border: 0;
                text-align: right;
                background: transparent !important;
                box-shadow: none !important;
            }

            #productsTable tbody td::before {
                content: attr(data-label);
                flex-shrink: 0;
                color: #5c6570;
                font-size: .8125rem;
                text-align: left;
            }

            #productsTable tbody td.ps-col-desc {
                order: -1;
                text-align: left;
                font-weight: 600;
                font-size: .9375rem;
            }

            #productsTable tbody td.ps-col-desc::before,
            #productsTable tbody td.ps-col-actions::before,
            #productsTable tbody td.dataTables_empty::before {
                content: none;
            }

            #productsTable tbody td.ps-col-desc .ps-desc {
                max-width: none;
            }

            #productsTable tbody td.ps-hide-sm {
                display: none;
            }

            #productsTable tbody td.ps-col-actions {
                margin-top: .4rem;
                padding-top: .6rem;
                border-top: 1px solid #eceef1;
            }

            #productsTable tbody td.dataTables_empty {
                justify-content: center;
                text-align: center;
            }

            .ps-actions {
                width: 100%;
            }

            #productsTable_wrapper .dataTables_filter,
            #productsTable_wrapper .dataTables_filter label {
                width: 100%;
                text-align: left;
            }

            #productsTable_filter label {
                display: block;
            }

            #productsTable_filter input {
                display: block;
                width: 100%;
                margin-left: 0 !important;
                margin-top: .25rem;
            }

            .ps-actions .btn {
                min-height: 44px;
            }

            .ps-actions > a.btn {
                flex: 1;
                justify-content: center;
            }

            .ps-actions .dropdown > .btn {
                min-width: 44px;
                justify-content: center;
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

    <div id="catalogError" class="alert alert-danger d-none" role="alert">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span>No se pudo cargar el catálogo. Revisa tu conexión e inténtalo de nuevo.</span>
            <button type="button" class="btn btn-sm btn-outline-danger js-retry">Reintentar</button>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
                <div class="ps-filters" role="group" aria-label="Filtrar por estado">
                    <button type="button" class="ps-chip" data-state="" aria-pressed="true">
                        Todos <span class="ps-count ps-num" data-count-for="">–</span>
                    </button>
                    @php
                        $chipLabels = ['PENDING' => 'Pendientes', 'INCOMPLETE' => 'Incompletos', 'ACTIVE' => 'Activos', 'INACTIVE' => 'Inactivos', 'REJECTED' => 'Rechazados'];
                    @endphp
                    @foreach ($catalogStates as $key => $label)
                        <button type="button"
                            class="ps-chip {{ in_array($key, ['PENDING', 'INCOMPLETE']) ? 'ps-chip--attention' : '' }}"
                            data-state="{{ $key }}" aria-pressed="false">
                            {{ $chipLabels[$key] ?? $label }}
                            <span class="ps-count ps-num" data-count-for="{{ $key }}">–</span>
                        </button>
                    @endforeach
                </div>

                <a href="{{ route('products-services.create') }}" class="btn btn-primary">
                    <i class="ti ti-plus me-1"></i>Nuevo producto/servicio
                </a>
            </div>

            <p id="stateHint" class="small text-muted mb-3 d-none" data-hint-for="INCOMPLETE">
                <i class="ti ti-info-circle me-1"></i>
                Productos activos sin subcuenta contable activa. Nadie puede solicitarlos en una requisición hasta
                que se les asigne una desde <strong>Editar</strong>.
            </p>

            <div class="table-responsive">
                <table id="productsTable" class="table table-hover align-middle w-100 mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-export">Código</th>
                            <th class="ps-export">Descripción</th>
                            <th>Descripción técnica</th>
                            <th class="ps-export">Tipo</th>
                            <th class="ps-export">Cuenta / subcuenta</th>
                            <th class="ps-export">Código SAT</th>
                            <th class="ps-export">Unidad</th>
                            <th class="ps-export text-end">Precio est.</th>
                            <th class="ps-export">Estado</th>
                            <th class="text-end"><span class="visually-hidden">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="catalogLive" class="visually-hidden" aria-live="polite"></div>

    {{-- Modal para rechazar --}}
    <div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="rejectForm" method="POST" novalidate>
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="rejectModalLabel">Rechazar producto/servicio</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <label for="rejection_reason" class="form-label">Motivo del rechazo <span
                                class="text-danger">*</span></label>
                        <textarea class="form-control" id="rejection_reason" name="rejection_reason" rows="4" required minlength="10"
                            maxlength="500" aria-describedby="rejectionHelp rejectionError"
                            placeholder="Explica qué falta o qué hay que corregir para aprobarlo"></textarea>
                        <div id="rejectionError" class="invalid-feedback"></div>
                        <div id="rejectionHelp" class="form-text">Entre 10 y 500 caracteres. Quien lo dio de alta verá este motivo.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-danger js-reject-submit">Rechazar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    {{-- DataTables y sus dependencias se incluyen una vez desde layouts.zircos. --}}
    <script>
        $(function() {
            const BASE_URL = @json(url('products-services'));
            const STATES = @json($catalogStates);
            const PERMS = @json($catalogPermissions);
            const CSRF = document.querySelector('meta[name="csrf-token"]').content;
            const money = new Intl.NumberFormat('es-MX', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
            let currentState = '';

            const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[c]));

            const announce = (msg) => {
                const live = document.getElementById('catalogLive');
                live.textContent = '';
                setTimeout(() => live.textContent = msg, 50);
            };

            const labelled = (label, def) => Object.assign(def, {
                createdCell: (td) => td.setAttribute('data-label', label)
            });

            const stateBadge = (state) => {
                const hint = state === 'INCOMPLETE' ?
                    ' title="Sin subcuenta contable activa: nadie puede solicitarlo"' : '';
                return `<span class="ps-badge ps-badge--${esc(state)}"${hint}>${esc(STATES[state] ?? state)}</span>`;
            };

            // Filtro por estado (chips), aplicado sobre los datos de la fila.
            $.fn.dataTable.ext.search.push(function(settings, data, index, row) {
                if (settings.nTable.id !== 'productsTable') return true;
                return !currentState || row.state === currentState;
            });

            $.fn.dataTable.Buttons.defaults.dom.button.className = 'btn';

            const table = $('#productsTable').DataTable({
                responsive: false,
                processing: true,
                // Sin serverSide: la ajax trae el catálogo completo de una vez, así los
                // filtros y las exportaciones operan sobre todos los renglones.
                dom: '<"d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"fB>rt<"d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3"lip>',
                pageLength: 50,
                order: [
                    [0, 'asc']
                ],
                autoWidth: false,
                stateSave: true,
                stateDuration: -1,
                stateSaveParams: (settings, data) => {
                    data.psState = currentState;
                },
                stateLoadParams: (settings, data) => {
                    currentState = data.psState || '';
                },
                buttons: [{
                    extend: 'collection',
                    text: '<i class="ti ti-download me-1"></i>Exportar',
                    className: 'btn-light border btn-sm',
                    buttons: [{
                            extend: 'excel',
                            text: 'Excel',
                            exportOptions: {
                                columns: '.ps-export',
                                orthogonal: 'export'
                            }
                        },
                        {
                            extend: 'pdf',
                            text: 'PDF',
                            orientation: 'landscape',
                            pageSize: 'A4',
                            exportOptions: {
                                columns: '.ps-export',
                                orthogonal: 'export'
                            }
                        },
                        {
                            extend: 'copy',
                            text: 'Copiar',
                            exportOptions: {
                                columns: '.ps-export',
                                orthogonal: 'export'
                            }
                        }
                    ]
                }],
                ajax: {
                    url: @json(route('products-services.datatable')),
                    type: 'GET',
                    error: function() {
                        $('#catalogError').removeClass('d-none');
                        $('#productsTable_processing').hide();
                        $('#productsTable_wrapper').removeClass('is-loading');
                        announce('No se pudo cargar el catálogo.');
                    }
                },
                columns: [
                    labelled('Código', {
                        data: 'code',
                        className: 'text-nowrap ps-num',
                        render: $.fn.dataTable.render.text()
                    }),
                    labelled('Descripción', {
                        data: 'description',
                        className: 'ps-col-desc',
                        render: (value, type, row) => type === 'display' ?
                            `<div class="ps-desc" title="${esc(row.technical_description)}">${esc(value)}</div>` : value
                    }),
                    {
                        data: 'technical_description',
                        visible: false,
                        searchable: true
                    },
                    labelled('Tipo', {
                        data: 'product_type',
                        render: (value, type) => type === 'display' ?
                            `<span class="ps-badge ps-badge--${esc(value)}">${esc(value === 'SERVICIO' ? 'Servicio' : 'Producto')}</span>` :
                            value
                    }),
                    labelled('Cuenta / subcuenta', {
                        data: 'cuenta_subcuenta',
                        orderable: false,
                        render: (value, type, row) => {
                            const list = value || [];
                            if (type !== 'display') return list.join(type === 'export' ? '; ' : ' ');
                            if (!list.length) {
                                return row.state === 'INCOMPLETE' ?
                                    '<span class="ps-badge ps-badge--INCOMPLETE">Sin subcuenta</span>' :
                                    '<span class="text-muted">—</span>';
                            }
                            return `<span>${list.map(esc).join('<br>')}</span>`;
                        }
                    }),
                    labelled('Código SAT', {
                        data: 'sat_product_code',
                        className: 'ps-hide-sm ps-num',
                        defaultContent: '—',
                        render: (value) => value ? esc(value) : '—'
                    }),
                    labelled('Unidad', {
                        data: 'unit_of_measure',
                        className: 'ps-hide-sm',
                        render: $.fn.dataTable.render.text()
                    }),
                    labelled('Precio est.', {
                        data: 'estimated_price',
                        className: 'text-end text-nowrap ps-num',
                        render: (value, type, row) => {
                            const amount = Number(value) || 0;
                            if (type === 'sort' || type === 'type') return amount;
                            if (amount <= 0) return '—';
                            if (type === 'export') return `${money.format(amount)} ${row.currency_code || ''}`.trim();
                            return `<span>$${money.format(amount)} <span class="text-muted small">${esc(row.currency_code)}</span></span>`;
                        }
                    }),
                    labelled('Estado', {
                        data: 'state',
                        render: (value, type, row) => {
                            if (type === 'export' || type === 'filter') return STATES[value] ?? value;
                            if (type === 'sort') return Object.keys(STATES).indexOf(value);
                            let html = '<div>' + stateBadge(value);
                            if (value === 'REJECTED' && row.rejection_reason) {
                                html += `<div class="ps-reason text-truncate" title="${esc(row.rejection_reason)}">${esc(row.rejection_reason)}</div>`;
                            }
                            return html + '</div>';
                        }
                    }),
                    labelled('', {
                        data: null,
                        orderable: false,
                        searchable: false,
                        className: 'ps-col-actions text-end',
                        render: (value, type, row) => type === 'display' ? actionsHtml(row) : ''
                    })
                ],
                language: {
                    url: @json(asset('assets/vendor/datatables.net/es-MX.json'))
                },
                initComplete: function() {
                    $('#productsTable_filter input')
                        .attr('placeholder', 'Código, descripción o cuenta')
                        .attr('aria-label', 'Buscar en el catálogo');
                    syncChips();
                },
                drawCallback: function() {
                    $('.dataTables_paginate > .pagination').addClass('pagination-rounded');
                }
            });

            function actionsHtml(row) {
                const url = `${BASE_URL}/${row.id}`;
                const code = esc(row.code);
                const item = (action, icon, label, extra = '') =>
                    `<li><button type="button" class="dropdown-item js-ps-action ${extra}" data-action="${action}" data-id="${row.id}" data-code="${code}"><i class="ti ${icon} me-2"></i>${label}</button></li>`;

                const items = [
                    `<li><a class="dropdown-item" href="${url}/edit"><i class="ti ti-pencil me-2"></i>Editar</a></li>`
                ];

                if (PERMS.manageStatus) {
                    if (row.state === 'PENDING') {
                        items.push(item('approve', 'ti-check', 'Aprobar'));
                        items.push(item('reject', 'ti-x', 'Rechazar'));
                    }
                    if (row.state === 'ACTIVE' || row.state === 'INCOMPLETE') {
                        items.push(item('deactivate', 'ti-circle-off', 'Desactivar'));
                    }
                    if (row.state === 'INACTIVE') {
                        items.push(item('reactivate', 'ti-circle-check', 'Reactivar'));
                    }
                }

                if (PERMS.delete) {
                    items.push('<li><hr class="dropdown-divider"></li>');
                    items.push(item('delete', 'ti-trash', 'Eliminar', 'text-danger'));
                }

                return `<div class="ps-actions">
                    <a class="btn btn-sm btn-light border" href="${url}"><i class="ti ti-eye"></i>Ver</a>
                    <div class="dropdown">
                        <button type="button" class="btn btn-sm btn-light border" data-bs-toggle="dropdown"
                            data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false"
                            aria-label="Más acciones para ${code}"><i class="ti ti-dots"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end">${items.join('')}</ul>
                    </div>
                </div>`;
            }

            // ----- Conteos y chips de estado -----
            function updateCounts() {
                const counts = {
                    '': 0
                };
                table.rows().data().each((row) => {
                    counts[''] += 1;
                    counts[row.state] = (counts[row.state] || 0) + 1;
                });
                $('[data-count-for]').each(function() {
                    this.textContent = counts[this.dataset.countFor] || 0;
                });
            }

            function syncChips() {
                $('.ps-chip').each(function() {
                    this.setAttribute('aria-pressed', String(this.dataset.state === currentState));
                });
                $('[data-hint-for]').each(function() {
                    this.classList.toggle('d-none', this.dataset.hintFor !== currentState);
                });
            }

            $('.ps-chip').on('click', function() {
                currentState = this.dataset.state;
                syncChips();
                table.draw();
                table.state.save();
                announce(`${table.rows({ search: 'applied' }).count()} resultados`);
            });

            $('#productsTable')
                .on('preXhr.dt', () => {
                    $('#catalogError').addClass('d-none');
                    $('#productsTable_wrapper').addClass('is-loading');
                })
                .on('xhr.dt', (e, settings, json) => {
                    $('#productsTable_wrapper').removeClass('is-loading');
                    if (json) setTimeout(updateCounts, 0);
                });

            $('.js-retry').on('click', () => table.ajax.reload());

            // ----- Acciones -----
            function send(url, method, data = {}) {
                return $.ajax({
                    url,
                    type: 'POST',
                    dataType: 'json',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': CSRF
                    },
                    data: Object.assign({
                        _method: method
                    }, data)
                });
            }

            function failMessage(xhr) {
                if (xhr.status === 403) return 'No tienes permiso para esta acción.';
                if (xhr.status === 419) return 'Tu sesión expiró. Recarga la página e inténtalo de nuevo.';
                return xhr.responseJSON?.message || 'No se pudo completar la acción.';
            }

            function done(res) {
                table.ajax.reload(null, false);
                toastOk(res.message);
                announce(res.message);
            }

            function fail(xhr) {
                Swal.fire({
                    icon: 'error',
                    title: 'No se pudo completar',
                    text: failMessage(xhr)
                });
            }

            function confirmThen(options, run) {
                Swal.fire(Object.assign({
                    icon: 'question',
                    showCancelButton: true,
                    cancelButtonText: 'Cancelar',
                    reverseButtons: true,
                    focusCancel: true,
                    buttonsStyling: false,
                    customClass: {
                        confirmButton: `btn ${options.danger ? 'btn-danger' : 'btn-primary'}`,
                        cancelButton: 'btn btn-light me-2'
                    }
                }, options)).then((res) => {
                    if (res.isConfirmed) run();
                });
            }

            const actions = {
                approve: (id, code) => confirmThen({
                    title: `¿Aprobar ${code}?`,
                    text: 'Quedará disponible para requisiciones.',
                    confirmButtonText: 'Sí, aprobar'
                }, () => send(`${BASE_URL}/${id}/approve`, 'POST').done(done).fail(fail)),

                reject: (id, code) => {
                    const form = $('#rejectForm');
                    form.attr('action', `${BASE_URL}/${id}/reject`);
                    form[0].reset();
                    $('#rejection_reason').removeClass('is-invalid');
                    $('#rejectModalLabel').text(`Rechazar ${code}`);
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('rejectModal')).show();
                },

                deactivate: (id, code) => confirmThen({
                    title: `¿Desactivar ${code}?`,
                    text: 'Ya no aparecerá en requisiciones nuevas. Puedes reactivarlo después.',
                    icon: 'warning',
                    confirmButtonText: 'Sí, desactivar'
                }, () => send(`${BASE_URL}/${id}/deactivate`, 'POST').done(done).fail(fail)),

                reactivate: (id, code) => confirmThen({
                    title: `¿Reactivar ${code}?`,
                    text: 'Volverá a estar disponible para requisiciones.',
                    confirmButtonText: 'Sí, reactivar'
                }, () => send(`${BASE_URL}/${id}/reactivate`, 'POST').done(done).fail(fail)),

                delete: (id, code) => confirmThen({
                    title: `¿Eliminar ${code}?`,
                    text: 'Esta acción no se puede deshacer.',
                    icon: 'warning',
                    danger: true,
                    confirmButtonText: 'Sí, eliminar'
                }, () => send(`${BASE_URL}/${id}`, 'DELETE').done(done).fail(fail))
            };

            $(document).on('click', '.js-ps-action', function() {
                const {
                    action,
                    id,
                    code
                } = this.dataset;
                actions[action]?.(id, code);
            });

            $('#rejectForm').on('submit', function(e) {
                e.preventDefault();
                const field = $('#rejection_reason');
                const reason = field.val().trim();
                const showError = (msg) => {
                    field.addClass('is-invalid');
                    $('#rejectionError').text(msg);
                    field.trigger('focus');
                };

                if (reason.length < 10) {
                    showError('Escribe al menos 10 caracteres para explicar el rechazo.');
                    return;
                }

                const submit = $('.js-reject-submit').prop('disabled', true);
                send(this.action, 'POST', {
                        rejection_reason: reason
                    })
                    .done((res) => {
                        bootstrap.Modal.getInstance(document.getElementById('rejectModal')).hide();
                        done(res);
                    })
                    .fail((xhr) => {
                        const fieldError = xhr.responseJSON?.errors?.rejection_reason?.[0];
                        fieldError ? showError(fieldError) : fail(xhr);
                    })
                    .always(() => submit.prop('disabled', false));
            });

            $('#rejection_reason').on('input', function() {
                this.classList.remove('is-invalid');
            });
        });

        window.toastOk = window.toastOk || function(msg = 'Operación exitosa') {
            Swal.mixin({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 2500,
                timerProgressBar: true
            }).fire({
                icon: 'success',
                title: msg
            });
        };
    </script>
@endpush

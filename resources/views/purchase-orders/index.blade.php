@extends('layouts.zircos')

@section('title', 'Órdenes de compra')

@section('page.title', 'Órdenes de compra')

@section('page.breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ url('/') }}">Inicio</a></li>
    <li class="breadcrumb-item active">Órdenes de compra</li>
@endsection

@push('styles')
    @include('products_services.partials.catalog-styles')
    @include('partials.list-ui-styles')
    <style>
        .po-tabs .nav-link {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            color: #3f4753;
        }

        .po-tabs .nav-link.active {
            color: #0b4d82;
            font-weight: 600;
        }

        .ps-cards .po-folio {
            white-space: nowrap;
            font-weight: 600;
            color: #2b323b;
        }

        .ps-cards .po-total {
            white-space: nowrap;
            font-weight: 600;
        }

        .ps-cards .po-supplier {
            min-width: 18ch;
        }

        .ps-actions .po-spacer {
            display: inline-block;
            width: 40px;
        }

        @media (max-width: 991.98px) {
            .ps-actions .po-spacer {
                display: none;
            }
        }
    </style>
@endpush

@section('content')
    @php
        $tabs = [
            'regular' => [
                'label' => 'Órdenes regulares',
                'icon' => 'ti-list',
                'count' => $regularCount,
                'groups' => $regularGroups,
                'hint' => 'Generadas desde una requisición: cotización, adjudicación y autorización.',
                'headers' => [
                    ['Folio', 'ps-export'],
                    ['Fecha de emisión', 'ps-export'],
                    ['Proveedor', 'ps-export'],
                    ['Requisición', 'ps-export'],
                    ['Total', 'ps-export text-end'],
                    ['Estado', 'ps-export'],
                ],
            ],
            'direct' => [
                'label' => 'Órdenes directas',
                'icon' => 'ti-bolt',
                'count' => $directCount,
                'groups' => $directGroups,
                'hint' => 'Compra directa a un proveedor, sin cotización competitiva.',
                'headers' => [
                    ['Folio', 'ps-export'],
                    ['Fecha de solicitud', 'ps-export'],
                    ['Proveedor', 'ps-export'],
                    ['Solicitante', 'ps-export'],
                    ['Centro de costo', 'ps-export'],
                    ['Total', 'ps-export text-end'],
                    ['Estado', 'ps-export'],
                ],
            ],
        ];
    @endphp

    <div class="card">
        <div class="card-body ps-list">
            <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
                <ul class="nav nav-tabs nav-bordered po-tabs flex-grow-1" id="orderTabs" role="tablist">
                    @foreach ($tabs as $key => $tab)
                        <li class="nav-item" role="presentation">
                            <button class="nav-link {{ $loop->first ? 'active' : '' }}" id="{{ $key }}-tab"
                                data-bs-toggle="tab" data-bs-target="#{{ $key }}" data-hash="{{ $key === 'direct' ? 'directas' : 'regulares' }}"
                                type="button" role="tab" aria-controls="{{ $key }}"
                                aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                                <i class="ti {{ $tab['icon'] }}"></i>{{ $tab['label'] }}
                                <span class="ps-count ps-num">{{ $tab['count'] }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>

                <a href="{{ route('direct-purchase-orders.create') }}" class="btn btn-sm ps-btn-primary">
                    <i class="ti ti-plus me-1"></i>Nueva orden directa
                </a>
            </div>

            <div class="tab-content" id="orderTabsContent">
                @foreach ($tabs as $key => $tab)
                    <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="{{ $key }}"
                        role="tabpanel" aria-labelledby="{{ $key }}-tab">
                        <p class="small ps-hint mb-3">{{ $tab['hint'] }}</p>

                        <div class="alert alert-danger d-none js-load-error" role="alert">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span>No se pudieron cargar las órdenes. Revisa tu conexión e inténtalo de nuevo.</span>
                                <button type="button" class="btn btn-sm btn-outline-danger js-retry">Reintentar</button>
                            </div>
                        </div>

                        <div class="ps-filters mb-3" role="group" aria-label="Filtrar por estado"
                            data-filters-for="{{ $key }}-orders-table">
                            <button type="button" class="ps-chip" data-group="" aria-pressed="true">
                                Todas <span class="ps-count ps-num" data-count-for="">–</span>
                            </button>
                            @foreach ($tab['groups'] as $group => $label)
                                <button type="button"
                                    class="ps-chip {{ in_array($group, ['AUTHORIZE', 'RETURNED', 'RECEIVE']) ? 'ps-chip--attention' : '' }}"
                                    data-group="{{ $group }}" aria-pressed="false">
                                    {{ $label }} <span class="ps-count ps-num" data-count-for="{{ $group }}">–</span>
                                </button>
                            @endforeach
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle w-100 mb-0 ps-cards" id="{{ $key }}-orders-table">
                                <thead class="table-light">
                                    <tr>
                                        @foreach ($tab['headers'] as [$header, $class])
                                            <th class="{{ $class }}">{{ $header }}</th>
                                        @endforeach
                                        <th class="text-end"><span class="visually-hidden">Acciones</span></th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div id="ordersLive" class="visually-hidden" aria-live="polite"></div>
@endsection

@push('scripts')
    <script>
        $(document).ready(function() {
            const CSRF = document.querySelector('meta[name="csrf-token"]').content;
            const filters = {
                'regular-orders-table': '',
                'direct-orders-table': ''
            };

            const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[c]));

            const announce = (msg) => {
                const live = document.getElementById('ordersLive');
                live.textContent = '';
                setTimeout(() => live.textContent = msg, 50);
            };

            const labelled = (label, def) => Object.assign(def, {
                createdCell: (td) => td.setAttribute('data-label', label)
            });

            // Columna de texto plano tomada de row.ui[key].
            const textCol = (label, key, extra = {}) => labelled(label, Object.assign({
                data: 'ui',
                render: (ui, type) => {
                    const value = ui?.[key];
                    if (type !== 'display') return value ?? '';
                    return value ? esc(value) : '<span class="text-muted">—</span>';
                }
            }, extra));

            $.fn.dataTable.ext.search.push(function(settings, data, index, row) {
                const group = filters[settings.nTable.id];
                return !group || row.ui?.state?.group === group;
            });

            $.fn.dataTable.Buttons.defaults.dom.button.className = 'btn';

            function actionsHtml(ui, isDirect) {
                const show = ui.actions.find((a) => a.key === 'show');
                const icons = {
                    pdf: 'ti-file-type-pdf',
                    receive: 'ti-package-import',
                    edit: 'ti-edit',
                    reactivate: 'ti-refresh'
                };
                const rest = ui.actions.filter((a) => a.key !== 'show').map((a) => {
                    if (a.method === 'POST') {
                        return `<li><button type="button" class="dropdown-item js-po-reactivate" data-url="${esc(a.url)}"
                            data-folio="${esc(ui.folio)}" data-direct="${isDirect ? 1 : 0}"><i class="ti ${icons[a.key] || 'ti-point'} me-2"></i>${esc(a.label)}</button></li>`;
                    }
                    const blank = a.blank ? ' target="_blank" rel="noopener"' : '';
                    return `<li><a class="dropdown-item" href="${esc(a.url)}"${blank}><i class="ti ${icons[a.key] || 'ti-point'} me-2"></i>${esc(a.label)}</a></li>`;
                });

                const menu = rest.length ?
                    `<div class="dropdown">
                        <button type="button" class="btn btn-sm btn-light border" data-bs-toggle="dropdown"
                            data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false"
                            aria-label="Más acciones para ${esc(ui.folio)}"><i class="ti ti-dots"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end">${rest.join('')}</ul>
                    </div>` :
                    '<span class="po-spacer" aria-hidden="true"></span>';

                return `<div class="ps-actions">
                    <a class="btn btn-sm btn-light border" href="${esc(show?.url)}"><i class="ti ti-eye"></i>Ver</a>
                    ${menu}
                </div>`;
            }

            function columnsFor(isDirect) {
                const cols = [
                    labelled('Folio', {
                        data: 'ui',
                        className: 'ps-col-main',
                        render: (ui, type) => type === 'display' ?
                            `<span class="po-folio ps-num">${esc(ui.folio)}</span>` : ui.folio
                    }),
                    labelled(isDirect ? 'Fecha de solicitud' : 'Fecha de emisión', {
                        data: 'ui',
                        className: 'ps-num text-nowrap',
                        render: (ui, type) => (type === 'sort' || type === 'type') ? ui.fecha_ts : esc(ui.fecha)
                    }),
                    textCol('Proveedor', 'proveedor', {
                        className: 'po-supplier'
                    })
                ];

                if (isDirect) {
                    cols.push(textCol('Solicitante', 'solicitante'));
                    cols.push(textCol('Centro de costo', 'centro_costo', {
                        className: 'ps-hide-sm'
                    }));
                } else {
                    cols.push(textCol('Requisición', 'requisicion', {
                        className: 'ps-num text-nowrap'
                    }));
                }

                cols.push(labelled('Total', {
                    data: 'ui',
                    className: 'text-end ps-num',
                    render: (ui, type) => {
                        if (type === 'sort' || type === 'type') return ui.total_value;
                        if (type === 'export') return `${ui.total} ${ui.currency}`;
                        return `<span class="po-total">${esc(ui.total)} <span class="text-muted small fw-normal">${esc(ui.currency)}</span></span>`;
                    }
                }));

                cols.push(labelled('Estado', {
                    data: 'ui',
                    render: (ui, type) => {
                        const s = ui.state;
                        if (type === 'display') return `<span class="ps-badge ps-badge--${esc(s.tone)}">${esc(s.label)}</span>`;
                        return s.label;
                    }
                }));

                cols.push(labelled('', {
                    data: 'ui',
                    orderable: false,
                    searchable: false,
                    className: 'ps-col-actions text-end',
                    render: (ui, type) => type === 'display' ? actionsHtml(ui, isDirect) : ''
                }));

                return cols;
            }

            function initTable(tableId, url, isDirect) {
                const $table = $('#' + tableId);
                const $pane = $table.closest('.tab-pane');
                const $filters = $(`[data-filters-for="${tableId}"]`);

                const syncChips = () => $filters.find('.ps-chip').each(function() {
                    this.setAttribute('aria-pressed', String(this.dataset.group === filters[tableId]));
                });

                const exportOptions = {
                    columns: '.ps-export',
                    orthogonal: 'export'
                };

                const table = $table.DataTable({
                    processing: true,
                    // Sin serverSide: la ajax trae todas las órdenes de una vez, para que
                    // filtros y exportaciones incluyan todos los renglones.
                    ajax: {
                        url,
                        type: 'GET',
                        error: function() {
                            $pane.find('.js-load-error').removeClass('d-none');
                            $(`#${tableId}_processing`).hide();
                            $(`#${tableId}_wrapper`).removeClass('is-loading');
                            announce('No se pudieron cargar las órdenes.');
                        }
                    },
                    columns: columnsFor(isDirect),
                    order: [
                        [1, 'desc']
                    ],
                    autoWidth: false,
                    responsive: false,
                    pageLength: 25,
                    stateSave: true,
                    stateDuration: -1,
                    stateSaveParams: (settings, data) => {
                        data.poGroup = filters[tableId];
                    },
                    stateLoadParams: (settings, data) => {
                        filters[tableId] = data.poGroup || '';
                    },
                    dom: '<"d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"fB>rt<"d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3"lip>',
                    buttons: [{
                        extend: 'collection',
                        text: '<i class="ti ti-download me-1"></i>Exportar',
                        className: 'btn-light border btn-sm',
                        buttons: [{
                                extend: 'excel',
                                text: 'Excel',
                                exportOptions
                            },
                            {
                                extend: 'copy',
                                text: 'Copiar',
                                exportOptions
                            }
                        ]
                    }],
                    language: {
                        url: @json(asset('assets/vendor/datatables.net/es-MX.json'))
                    },
                    initComplete: function() {
                        $(`#${tableId}_filter input`)
                            .attr('placeholder', isDirect ? 'Folio, proveedor o solicitante' : 'Folio, proveedor o requisición')
                            .attr('aria-label', 'Buscar órdenes');
                        syncChips();
                    },
                    drawCallback: function() {
                        $('.dataTables_paginate > .pagination').addClass('pagination-rounded');
                    }
                });

                $table
                    .on('preXhr.dt', () => {
                        $pane.find('.js-load-error').addClass('d-none');
                        $(`#${tableId}_wrapper`).addClass('is-loading');
                    })
                    .on('xhr.dt', (e, settings, json) => {
                        $(`#${tableId}_wrapper`).removeClass('is-loading');
                        if (!json) return;
                        setTimeout(() => {
                            const counts = {
                                '': 0
                            };
                            table.rows().data().each((row) => {
                                counts[''] += 1;
                                const group = row.ui?.state?.group;
                                counts[group] = (counts[group] || 0) + 1;
                            });
                            $filters.find('[data-count-for]').each(function() {
                                this.textContent = counts[this.dataset.countFor] || 0;
                            });
                        }, 0);
                    });

                $filters.on('click', '.ps-chip', function() {
                    filters[tableId] = this.dataset.group;
                    syncChips();
                    table.draw();
                    table.state.save();
                    announce(`${table.rows({ search: 'applied' }).count()} órdenes`);
                });

                $pane.find('.js-retry').on('click', () => table.ajax.reload());

                return table;
            }

            const regularTable = initTable('regular-orders-table', @json(route('purchase-orders.datatable.regular')), false);
            let directTable = null; // Se inicializa cuando se abre su pestaña

            $('#direct-tab').on('shown.bs.tab', function() {
                if (directTable === null) {
                    directTable = initTable('direct-orders-table', @json(route('purchase-orders.datatable.direct')), true);
                }
            });

            // Recordar la pestaña en la URL, para volver a ella desde el detalle.
            $('#orderTabs [data-bs-toggle="tab"]').on('shown.bs.tab', function() {
                history.replaceState(null, '', '#' + this.dataset.hash);
                $.fn.dataTable.tables({
                    visible: true,
                    api: true
                }).columns.adjust();
            });

            if (location.hash === '#directas') {
                bootstrap.Tab.getOrCreateInstance(document.getElementById('direct-tab')).show();
            }

            // Confirmación antes de reactivar una OC/OCD cerrada por inactividad
            $(document).on('click', '.js-po-reactivate', function() {
                const url = this.dataset.url;
                const folio = this.dataset.folio || 'sin folio';
                const isDirect = this.dataset.direct === '1';
                const tipo = isDirect ? 'Orden de Compra Directa' : 'Orden de Compra';
                const nuevoEstado = isDirect ?
                    'Regresará al estado <strong>Pendiente de autorización</strong>.' :
                    'Regresará al estado <strong>Emitida</strong>, con nueva fecha de emisión.';
                const aviso = isDirect ?
                    'Después de reactivarla deberás <strong>asignar un aprobador</strong> para continuar el flujo.' :
                    'La orden volverá a estar vigente para continuar con la entrega y recepción.';

                Swal.fire({
                    icon: 'question',
                    title: '¿Reactivar esta orden?',
                    html: `
                        <div class="text-start">
                            <p class="mb-2">
                                Estás por reactivar la <strong>${tipo}</strong>
                                <span class="badge bg-dark fs-6 ms-1">${esc(folio)}</span>,
                                que fue <strong>cerrada por inactividad</strong>.
                            </p>
                            <p class="mb-1 fw-semibold">Al confirmar ocurrirá lo siguiente:</p>
                            <ul class="mb-3 ps-3">
                                <li>${nuevoEstado}</li>
                                <li>Se <strong>volverá a comprometer su presupuesto</strong> en el centro de costo.</li>
                                <li>Se <strong>reiniciará el plazo de inactividad</strong>.</li>
                            </ul>
                            <div class="alert alert-warning mb-0 py-2">
                                <i class="ti ti-alert-triangle me-1"></i>${aviso}
                            </div>
                        </div>`,
                    showCancelButton: true,
                    confirmButtonText: '<i class="ti ti-refresh me-1"></i>Sí, reactivar',
                    cancelButtonText: 'Cancelar',
                    reverseButtons: true,
                    focusCancel: true,
                    width: 600,
                    customClass: {
                        confirmButton: 'btn btn-dark ms-2',
                        cancelButton: 'btn btn-light'
                    },
                    buttonsStyling: false
                }).then(function(result) {
                    if (!result.isConfirmed) return;

                    Swal.fire({
                        title: 'Reactivando orden...',
                        text: 'Por favor espera un momento.',
                        allowOutsideClick: false,
                        allowEscapeKey: false,
                        didOpen: () => Swal.showLoading()
                    });

                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = url;
                    form.innerHTML = `<input type="hidden" name="_token" value="${esc(CSRF)}">`;
                    document.body.appendChild(form);
                    form.submit();
                });
            });
        });
    </script>
@endpush

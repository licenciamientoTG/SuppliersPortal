@extends('layouts.zircos')

@section('title', 'Empresas')

@section('page.title', 'Empresas')

@section('page.breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ url('/') }}">Inicio</a></li>
    <li class="breadcrumb-item">Catálogos</li>
    <li class="breadcrumb-item active">Empresas</li>
@endsection

@push('styles')
    @include('products_services.partials.catalog-styles')
    @include('partials.list-ui-styles')
    <style>
        .modal-dialog-scrollable .modal-body {
            max-height: calc(100vh - 200px);
            overflow-y: auto;
        }

        #companiesTable .co-name {
            font-weight: 600;
            color: #2b323b;
        }

        #companiesTable .co-legal {
            color: #5c6570;
            font-size: .8125rem;
            font-weight: 400;
        }

        #companiesTable .co-code {
            color: #3f4753;
            font-weight: 600;
        }

        #companiesTable .co-address {
            display: block;
            margin-top: .25rem;
            color: #5c6570;
            font-size: .8125rem;
            max-width: 42ch;
        }

        #companiesTable .co-empty {
            color: #6b7480;
        }

        .co-advanced summary {
            cursor: pointer;
            color: #2b323b;
        }

        @media (max-width: 991.98px) {
            #companiesTable .co-address {
                max-width: none;
            }
        }
    </style>
@endpush

@section('content')
    <div class="card">
        <div class="card-body ps-list">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                <div class="ps-filters" role="group" aria-label="Filtrar empresas" id="companyFilters">
                    <button type="button" class="ps-chip" data-filter="" aria-pressed="true">
                        Todas <span class="ps-count ps-num" data-count-for="">{{ $companyCount }}</span>
                    </button>
                    <button type="button" class="ps-chip" data-filter="ACTIVE" aria-pressed="false">
                        Activas <span class="ps-count ps-num" data-count-for="ACTIVE">–</span>
                    </button>
                    <button type="button" class="ps-chip" data-filter="INACTIVE" aria-pressed="false">
                        Inactivas <span class="ps-count ps-num" data-count-for="INACTIVE">–</span>
                    </button>
                    <button type="button" class="ps-chip ps-chip--attention" data-filter="INCOMPLETE" aria-pressed="false">
                        Datos fiscales incompletos <span class="ps-count ps-num" data-count-for="INCOMPLETE">–</span>
                    </button>
                </div>

                <button type="button" class="btn ps-btn-primary js-company-create" data-url="{{ route('companies.create') }}">
                    <i class="ti ti-plus me-1"></i>Nueva empresa
                </button>
            </div>

            <p class="small ps-hint mb-3">
                La razón social, el RFC, el régimen y el domicilio aparecen en el membrete de las órdenes de compra.
            </p>

            <div class="alert alert-danger d-none" id="companiesError" role="alert">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span>No se pudieron cargar las empresas. Revisa tu conexión e inténtalo de nuevo.</span>
                    <button type="button" class="btn btn-sm btn-outline-danger" id="companiesRetry">Reintentar</button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle w-100 mb-0 ps-cards" id="companiesTable">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-export">Empresa</th>
                            <th class="ps-export">RFC</th>
                            <th class="ps-export">Régimen fiscal</th>
                            <th class="ps-export">Datos fiscales</th>
                            <th class="ps-export">Estado</th>
                            <th class="ps-export">Razón social</th>
                            <th class="ps-export">Domicilio fiscal</th>
                            <th class="text-end"><span class="visually-hidden">Acciones</span></th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    <div id="companiesLive" class="visually-hidden" aria-live="polite"></div>

    {{-- Modal de alta/edición: el formulario llega por AJAX (companies.partials.form) --}}
    <div class="modal fade" id="companyModal" tabindex="-1" aria-labelledby="companyModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content" id="companyModalContent"></div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                    'Accept': 'application/json'
                }
            });

            let filter = '';

            const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[c]));

            const announce = (msg) => {
                const live = document.getElementById('companiesLive');
                live.textContent = '';
                setTimeout(() => live.textContent = msg, 50);
            };

            const toast = (icon, title) => Swal.mixin({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 2500,
                timerProgressBar: true
            }).fire({
                icon,
                title
            });

            const showError = (message) => Swal.fire({
                icon: 'error',
                title: 'No se pudo completar',
                text: message,
                confirmButtonText: 'Entendido',
                customClass: {
                    confirmButton: 'btn ps-btn-primary'
                },
                buttonsStyling: false
            });

            const serverMessage = (xhr, fallback) => xhr.responseJSON?.message || fallback;

            const matches = (ui, key) => {
                if (key === 'ACTIVE') return ui.active;
                if (key === 'INACTIVE') return !ui.active;
                if (key === 'INCOMPLETE') return ui.missing.length > 0;
                return true;
            };

            const labelled = (label, def) => Object.assign(def, {
                createdCell: (td) => td.setAttribute('data-label', label)
            });

            const empty = '<span class="co-empty">Sin capturar</span>';

            $.fn.dataTable.ext.search.push((settings, data, index, row) =>
                settings.nTable.id !== 'companiesTable' || matches(row.ui, filter));

            $.fn.dataTable.Buttons.defaults.dom.button.className = 'btn';

            const fiscalText = (ui) => [
                ui.legal_name || ui.name,
                ui.rfc ? `RFC: ${ui.rfc}` : null,
                ui.tax_regime ? `Régimen: ${ui.tax_regime}` : null,
                ui.address ? `Domicilio: ${ui.address}` : null
            ].filter(Boolean).join('\n');

            function actionsHtml(ui, rowId) {
                const items = [
                    `<li><button type="button" class="dropdown-item js-company-copy" data-id="${rowId}"><i class="ti ti-copy me-2"></i>Copiar datos fiscales</button></li>`,
                    `<li><button type="button" class="dropdown-item js-company-toggle" data-id="${rowId}">
                        <i class="ti ${ui.active ? 'ti-player-pause' : 'ti-player-play'} me-2"></i>${ui.active ? 'Desactivar' : 'Reactivar'}</button></li>`
                ];

                if (!ui.in_use) {
                    items.push('<li><hr class="dropdown-divider"></li>');
                    items.push(`<li><button type="button" class="dropdown-item text-danger js-company-delete" data-id="${rowId}"><i class="ti ti-trash me-2"></i>Eliminar</button></li>`);
                }

                return `<div class="ps-actions">
                    <a class="btn btn-sm btn-light border js-company-edit" href="${esc(ui.edit_url)}"><i class="ti ti-pencil"></i>Editar</a>
                    <div class="dropdown">
                        <button type="button" class="btn btn-sm btn-light border" data-bs-toggle="dropdown"
                            data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false"
                            aria-label="Más acciones para ${esc(ui.name)}"><i class="ti ti-dots"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end">${items.join('')}</ul>
                    </div>
                </div>`;
            }

            const table = $('#companiesTable').DataTable({
                processing: true,
                ajax: {
                    url: @json(route('companies.datatable')),
                    type: 'GET',
                    error: function() {
                        $('#companiesError').removeClass('d-none');
                        $('#companiesTable_processing').hide();
                        announce('No se pudieron cargar las empresas.');
                    }
                },
                columns: [
                    labelled('Empresa', {
                        data: 'ui',
                        className: 'ps-col-main',
                        render: (ui, type) => {
                            if (type === 'sort' || type === 'type') return ui.name;
                            if (type === 'filter') return [ui.code, ui.name, ui.legal_name].join(' ');
                            if (type === 'export') return `${ui.code} · ${ui.name}`;
                            const legal = ui.legal_name && ui.legal_name !== ui.name ? ` · ${esc(ui.legal_name)}` : '';
                            return `<div><div class="co-name">${esc(ui.name)}</div>
                                <div class="co-legal"><span class="co-code ps-num">${esc(ui.code)}</span>${legal}</div></div>`;
                        }
                    }),
                    labelled('RFC', {
                        data: 'ui',
                        className: 'ps-num text-nowrap',
                        render: (ui, type) => type === 'display' ? (ui.rfc ? esc(ui.rfc) : empty) : (ui.rfc || '')
                    }),
                    labelled('Régimen fiscal', {
                        data: 'ui',
                        className: 'ps-hide-sm',
                        render: (ui, type) => type === 'display' ? (ui.tax_regime ? esc(ui.tax_regime) : empty) : (ui.tax_regime || '')
                    }),
                    labelled('Datos fiscales', {
                        data: 'ui',
                        className: 'co-fiscal',
                        render: (ui, type) => {
                            const label = ui.missing.length ? `Falta ${ui.missing.join(', ')}` : 'Completos';
                            if (type === 'sort' || type === 'type') return ui.missing.length;
                            if (type !== 'display') return label;
                            const badge = `<span class="ps-badge ps-badge--${ui.missing.length ? 'orange' : 'green'}">${esc(label)}</span>`;
                            return ui.address ? `<div>${badge}<span class="co-address">${esc(ui.address)}</span></div>` : badge;
                        }
                    }),
                    labelled('Estado', {
                        data: 'ui',
                        render: (ui, type) => {
                            const label = ui.active ? 'Activa' : 'Inactiva';
                            return type === 'display' ? `<span class="ps-badge ps-badge--${ui.active ? 'green' : 'gray'}">${label}</span>` : label;
                        }
                    }),
                    // Solo para exportar: en pantalla ya van dentro de Empresa y Datos fiscales.
                    {
                        data: 'ui.legal_name',
                        visible: false,
                        defaultContent: ''
                    },
                    {
                        data: 'ui.address',
                        visible: false,
                        defaultContent: ''
                    },
                    labelled('', {
                        data: 'ui',
                        orderable: false,
                        searchable: false,
                        className: 'ps-col-actions text-end',
                        render: (ui, type, row) => type === 'display' ? actionsHtml(ui, row.id) : ''
                    })
                ],
                order: [
                    [0, 'asc']
                ],
                autoWidth: false,
                responsive: false,
                pageLength: 25,
                stateSave: true,
                stateDuration: -1,
                stateSaveParams: (settings, data) => {
                    data.coFilter = filter;
                },
                stateLoadParams: (settings, data) => {
                    filter = data.coFilter || '';
                },
                dom: '<"d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"fB>rt<"d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3"lip>',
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
                    }, {
                        extend: 'copy',
                        text: 'Copiar',
                        exportOptions: {
                            columns: '.ps-export',
                            orthogonal: 'export'
                        }
                    }]
                }],
                language: {
                    url: @json(asset('assets/vendor/datatables.net/es-MX.json'))
                },
                initComplete: function() {
                    $('#companiesTable_filter input')
                        .attr('placeholder', 'Código, nombre, razón social o RFC')
                        .attr('aria-label', 'Buscar empresas');
                    syncChips();
                },
                drawCallback: function() {
                    $('.dataTables_paginate > .pagination').addClass('pagination-rounded');
                }
            });

            function syncChips() {
                $('#companyFilters .ps-chip').each(function() {
                    this.setAttribute('aria-pressed', String(this.dataset.filter === filter));
                });
            }

            table
                .on('preXhr.dt', () => $('#companiesError').addClass('d-none'))
                .on('xhr.dt', (e, settings, json) => {
                    if (!json) return;
                    const counts = {
                        '': 0,
                        ACTIVE: 0,
                        INACTIVE: 0,
                        INCOMPLETE: 0
                    };
                    (json.data || []).forEach(({
                        ui
                    }) => Object.keys(counts).forEach((key) => {
                        if (matches(ui, key)) counts[key] += 1;
                    }));
                    $('#companyFilters [data-count-for]').each(function() {
                        this.textContent = counts[this.dataset.countFor];
                    });
                });

            $('#companiesRetry').on('click', () => table.ajax.reload());

            $('#companyFilters').on('click', '.ps-chip', function() {
                filter = this.dataset.filter;
                syncChips();
                table.draw();
                table.state.save();
                announce(`${table.rows({ search: 'applied' }).count()} empresas`);
            });

            const rowUi = (id) => table.rows().data().toArray().find((row) => String(row.id) === String(id))?.ui;

            // ---- Alta / edición en modal ----
            const modalEl = document.getElementById('companyModal');

            function openCompanyModal(url) {
                $('#companyModalContent').html(
                    '<div class="p-5 text-center text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Cargando…</div>'
                );
                bootstrap.Modal.getOrCreateInstance(modalEl).show();

                $.get(url)
                    .done((html) => {
                        $('#companyModalContent').html(html);
                        $('#companyModalContent .modal-title').attr('id', 'companyModalTitle');
                    })
                    .fail(() => $('#companyModalContent').html(
                        `<div class="modal-body p-4">
                            <p class="text-danger mb-3">No se pudo cargar el formulario.</p>
                            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cerrar</button>
                        </div>`));
            }

            $('.js-company-create').on('click', function() {
                openCompanyModal(this.dataset.url);
            });

            $(document).on('click', '.js-company-edit', function(e) {
                e.preventDefault();
                openCompanyModal(this.getAttribute('href'));
            });

            $(document).on('submit', '#companyForm', function(e) {
                e.preventDefault();
                const $form = $(this);
                const $submit = $form.find('button[type="submit"]');

                $submit.prop('disabled', true);
                $form.find('.is-invalid').removeClass('is-invalid');
                $form.find('.invalid-feedback.js-field-error').remove();
                $('#formErrors').addClass('d-none').empty();

                $.ajax({
                        url: $form.attr('action'),
                        type: 'POST',
                        data: $form.serialize()
                    })
                    .done(() => {
                        bootstrap.Modal.getInstance(modalEl)?.hide();
                        table.ajax.reload(null, false);
                        toast('success', 'Empresa guardada');
                    })
                    .fail((xhr) => {
                        $submit.prop('disabled', false);

                        if (xhr.status !== 422) {
                            $('#formErrors').html(
                                `<div class="alert alert-danger">${esc(serverMessage(xhr, 'No se pudo guardar. Inténtalo de nuevo.'))}</div>`
                            ).removeClass('d-none');
                            return;
                        }

                        const errors = xhr.responseJSON?.errors || {};
                        let firstField = null;

                        Object.entries(errors).forEach(([field, messages]) => {
                            const $field = $form.find(`[name="${field}"]`).not('[type="hidden"]').first();
                            if (!$field.length) return;
                            $field.addClass('is-invalid')
                                .after(`<div class="invalid-feedback js-field-error">${esc(messages[0])}</div>`);
                            firstField ??= $field;
                        });

                        // Un campo plegado en "Configuración técnica" debe quedar a la vista.
                        firstField?.closest('details').attr('open', true);
                        $('#formErrors').html(
                            '<div class="alert alert-danger py-2 mb-3">Revisa los campos marcados.</div>'
                        ).removeClass('d-none');
                        firstField?.trigger('focus');
                    });
            });

            $(modalEl).on('hidden.bs.modal', () => $('#companyModalContent').empty());

            // ---- Acciones del menú ----
            $(document).on('click', '.js-company-copy', async function() {
                const ui = rowUi(this.dataset.id);
                if (!ui) return;
                try {
                    await navigator.clipboard.writeText(fiscalText(ui));
                    toast('success', 'Datos fiscales copiados');
                } catch {
                    showError('El navegador no permitió copiar. Selecciona los datos manualmente.');
                }
            });

            $(document).on('click', '.js-company-toggle', function() {
                const ui = rowUi(this.dataset.id);
                if (!ui) return;

                Swal.fire({
                    icon: 'question',
                    titleText: ui.active ? `¿Desactivar ${ui.name}?` : `¿Reactivar ${ui.name}?`,
                    text: ui.active ?
                        'Dejará de ofrecerse en requisiciones y órdenes nuevas. Lo ya registrado no cambia.' :
                        'Volverá a ofrecerse en requisiciones y órdenes nuevas.',
                    showCancelButton: true,
                    confirmButtonText: ui.active ? 'Sí, desactivar' : 'Sí, reactivar',
                    cancelButtonText: 'Cancelar',
                    reverseButtons: true,
                    focusCancel: ui.active,
                    customClass: {
                        confirmButton: 'btn ps-btn-primary ms-2',
                        cancelButton: 'btn btn-light border'
                    },
                    buttonsStyling: false
                }).then((result) => {
                    if (!result.isConfirmed) return;
                    $.ajax({
                            url: ui.toggle_url,
                            type: 'POST',
                            data: {
                                _method: 'PATCH'
                            }
                        })
                        .done((res) => {
                            table.ajax.reload(null, false);
                            toast('success', res.message);
                            announce(res.message);
                        })
                        .fail((xhr) => showError(serverMessage(xhr, 'No se pudo cambiar el estado.')));
                });
            });

            $(document).on('click', '.js-company-delete', function() {
                const ui = rowUi(this.dataset.id);
                if (!ui) return;

                Swal.fire({
                    icon: 'warning',
                    titleText: `¿Eliminar ${ui.name}?`,
                    text: 'No tiene centros de costo, usuarios ni movimientos registrados. Esta acción no se puede deshacer.',
                    showCancelButton: true,
                    confirmButtonText: 'Sí, eliminar',
                    cancelButtonText: 'Cancelar',
                    reverseButtons: true,
                    focusCancel: true,
                    customClass: {
                        confirmButton: 'btn btn-danger ms-2',
                        cancelButton: 'btn btn-light border'
                    },
                    buttonsStyling: false
                }).then((result) => {
                    if (!result.isConfirmed) return;
                    $.ajax({
                            url: ui.delete_url,
                            type: 'POST',
                            data: {
                                _method: 'DELETE'
                            }
                        })
                        .done((res) => {
                            table.ajax.reload(null, false);
                            toast('success', res.message);
                            announce(res.message);
                        })
                        .fail((xhr) => {
                            // Si entre tanto alguien la empezó a usar, el servidor lo explica.
                            table.ajax.reload(null, false);
                            showError(serverMessage(xhr, 'No se pudo eliminar la empresa.'));
                        });
                });
            });
        });
    </script>
@endpush

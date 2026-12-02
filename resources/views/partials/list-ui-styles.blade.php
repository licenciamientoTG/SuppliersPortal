{{-- Listados con DataTables: filtros por estado, menú de acciones y tarjetas en celular.
     Uso: clase "ps-list" en el contenedor, "ps-cards" en la tabla, y en las celdas
     data-label + ps-col-main (título de la tarjeta), ps-col-actions, ps-hide-sm. --}}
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

    .ps-count {
        display: inline-block;
        min-width: 1.5rem;
        padding: .15rem .4rem;
        border-radius: 999px;
        background: rgba(0, 0, 0, .06);
        color: inherit;
        font-size: .75rem;
        font-weight: 600;
        line-height: 1.2;
        text-align: center;
    }

    .ps-chip[aria-pressed="true"] .ps-count {
        background: rgba(255, 255, 255, .18);
    }

    .ps-chip--attention .ps-count,
    .ps-chip--attention[aria-pressed="true"] .ps-count {
        background: #fdebdc;
        color: #8a3700;
    }

    .ps-list .ps-cards td {
        vertical-align: middle;
    }

    /* Las flechas de orden de DataTables van a la derecha: que no tapen el título. */
    .ps-list table.dataTable.ps-cards thead th.text-end.sorting,
    .ps-list table.dataTable.ps-cards thead th.text-end.sorting_asc,
    .ps-list table.dataTable.ps-cards thead th.text-end.sorting_desc {
        padding-right: 1.75rem;
    }

    .ps-list div.dataTables_wrapper div.dataTables_filter input {
        width: 20rem;
        max-width: 100%;
    }

    /* Azul principal con texto blanco a 4.9:1 (el btn-primary del tema queda en 3.6:1). */
    .ps-btn-primary {
        background: #1570c4;
        border-color: #1570c4;
        color: #fff;
    }

    .ps-btn-primary:hover,
    .ps-btn-primary:focus-visible {
        background: #0f5ea8;
        border-color: #0f5ea8;
        color: #fff;
    }

    .ps-hint {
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

    /* Debajo de lg cada fila se muestra como tarjeta. */
    @media (max-width: 991.98px) {
        .ps-cards thead {
            display: none;
        }

        .ps-cards,
        .ps-cards tbody,
        .ps-cards tr,
        .ps-cards td {
            display: block;
            width: 100% !important;
        }

        .ps-cards {
            border: 0;
        }

        .ps-cards tbody tr {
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

        .ps-cards tbody td {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            padding: 0;
            border: 0;
            text-align: right;
            background: transparent !important;
            box-shadow: none !important;
        }

        .ps-cards tbody td::before {
            content: attr(data-label);
            flex-shrink: 0;
            color: #5c6570;
            font-size: .8125rem;
            text-align: left;
        }

        .ps-cards tbody td.ps-col-main {
            order: -1;
            text-align: left;
            font-weight: 600;
            font-size: .9375rem;
        }

        .ps-cards tbody td.ps-col-main::before,
        .ps-cards tbody td.ps-col-actions::before,
        .ps-cards tbody td.dataTables_empty::before {
            content: none;
        }

        .ps-cards tbody td.ps-hide-sm {
            display: none;
        }

        .ps-cards tbody td.ps-col-actions {
            margin-top: .4rem;
            padding-top: .6rem;
            border-top: 1px solid #eceef1;
        }

        .ps-cards tbody td.dataTables_empty {
            justify-content: center;
            text-align: center;
        }

        .ps-list div.dataTables_wrapper div.dataTables_filter,
        .ps-list div.dataTables_wrapper div.dataTables_filter label {
            display: block;
            width: 100%;
            text-align: left;
        }

        .ps-list div.dataTables_wrapper div.dataTables_filter input {
            display: block;
            width: 100%;
            margin-left: 0 !important;
            margin-top: .25rem;
        }

        .ps-actions {
            width: 100%;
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

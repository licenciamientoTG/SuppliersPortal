{{-- Etiquetas del catálogo. Los colores del tema (texto blanco sobre bg-success/info,
     o *-emphasis sobre *-subtle) no llegan a 4.5:1; estos pares sí. --}}
<style>
    .ps-badge {
        display: inline-flex;
        align-items: center;
        gap: .25rem;
        padding: .25em .55em;
        border-radius: .375rem;
        font-size: .75rem;
        font-weight: 600;
        line-height: 1.2;
        white-space: nowrap;
        border: 1px solid transparent;
    }

    .ps-badge--PENDING { background: #fff4d6; color: #6b4a00; border-color: #f3dc9b; }
    .ps-badge--INCOMPLETE { background: #fdebdc; color: #8a3700; border-color: #f4c7a3; }
    .ps-badge--ACTIVE { background: #e2f6ec; color: #11613b; border-color: #b4e3ca; }
    .ps-badge--INACTIVE { background: #eceef1; color: #3f4753; border-color: #d3d7dd; }
    .ps-badge--REJECTED { background: #fde8ea; color: #9b1c27; border-color: #f4bcc1; }
    .ps-badge--PRODUCTO { background: #e1eefb; color: #0b4d82; border-color: #b9d6f3; }
    .ps-badge--SERVICIO { background: #def3f8; color: #0b5367; border-color: #b0dfeb; }
    .ps-badge--neutral { background: #f3f4f6; color: #343a43; border-color: #dcdfe4; }
    .ps-badge--direct { background: #fff4d6; color: #6b4a00; border-color: #f3dc9b; }

    /* Tonos genéricos (estados de OC/OCD, ver App\Support\PurchaseOrderListStatus). */
    .ps-badge--amber { background: #fff4d6; color: #6b4a00; border-color: #f3dc9b; }
    .ps-badge--orange { background: #fdebdc; color: #8a3700; border-color: #f4c7a3; }
    .ps-badge--blue { background: #e1eefb; color: #0b4d82; border-color: #b9d6f3; }
    .ps-badge--green { background: #e2f6ec; color: #11613b; border-color: #b4e3ca; }
    .ps-badge--gray { background: #eceef1; color: #3f4753; border-color: #d3d7dd; }
    .ps-badge--red { background: #fde8ea; color: #9b1c27; border-color: #f4bcc1; }

    .ps-ink--ok { color: #11613b; }
    .ps-ink--warn { color: #8a3700; }
    .ps-ink--bad { color: #9b1c27; }

    .ps-num {
        font-variant-numeric: tabular-nums;
    }
</style>

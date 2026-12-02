<?php

namespace App\Support;

use App\Enum\RequisitionStatus;

/**
 * Presentación de estados en el listado de requisiciones.
 *
 * Agrupa los estados por etapa del flujo (los filtros que usa la gente) y
 * dice cuál es el siguiente paso y quién lo da.
 */
class RequisitionListStatus
{
    /** Grupos de filtro, en el orden en que se muestran. */
    public const GROUPS = [
        'DRAFT' => 'Borradores',
        'VALIDATE' => 'Por validar',
        'QUOTE' => 'En cotización',
        'APPROVE' => 'En aprobación',
        'DONE' => 'Completadas',
        'CLOSED' => 'Rechazadas o canceladas',
    ];

    /** estado => [etiqueta, tono, grupo, siguiente paso] */
    private const STATUSES = [
        'DRAFT' => ['Borrador', 'gray', 'DRAFT', 'El solicitante debe enviarla a Compras'],
        'PENDING' => ['Pendiente de validación', 'amber', 'VALIDATE', 'Compras la valida'],
        'PAUSED' => ['Pausada', 'amber', 'VALIDATE', 'Espera el alta de un producto en el catálogo'],
        'REJECTED' => ['Rechazada', 'red', 'CLOSED', 'El solicitante puede corregirla y reenviarla'],
        'IN_QUOTATION' => ['En cotización', 'blue', 'QUOTE', 'Compras está cotizando'],
        'QUOTED' => ['Cotizada', 'blue', 'QUOTE', 'Compras decide la adjudicación'],
        'IN_APPROVAL' => ['En aprobación', 'amber', 'APPROVE', 'Falta la autorización de la adjudicación'],
        'PENDING_BUDGET_ADJUSTMENT' => ['Ajuste presupuestal', 'orange', 'APPROVE', 'Falta ajustar el presupuesto'],
        'APPROVED' => ['Aprobada', 'blue', 'APPROVE', 'Compras genera la orden de compra'],
        'COMPLETED' => ['Completada', 'green', 'DONE', null],
        'CANCELLED' => ['Cancelada', 'gray', 'CLOSED', null],
    ];

    /** Estados en los que Compras tiene el siguiente paso. */
    public const BUYER_TURN = ['PENDING', 'IN_QUOTATION', 'QUOTED', 'APPROVED'];

    /** Estados en los que el solicitante tiene el siguiente paso. */
    public const REQUESTER_TURN = ['DRAFT', 'REJECTED'];

    /**
     * @return array{status: string, label: string, tone: string, group: string, next: ?string}
     */
    public static function for(RequisitionStatus|string|null $status, int $blocked = 0, int $submitted = 0): array
    {
        $value = $status instanceof RequisitionStatus ? $status->value : (string) $status;
        [$label, $tone, $group, $next] = self::STATUSES[$value] ?? [$value ?: 'Desconocido', 'gray', 'CLOSED', null];

        // Una cotización bloqueada sigue en su etapa, pero se marca y se explica.
        if ($blocked > 0) {
            return [
                'status' => 'BLOCKED',
                'label' => 'Bloqueada',
                'tone' => 'red',
                'group' => $group,
                'next' => $blocked.' de '.$submitted.' '.($submitted === 1 ? 'cotización bloqueada' : 'cotizaciones bloqueadas').': Compras debe revisarlas',
            ];
        }

        return ['status' => $value, 'label' => $label, 'tone' => $tone, 'group' => $group, 'next' => $next];
    }
}

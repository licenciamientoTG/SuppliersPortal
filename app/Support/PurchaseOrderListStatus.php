<?php

namespace App\Support;

/**
 * Presentación de estados en el listado de órdenes de compra (OC y OCD).
 *
 * Unifica etiquetas y colores entre ambos tipos y agrupa los estados en
 * los filtros que usa la gente: qué falta autorizar, qué falta recibir, etc.
 */
class PurchaseOrderListStatus
{
    /** Grupos de filtro, en el orden en que se muestran. */
    public const GROUPS = [
        'AUTHORIZE' => 'Por autorizar',
        'RETURNED' => 'Devueltas',
        'RECEIVE' => 'Por recibir',
        'DONE' => 'Recibidas',
        'CLOSED' => 'Cerradas',
    ];

    /** estado => [etiqueta, tono, grupo] */
    private const STATUSES = [
        'DRAFT' => ['Borrador', 'amber', 'AUTHORIZE'],
        'OPEN' => ['Abierta', 'amber', 'AUTHORIZE'],
        'PENDING_APPROVAL' => ['Pendiente de autorización', 'amber', 'AUTHORIZE'],
        'APPROVED' => ['Aprobada', 'blue', 'AUTHORIZE'],
        'RETURNED' => ['Devuelta para corrección', 'orange', 'RETURNED'],
        'ISSUED' => ['Emitida', 'blue', 'RECEIVE'],
        'PARTIALLY_RECEIVED' => ['Recibida parcialmente', 'blue', 'RECEIVE'],
        'DELIVERED_PENDING_RECEPTION' => ['Entregada, falta capturar', 'orange', 'RECEIVE'],
        'RECEIVED' => ['Recibida completa', 'green', 'DONE'],
        'PAID' => ['Pagada', 'green', 'DONE'],
        'REJECTED' => ['Rechazada', 'red', 'CLOSED'],
        'CANCELLED' => ['Cancelada', 'gray', 'CLOSED'],
        'CLOSED_BY_INACTIVITY' => ['Cerrada por inactividad', 'gray', 'CLOSED'],
    ];

    /** @return array{status: string, label: string, tone: string, group: string} */
    public static function for(?string $status): array
    {
        [$label, $tone, $group] = self::STATUSES[$status] ?? [$status ?: 'Desconocido', 'gray', 'CLOSED'];

        return ['status' => (string) $status, 'label' => $label, 'tone' => $tone, 'group' => $group];
    }

    /** Grupos que aplican a cada tipo de orden (las OC regulares no se devuelven). */
    public static function groupsFor(bool $direct): array
    {
        return $direct ? self::GROUPS : array_diff_key(self::GROUPS, ['RETURNED' => true]);
    }
}

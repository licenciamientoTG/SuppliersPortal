<?php

namespace App\Policies;

use App\Models\ProductService;
use App\Models\User;

/**
 * Permisos del catálogo de productos/servicios.
 *
 * Entrar al módulo (module.access:products_services) basta para consultar,
 * crear y editar. Cambiar el estado (aprobar, rechazar, desactivar,
 * reactivar) y eliminar quedan reservados al Administrador del Catálogo.
 */
class ProductServicePolicy
{
    public function manageStatus(User $user, ?ProductService $productService = null): bool
    {
        return $user->hasAnyRole(['catalog_admin', 'superadmin'])
            || $user->can('productos.administrar');
    }

    public function delete(User $user, ?ProductService $productService = null): bool
    {
        return $this->manageStatus($user)
            || $user->can('productos.eliminar');
    }
}

<?php

namespace App\Services;

use App\Models\BudgetProfile;
use App\Models\ProductService;
use App\Models\Subaccount;
use App\Models\User;
use Illuminate\Support\Collection;

class BudgetAccessService
{
    public function subaccountIdsFor(?User $user): Collection
    {
        if (! $user) {
            return collect();
        }

        $ids = collect();

        if ($user->department_id) {
            $ids = $ids->merge(
                Subaccount::query()
                    ->active()
                    ->whereHas('budgetProfiles', function ($query) use ($user) {
                        $query
                            ->active()
                            ->where(function ($q) use ($user) {
                                $q->whereHas('department', fn ($dq) => $dq->whereKey($user->department_id)->where('is_active', true))
                                    ->orWhereHas('departments', fn ($dq) => $dq->whereKey($user->department_id)->where('is_active', true));
                            })
                            ->whereHas('users', fn ($userQuery) => $userQuery->whereKey($user->id));
                    })
                    ->pluck('subaccounts.id')
            );
        }

        $ids = $ids->merge(
            $user->subaccounts()
                ->active()
                ->pluck('subaccounts.id')
        );

        return $ids
            ->filter()
            ->unique()
            ->values();
    }

    /**
     * Inverso de subaccountIdsFor(): quién puede comprar un producto/servicio.
     *
     * Un usuario tiene acceso si (a) pertenece a un perfil presupuestal activo
     * que incluye alguna subcuenta activa del producto y su departamento está
     * vinculado a ese perfil, o (b) tiene la subcuenta asignada directamente.
     *
     * @return array{
     *     subaccounts: Collection,
     *     profiles: Collection,
     *     directUsers: Collection,
     *     buyers: Collection
     * }
     */
    public function buyersForProduct(ProductService $product): array
    {
        $subaccounts = $product->subaccounts()->with('account:id,code,name')->get();
        $activeIds = $subaccounts->where('is_active', true)->pluck('id');

        if ($activeIds->isEmpty()) {
            return [
                'subaccounts' => $subaccounts,
                'profiles' => collect(),
                'directUsers' => collect(),
                'buyers' => collect(),
            ];
        }

        $userColumns = ['users.id', 'users.name', 'users.email', 'users.department_id', 'users.is_active'];

        $profiles = BudgetProfile::query()
            ->active()
            ->whereHas('subaccounts', fn ($q) => $q->whereIn('subaccounts.id', $activeIds))
            ->with([
                'department:id,name,is_active',
                'departments:id,name,is_active',
                'subaccounts' => fn ($q) => $q->whereIn('subaccounts.id', $activeIds)->with('account:id,code,name'),
                'users' => fn ($q) => $q->select($userColumns)->with('department:id,name')->orderBy('users.name'),
            ])
            ->orderBy('name')
            ->get()
            ->map(function (BudgetProfile $profile) {
                $departments = collect([$profile->department])
                    ->merge($profile->departments)
                    ->filter(fn ($d) => $d && $d->is_active)
                    ->unique('id')
                    ->values();
                $departmentIds = $departments->pluck('id');

                [$eligible, $blocked] = $profile->users
                    ->where('is_active', true)
                    ->partition(fn (User $u) => $u->department_id && $departmentIds->contains($u->department_id));

                $profile->setAttribute('linked_departments', $departments);
                $profile->setAttribute('eligible_users', $eligible->values());
                $profile->setAttribute('blocked_users', $blocked->values());

                return $profile;
            });

        $directUsers = User::query()
            ->where('is_active', true)
            ->whereHas('subaccounts', fn ($q) => $q->whereIn('subaccounts.id', $activeIds))
            ->with([
                'department:id,name',
                'subaccounts' => fn ($q) => $q->whereIn('subaccounts.id', $activeIds)->with('account:id,code,name'),
            ])
            ->orderBy('name')
            ->get($userColumns);

        $buyers = collect();

        foreach ($profiles as $profile) {
            foreach ($profile->eligible_users as $user) {
                $entry = $buyers->get($user->id, ['user' => $user, 'via' => collect()]);
                $entry['via']->push($profile->name);
                $buyers->put($user->id, $entry);
            }
        }

        foreach ($directUsers as $user) {
            $entry = $buyers->get($user->id, ['user' => $user, 'via' => collect()]);
            $entry['via']->push('Asignación directa');
            $buyers->put($user->id, $entry);
        }

        return [
            'subaccounts' => $subaccounts,
            'profiles' => $profiles,
            'directUsers' => $directUsers,
            'buyers' => $buyers->sortBy(fn ($e) => mb_strtolower($e['user']->name))->values(),
        ];
    }

    public function userCanUseProduct(User $user, int $productServiceId): bool
    {
        $subaccountIds = $this->subaccountIdsFor($user);

        if ($subaccountIds->isEmpty()) {
            return false;
        }

        return \App\Models\ProductService::query()
            ->whereKey($productServiceId)
            ->whereHas('subaccounts', fn ($query) => $query->whereIn('subaccounts.id', $subaccountIds))
            ->exists();
    }
}

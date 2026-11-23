<?php

namespace App\Policies;

use App\Models\Unit;
use App\Models\User;

class UnitPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['admin', 'hc', 'manager', 'employee', 'executive']);
    }

    public function view(User $user, Unit $unit): bool
    {
        return match ($user->role) {
            'admin' => true,
            'hc' => true,
            'executive' => true,
            'employee' => true,
            'manager' => $user->hasUnitAccess($unit->id),
            default => false,
        };
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Unit $unit): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Unit $unit): bool
    {
        return $user->isAdmin();
    }
}

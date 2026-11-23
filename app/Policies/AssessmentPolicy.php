<?php

namespace App\Policies;

use App\Models\Assessment;
use App\Models\User;

class AssessmentPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['admin', 'hc', 'manager', 'executive']);
    }

    public function view(User $user, Assessment $assessment): bool
    {
        return match ($user->role) {
            'admin', 'hc' => true,
            'executive' => true,
            'manager' => $user->hasUnitAccess($assessment->employee->unit_id),
            'employee' => $user->employee_id === $assessment->employee_id,
            default => false,
        };
    }

    public function create(User $user): bool
    {
        return in_array($user->role, ['admin', 'hc']);
    }

    public function update(User $user, Assessment $assessment): bool
    {
        return match ($user->role) {
            'admin', 'hc' => true,
            'manager' => $user->hasUnitAccess($assessment->employee->unit_id),
            default => false,
        };
    }

    public function delete(User $user, Assessment $assessment): bool
    {
        return in_array($user->role, ['admin', 'hc']);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'employee_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function unitAccess(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'user_unit_access');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isHC(): bool
    {
        return $this->role === 'hc';
    }

    public function isManager(): bool
    {
        return $this->role === 'manager';
    }

    public function isEmployee(): bool
    {
        return $this->role === 'employee';
    }

    public function isExecutive(): bool
    {
        return $this->role === 'executive';
    }

    public function canEditAllUnits(): bool
    {
        return in_array($this->role, ['admin', 'hc']);
    }

    public function hasUnitAccess(int $unitId): bool
    {
        if ($this->canEditAllUnits() || $this->isExecutive()) {
            return true;
        }
        if ($this->isManager()) {
            return $this->unitAccess()->where('unit_id', $unitId)->exists();
        }
        if ($this->isEmployee() && $this->employee) {
            return $this->employee->unit_id === $unitId;
        }

        return false;
    }
}

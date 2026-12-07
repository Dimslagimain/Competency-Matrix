<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    use HasFactory;

    protected $fillable = [
        'nik',
        'name',
        'job_role',
        'fleet_type',
        'unit_id',
        'manager_name',
        'whatsapp',
        'current_license',
        'target_license',
        'assessment_date',
        'career_interest',
        'remarks',
        'section_notes',
        'status',
        'manager_summary',
        'verified_at',
        'verified_by',
    ];

    protected $casts = [
        'manager_summary' => 'array',
        'section_notes' => 'array',
        'verified_at' => 'datetime',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(Assessment::class);
    }

    public function user(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}

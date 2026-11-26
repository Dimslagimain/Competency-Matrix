<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Assessment extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'employee_id', 'skill_id', 'fleet_type', 'current_level', 'target_level',
        'is_exempt', 'note', 'updated_by', 'updated_at',
    ];

    protected $casts = [
        'current_level' => 'integer',
        'target_level' => 'integer',
        'is_exempt' => 'boolean',
        'updated_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function history(): HasMany
    {
        return $this->hasMany(AssessmentHistory::class);
    }

    /**
     * Determine if this cell is excluded from scoring.
     */
    public function isExcluded(): bool
    {
        return (bool) $this->is_exempt;
    }
}

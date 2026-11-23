<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Snapshot extends Model
{
    use HasFactory;

    protected $fillable = [
        'unit_id', 'snapshot_date', 'current_score', 'target_score',
        'employee_count', 'skill_count', 'payload',
    ];

    protected $casts = [
        'snapshot_date' => 'date',
        'current_score' => 'float',
        'target_score' => 'float',
        'employee_count' => 'integer',
        'skill_count' => 'integer',
        'payload' => 'array',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}

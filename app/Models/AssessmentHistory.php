<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentHistory extends Model
{
    use HasFactory;

    protected $table = 'assessment_history';

    public $timestamps = false;

    protected $fillable = [
        'assessment_id', 'old_current', 'new_current', 'old_target',
        'new_target', 'changed_by', 'changed_at', 'reason',
    ];

    protected $casts = [
        'old_current' => 'integer',
        'new_current' => 'integer',
        'old_target' => 'integer',
        'new_target' => 'integer',
        'changed_at' => 'datetime',
    ];

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}

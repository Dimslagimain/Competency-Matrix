<?php

namespace App\Observers;

use App\Models\Assessment;
use App\Models\AssessmentHistory;
use Illuminate\Support\Facades\Auth;

class AssessmentObserver
{
    public function updated(Assessment $assessment): void
    {
        $oldCurrent = $assessment->getOriginal('current_level');
        $oldTarget = $assessment->getOriginal('target_level');
        $newCurrent = $assessment->current_level;
        $newTarget = $assessment->target_level;

        // Only log if level actually changed
        if ($oldCurrent === $newCurrent && $oldTarget === $newTarget) {
            return;
        }

        AssessmentHistory::create([
            'assessment_id' => $assessment->id,
            'old_current' => $oldCurrent,
            'new_current' => $newCurrent,
            'old_target' => $oldTarget,
            'new_target' => $newTarget,
            'changed_by' => Auth::id() ?: $assessment->updated_by,
            'changed_at' => now(),
            'reason' => request('reason') ?: 'Update asesmen',
        ]);
    }
}

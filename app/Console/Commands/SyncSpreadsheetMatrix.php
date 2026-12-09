<?php

namespace App\Console\Commands;

use App\Models\Assessment;
use App\Models\AssessmentHistory;
use App\Models\Skill;
use App\Services\GoogleFormSyncService;
use App\Support\AppSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncSpreadsheetMatrix extends Command
{
    protected $signature = 'matrix:sync-sheet {--reset : Clear existing skills and assessments before syncing} {--url= : Optional Google Sheet CSV URL}';

    protected $description = 'Synchronize skills, employee profiles, and competency assessments from the Google Sheet CSV';

    public function handle(GoogleFormSyncService $syncService): int
    {
        if ($this->option('reset')) {
            $this->info('Clearing old assessment histories, assessments, and skills...');
            DB::transaction(function () {
                AssessmentHistory::query()->delete();
                Assessment::query()->delete();
                Skill::query()->delete();
            });
        }

        $url = trim((string) ($this->option('url') ?: AppSettings::googleSheetUrl()));
        if ($url === '') {
            $this->error('Link CSV Google Spreadsheet belum diatur di pengaturan. Gunakan opsi --url atau atur melalui halaman Pengaturan.');

            return self::FAILURE;
        }

        $this->info("Syncing from: {$url}");

        $result = $syncService->sync($url);

        if (! ($result['success'] ?? false)) {
            $this->error($result['message'] ?? 'Sync failed.');

            return self::FAILURE;
        }

        $this->info($result['message']);
        $this->line('Mapped skills: ' . ($result['mapped_skills_count'] ?? 0));
        $this->line('Matched employees: ' . ($result['matched_count'] ?? 0));
        $this->line('Skipped employees: ' . ($result['skipped_count'] ?? 0));
        $this->line('Updated assessments: ' . ($result['updated_assessments_count'] ?? 0));

        return self::SUCCESS;
    }
}

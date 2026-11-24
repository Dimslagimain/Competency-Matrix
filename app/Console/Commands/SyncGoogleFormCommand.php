<?php

namespace App\Console\Commands;

use App\Services\GoogleFormSyncService;
use Illuminate\Console\Command;

class SyncGoogleFormCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'gform:sync {url? : URL Google Sheet respon form}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronkan nilai kompetensi pegawai dari Google Form (Sheet) berdasarkan Nopeg/NIK';

    /**
     * Execute the console command.
     */
    public function handle(GoogleFormSyncService $service): int
    {
        $url = $this->argument('url');

        $this->info('Memulai sinkronisasi kompetensi dari Google Form...');
        if ($url) {
            $this->line("Target URL: {$url}");
        } else {
            $this->line('Menggunakan default Google Sheet URL.');
        }

        $result = $service->sync($url, 'Artisan CLI');

        if (! $result['success']) {
            $this->error($result['message']);

            return self::FAILURE;
        }

        $this->info($result['message']);
        $this->line('');
        $this->line('--- RINGKASAN SINKRONISASI ---');
        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Total Baris Data', $result['total_rows']],
                ['Pegawai Cocok & Diperbarui', $result['matched_count']],
                ['Pegawai Dilewati (Tidak Terdaftar)', $result['skipped_count']],
                ['Total Nilai Skill Diperbarui', $result['updated_assessments_count']],
                ['Skill Terpetakan Dari Sheet', $result['mapped_skills_count']],
                ['Header Skill Tidak Dikenali', $result['unmapped_skills_count']],
            ]
        );

        if (! empty($result['skipped_employees'])) {
            $this->warn('Daftar Pegawai yang Dilewati (Nopeg Tidak Ada di Database):');
            $this->table(
                ['Nopeg / NIK', 'Nama di Sheet', 'Alasan'],
                array_map(fn ($s) => [$s['nik'], $s['name'], $s['reason']], $result['skipped_employees'])
            );
        }

        if (! empty($result['matched_employees'])) {
            $this->info('Daftar Pegawai yang Berhasil Diperbarui:');
            $this->table(
                ['Nopeg / NIK', 'Nama Pegawai', 'Skill Diperbarui'],
                array_map(fn ($m) => [$m['nik'], $m['name'], $m['updated_skills']], $result['matched_employees'])
            );
        }

        return self::SUCCESS;
    }
}

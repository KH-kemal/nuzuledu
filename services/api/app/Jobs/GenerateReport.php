<?php

namespace App\Jobs;

use App\Attendance;
use App\Models\User;
use App\Services\ReportData;
use App\Services\Worker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class GenerateReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 55;

    public bool $failOnTimeout = true;

    public function __construct(public int $reportId) {}

    public function handle(ReportData $source): void
    {
        $query = DB::table('report_jobs')->where('id', $this->reportId);
        if (! (clone $query)->where('status', 'queued')->update(['status' => 'processing', 'updated_at' => now()])) {
            return;
        }
        $job = $query->first();
        if (! User::whereKey($job->owner_id)->where('role', 'admin')->where('active', true)->exists()) {
            throw new \RuntimeException('Pemilik tidak aktif.');
        }
        Attendance::sync();
        $rows = $source->rows($job->kind, json_decode($job->filters, true));
        $file = Worker::call('sheets', ['format' => $job->format, 'rows' => $rows], 20);
        if (! $file) {
            throw new \RuntimeException('Berkas kosong.');
        }
        $path = 'reports/'.Str::uuid().'.'.$job->format;
        if (! Storage::disk('exports')->put($path, $file)) {
            throw new \RuntimeException('Penyimpanan gagal.');
        }
        $expires = now()->addHours(config('filesystems.disks.exports.retention_hours'));
        $query->update(['status' => 'completed', 'path' => $path, 'expires_at' => $expires, 'updated_at' => now()]);
    }

    public function failed(?Throwable $exception): void
    {
        DB::table('report_jobs')->where('id', $this->reportId)->where('status', 'processing')->update(['status' => 'failed', 'error' => 'Ekspor gagal. Periksa layanan atau persempit filter.', 'updated_at' => now()]);
    }

    public static function expire(): void
    {
        if (! Schema::hasTable('report_jobs')) {
            return;
        }
        foreach (DB::table('report_jobs')->where('status', 'completed')->where('expires_at', '<=', now())->lazyById() as $row) {
            if (str_starts_with($row->path, 'reports/') && Storage::disk('exports')->delete($row->path)) {
                DB::table('report_jobs')->where('id', $row->id)->update(['status' => 'expired', 'path' => null, 'updated_at' => now()]);
            }
        }
        DB::table('report_jobs')->where('status', 'processing')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'failed', 'error' => 'Waktu proses terlampaui.']);
    }
}

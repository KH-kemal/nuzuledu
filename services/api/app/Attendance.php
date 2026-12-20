<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Attendance
{
    public static function event(int $entry, string $action, ?int $actor = null, ?int $record = null, array $detail = []): void
    {
        DB::table('academic_events')->insert(['entry_id' => $entry, 'action' => $action, 'actor_id' => $actor, 'record_id' => $record, 'detail' => json_encode($detail, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }

    public static function sync(): void
    {
        if (! Schema::hasTable('academic_entries')) {
            return;
        }
        DB::table('academic_entries')->where('kind', 'attendance')->whereNull('deleted_at')
            ->where(fn ($q) => $q->where(fn ($b) => $b->where('status', 'scheduled')->where('start_at', '<=', now()))
                ->orWhere(fn ($b) => $b->where('status', 'open')->where('end_at', '<=', now())))
            ->select('id')->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($row) {
                        $s = DB::table('academic_entries')->lockForUpdate()->find($row->id);
                        if ($s->status === 'scheduled' && $s->start_at <= now()->toDateTimeString()) {
                            self::open($s);
                        }
                        if ($s->status === 'open' && $s->end_at <= now()->toDateTimeString()) {
                            self::close($s);
                        }
                    });
                }
            });
    }

    public static function open(object $s, ?int $actor = null): void
    {
        $students = User::where('role', 'student')->where('active', true);
        foreach (array_filter([$s->id, $s->schedule_id]) as $id) {
            $classes = DB::table('academic_targets')->where('entry_id', $id)->pluck('class_id');
            if ($classes->isNotEmpty()) {
                $students->whereHas('classes', fn ($q) => $q->whereIn('classes.id', $classes));
            }
        }
        $students->select('id')->chunkById(500, function ($users) use ($s) {
            DB::table('attendance_records')->insert($users->map(fn ($u) => ['student_id' => $u->id, 'session_id' => $s->id])->all());
        });
        $s->status = 'open';
        DB::table('academic_entries')->where('id', $s->id)->update(['status' => 'open', 'opened_at' => now()]);
        self::event($s->id, 'Buka sesi', $actor);
    }

    public static function close(object $s, ?int $actor = null): void
    {
        $count = DB::table('attendance_records')->where('session_id', $s->id)->whereNull('result')->update(['result' => 'alfa']);
        DB::table('academic_entries')->where('id', $s->id)->update(['status' => 'closed', 'closed_at' => now()]);
        self::event($s->id, 'Tutup sesi', $actor, null, ['alfa' => $count]);
    }

    public static function locked(int $id): object
    {
        return DB::table('academic_entries')->where('kind', 'attendance')->whereNull('deleted_at')->lockForUpdate()->find($id) ?? abort(404);
    }
}

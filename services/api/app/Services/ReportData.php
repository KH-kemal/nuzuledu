<?php

namespace App\Services;

use App\AcademicScope;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportData
{
    use AcademicScope;

    private const COLUMNS = [
        'students' => ['Nama', 'Email', 'Nomor siswa', 'Kelas', 'Status', 'Dibuat WIB'],
        'materials' => ['Nama', 'Nomor siswa', 'Materi', 'Kategori', 'Selesai WIB'],
        'assignments' => ['Nama', 'Nomor siswa', 'Tugas', 'Tenggat WIB', 'Versi', 'Kirim WIB', 'Ketepatan pertama'],
        'grades' => ['Nama', 'Nomor siswa', 'Tugas', 'Versi', 'Skor', 'Maksimum', 'Bobot', 'Terbit WIB'],
        'attendance' => ['Nama', 'Nomor siswa', 'Sesi', 'Mulai WIB', 'Hasil', 'Presensi WIB'],
        'progress' => ['Nama', 'Nomor siswa', 'Materi selesai', 'Materi wajib', 'Tugas dikirim', 'Total tugas', 'Tepat waktu', 'Hadir', 'Sesi final', 'Progres %', 'Pengumpulan %', 'Tepat waktu %', 'Kehadiran %', 'Rata-rata', 'Tugas dinilai'],
    ];

    private function dates($q, string $field, array $f)
    {
        if (isset($f['from'])) {
            $q->where($field, '>=', Carbon::parse($f['from'], 'Asia/Jakarta')->utc());
        }
        if (isset($f['to'])) {
            $q->where($field, '<', Carbon::parse($f['to'], 'Asia/Jakarta')->addDay()->utc());
        }

        return $q;
    }

    private function wib($date): string
    {
        return $date ? Carbon::parse($date, 'UTC')->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s') : '';
    }

    public function rows(string $kind, array $f): array
    {
        $users = User::where('role', 'student')->with('classes')->when($f['student_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($f['class_id'] ?? null, fn ($q, $id) => $q->whereHas('classes', fn ($b) => $b->whereKey($id)));
        if ($kind === 'students') {
            $this->dates($users, 'created_at', $f);
        }
        $out = [self::COLUMNS[$kind]];
        $chapter = $f['chapter_id'] ?? null;
        $progress = new Progress;

        foreach ($users->lazyById(100)->chunk(50) as $chunk) {
            if ($kind === 'progress') {
                $batch = $chunk->collect()->values();
                $samples = $batch->map(fn ($u) => $progress->sample($u, $chapter))->all();
                foreach ($progress->calculate($samples) as $i => $s) {
                    $m = $s['metrics'] ?? throw new \RuntimeException('Statistik belum tersedia');
                    $out[] = [$s['name'], $batch[$i]->student_number, $s['completed'], $s['required'], $s['submitted'], $s['tasks'], $s['timely'], $s['present'], $s['sessions'], $m['progress'], $m['submission'], $m['punctuality'], $m['attendance'], $m['average'], $s['graded']];
                }

                continue;
            }
            foreach ($chunk as $u) {
                $base = [$u->name, $u->student_number];
                if ($kind === 'students') {
                    $out[] = [$u->name, $u->email, $u->student_number, $u->classes->pluck('name')->join(' | '), $u->active ? 'Aktif' : 'Nonaktif', $this->wib($u->created_at)];

                    continue;
                }
                if ($kind === 'attendance') {
                    $query = DB::table('attendance_records as r')->join('academic_entries as e', 'e.id', '=', 'r.session_id')->where('student_id', $u->id)->where('e.status', 'closed')->whereNull('e.deleted_at');
                    foreach ($this->dates($query, 'e.start_at', $f)->orderBy('e.id')->get() as $r) {
                        $out[] = [...$base, $r->title, $this->wib($r->start_at), $r->result, $this->wib($r->checked_at)];
                    }

                    continue;
                }
                $materials = $this->visible($u, 'materials')->when($chapter, fn ($q) => $q->where('chapter_id', $chapter));
                if ($kind === 'materials') {
                    $done = DB::table('material_progress')->where('student_id', $u->id)->pluck('completed_at', 'material_id');
                    foreach ($this->dates($materials, 'publish_at', $f)->orderBy('id')->get() as $m) {
                        $out[] = [...$base, $m->title, $m->required ? 'Wajib' : 'Tambahan', $this->wib($done[$m->id] ?? null)];
                    }

                    continue;
                }
                $tasks = $this->visible($u, 'assignments')->when($chapter, fn ($q) => $q->where(fn ($b) => $b->where('chapter_id', $chapter)->orWhereIn('material_id', $materials->select('id'))));
                if ($kind === 'grades') {
                    $query = DB::table('grades as g')->join('submissions as s', 's.id', '=', 'g.submission_id')->join('learning_items as task', 'task.id', '=', 's.assignment_id')->where('s.student_id', $u->id)->whereIn('task.id', $tasks->select('id'))->whereNotNull('g.published_at')->whereNotNull('g.score');
                    foreach ($this->dates($query, 'g.published_at', $f)->orderByDesc('g.id')->get(['task.title', 'task.weight', 'task.id', 's.version', 'g.score', 'g.max_score', 'g.published_at'])->unique('id') as $g) {
                        $out[] = [...$base, $g->title, $g->version, $g->score, $g->max_score, $g->weight, $this->wib($g->published_at)];
                    }

                    continue;
                }
                $assignments = $this->dates($tasks, 'due_at', $f)->orderBy('id')->get();
                $works = DB::table('submissions')->where('student_id', $u->id)->whereIn('assignment_id', $assignments->pluck('id'))->orderBy('version')->get()->groupBy('assignment_id');
                foreach ($assignments as $task) {
                    $versions = $works->get($task->id, collect());
                    $out[] = [...$base, $task->title, $this->wib($task->due_at), $versions->count(), $this->wib($versions->last()?->submitted_at), $versions->isEmpty() ? 'Belum dikumpulkan' : ($versions->first()->late ? 'Terlambat' : 'Tepat waktu')];
                }
            }
            if (count($out) > 50000) {
                throw new \LengthException;
            }
        }

        return array_map(fn ($row) => array_map(fn ($value) => (string) ($value ?? ''), $row), $out);
    }
}

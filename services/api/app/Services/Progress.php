<?php

namespace App\Services;

use App\AcademicScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Progress
{
    use AcademicScope;

    public function sample(User $student, ?int $chapter = null): array
    {
        $materials = $this->visible($student, 'materials')->when($chapter, fn ($q) => $q->where('chapter_id', $chapter))->pluck('required', 'id');
        $tasks = $this->visible($student, 'assignments')->when($chapter, fn ($q) => $q->where(fn ($b) => $b->where('chapter_id', $chapter)->orWhereIn('material_id', $materials->keys())))->pluck('id');
        $progress = DB::table('material_progress')->where('student_id', $student->id)->whereIn('material_id', $materials->keys())->get();
        $works = DB::table('submissions')->where('student_id', $student->id)->whereIn('assignment_id', $tasks)->orderByDesc('version')->get(['id', 'assignment_id', 'late', 'submitted_at', 'version']);
        $first = $works->where('version', 1);
        $records = DB::table('attendance_records')->where('student_id', $student->id)->whereIn('session_id', $this->scope($student, 'attendance')->where('status', 'closed')->select('id'))->get(['checked_at', 'result']);
        $grades = DB::table('grades as g')->join('submissions as s', 's.id', '=', 'g.submission_id')->whereIn('s.id', $works->pluck('id'))->whereNotNull('g.published_at')->whereNotNull('g.score')->orderByDesc('g.id')->get(['s.assignment_id', 'g.score', 'g.max_score', 'g.published_at'])->unique('assignment_id');
        $required = $materials->filter()->keys();
        $weights = DB::table('learning_items')->whereIn('id', $tasks)->pluck('weight', 'id');

        return [
            'id' => $student->id, 'name' => $student->name,
            'required' => $required->count(), 'completed' => $progress->whereIn('material_id', $required)->whereNotNull('completed_at')->count(),
            'tasks' => $tasks->count(), 'submitted' => $first->count(), 'timely' => $first->where('late', false)->count(),
            'sessions' => $records->count(), 'present' => $records->whereIn('result', ['hadir', 'terlambat'])->count(),
            'graded' => $grades->count(),
            'scores' => $grades->map(fn ($g) => ['score' => (float) $g->score, 'maximum' => $g->max_score, 'weight' => (float) $weights[$g->assignment_id]])->values()->all(),
            'last' => max($progress->max('last_opened_at'), $works->max('submitted_at'), $records->max('checked_at')),
        ];
    }

    public function calculate(array $rows): array
    {
        if (! $rows) {
            return [];
        }
        $input = array_map(fn ($row) => array_diff_key($row, array_flip(['name', 'id', 'last'])), $rows);
        try {
            $metrics = json_decode(Worker::call('metrics', $input), true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($metrics) || count($metrics) !== count($rows)) {
                throw new \RuntimeException;
            }
        } catch (\Throwable $e) {
            Log::warning('Analytics unavailable', ['exception' => $e::class]);
            $metrics = [];
        }
        foreach ($rows as $i => &$row) {
            unset($row['scores']);
            $row['metrics'] = $metrics[$i] ?? null;
        }

        return $rows;
    }
}

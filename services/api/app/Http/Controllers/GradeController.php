<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GradeController
{
    // Lock in the same order as submission creation to serialize version changes.
    private function assignmentFor(int $id): object
    {
        $work = DB::table('submissions')->find($id) ?? abort(404);
        $task = DB::table('learning_items')->whereNull('deleted_at')->lockForUpdate()->find($work->assignment_id) ?? abort(404);
        $newer = DB::table('submissions')->where('assignment_id', $task->id)
            ->where('student_id', $work->student_id)->where('version', '>', $work->version)->exists();
        abort_if($newer, 409, 'Ada pengumpulan baru. Muat ulang tugas.');

        return $task;
    }

    public function draft(Request $request, int $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $task = $this->assignmentFor($id);
            $data = $request->validate([
                'revision' => 'required|boolean',
                'score' => ['required_unless:revision,true', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.$task->max_score],
                'feedback' => 'required_if:revision,true|nullable|string|max:5000',
                'revision_due_at' => 'nullable|date|after:now|prohibited_unless:revision,true',
            ]);
            $data['revision_due_at'] = isset($data['revision_due_at']) ? Carbon::parse($data['revision_due_at'])->utc() : null;
            $grade = DB::table('grades')->insertGetId($data + [
                'submission_id' => $id, 'grader_id' => $request->user()->id,
                'max_score' => $task->max_score, 'created_at' => now(),
            ]);

            return response()->json(['id' => $grade], 201);
        });
    }

    public function publish(Request $request, int $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $grade = DB::table('grades')->lockForUpdate()->find($id) ?? abort(404);
            if ($grade->published_at) {
                return response()->noContent();
            }
            $task = $this->assignmentFor($grade->submission_id);
            $superseded = DB::table('grades')->where('submission_id', $grade->submission_id)->where('id', '>', $id)->exists();
            abort_if($superseded || $task->max_score !== $grade->max_score, 409, 'Draf berubah. Periksa kembali penilaian.');
            if ($grade->revision_due_at && Carbon::parse($grade->revision_due_at)->isPast()) {
                throw ValidationException::withMessages(['revision_due_at' => 'Tenggat revisi sudah lewat.']);
            }
            $now = now();
            DB::table('grades')->where('id', $id)->update(['published_at' => $now, 'publisher_id' => $request->user()->id]);
            DB::table('grade_notifications')->insert([
                'grade_id' => $id, 'created_at' => $now,
                'recipient_id' => DB::table('submissions')->where('id', $grade->submission_id)->value('student_id'),
            ]);

            return response()->noContent();
        });
    }
}

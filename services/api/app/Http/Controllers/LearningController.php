<?php

namespace App\Http\Controllers;

use App\AcademicScope;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

class LearningController
{
    use AcademicScope;

    private const TYPES = 'pdf,docx,pptx,jpg,jpeg,png,mp4,webm';

    private function item(Request $r, string $kind, int $id)
    {
        return $this->visible($r->user(), $kind)->where('id', $id)->first() ?? abort(404);
    }

    private function files()
    {
        return DB::table('learning_files')->whereNull('deleted_at')->select('id', 'name', 'mime', 'bytes', 'item_id', 'submission_id');
    }

    public function index(Request $r)
    {
        $r->validate(['kind' => 'required|in:chapters,materials,assignments', 'page' => 'integer|min:1']);
        $u = $r->user();
        $q = $this->visible($u, $r->kind);
        $page = $q->orderBy('position')->orderBy('id')->simplePaginate(50);
        $ids = $page->pluck('id');
        $files = $this->files()->whereNull('submission_id')->whereIn('item_id', $ids)->get()->keyBy('item_id');
        $targets = $u->isAdmin() ? DB::table('learning_targets')->whereIn('item_id', $ids)->get()->groupBy('item_id') : collect();
        $progress = DB::table('material_progress')->whereIn('material_id', $ids)->when(! $u->isAdmin(), fn ($b) => $b->where('student_id', $u->id))->get()->groupBy('material_id');
        foreach ($page as $row) {
            $row->file = $files->get($row->id);
            $row->weight = (float) $row->weight;
            $row->class_ids = $targets->get($row->id, collect())->pluck('class_id');
            $records = $progress->get($row->id, collect());
            $row->completed = $records->whereNotNull('completed_at')->count();
            $row->opened = $u->isAdmin() ? null : $records->first()?->last_opened_at;
            foreach (['required', 'late', 'resubmit'] as $key) {
                $row->$key = (bool) $row->$key;
            }
        }

        return ['items' => $page->items(), 'more' => $page->hasMorePages(), 'classes' => $u->isAdmin() && $r->kind === 'chapters' ? StudyClass::orderBy('name')->get(['id', 'name']) : []];
    }

    public function save(Request $r, string $kind)
    {
        abort_unless(in_array($kind, ['chapters', 'materials', 'assignments']), 404);
        $rules = ['id' => 'nullable|integer|min:1', 'title' => 'required|string|max:180', 'body' => 'nullable|string|max:50000', 'link' => 'nullable|url:http,https|max:2048', 'status' => 'required|in:draft,hidden,published', 'position' => 'required|integer|between:1,100000', 'publish_at' => 'nullable|date', 'class_ids' => 'array|max:200', 'class_ids.*' => ['integer', 'distinct', Rule::exists('classes', 'id')->whereNull('deleted_at')]];
        if ($kind !== 'chapters') {
            $rules['chapter_id'] = [($kind === 'materials' ? 'required' : 'nullable'), 'integer', Rule::exists('learning_items', 'id')->where('kind', 'chapters')->whereNull('deleted_at')];
        }
        if ($kind === 'materials') {
            $rules['required'] = 'required|boolean';
        }
        if ($kind === 'assignments') {
            $rules['weight'] = 'sometimes|numeric|decimal:0,2|between:0.01,1000';
            $rules += ['material_id' => ['nullable', 'integer', Rule::exists('learning_items', 'id')->where('kind', 'materials')->whereNull('deleted_at')], 'due_at' => 'required|date', 'max_score' => 'required|integer|between:1,10000', 'max_mb' => 'required|integer|between:1,25', 'late' => 'required|boolean', 'resubmit' => 'required|boolean', 'extensions' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(,[a-z0-9]+)*$/']];
        }
        $data = $r->validate($rules);
        if (isset($data['extensions']) && array_diff(explode(',', $data['extensions']), explode(',', self::TYPES))) {
            throw ValidationException::withMessages(['extensions' => 'Format yang didukung: '.self::TYPES]);
        }
        $classes = $data['class_ids'] ?? [];
        $id = $data['id'] ?? null;
        unset($data['class_ids'],$data['id']);
        $data['publish_at'] = Carbon::parse($data['publish_at'] ?? 'now')->utc();
        if (isset($data['due_at'])) {
            $data['due_at'] = Carbon::parse($data['due_at'])->utc();
        }
        $data['updated_at'] = now();
        DB::transaction(function () use ($r, $kind, $id, $classes, $data) {
            if ($id) {
                abort_unless($this->visible($r->user(), $kind)->where('id', $id)->lockForUpdate()->first(), 404);
                DB::table('learning_items')->where('id', $id)->update($data);
            } else {
                $id = DB::table('learning_items')->insertGetId($data + ['kind' => $kind, 'created_at' => now()]);
            }
            DB::table('learning_targets')->where('item_id', $id)->delete();
            foreach ($classes as $class) {
                DB::table('learning_targets')->insert(['item_id' => $id, 'class_id' => $class]);
            }
            if ($r->hasFile('file') || $r->boolean('remove_file')) {
                DB::table('learning_files')->where('item_id', $id)->whereNull('submission_id')->whereNull('deleted_at')->update(['deleted_at' => now()]);
            }
            $this->upload($r, $id);
        });

        return response()->noContent();
    }

    public function archive(Request $r, string $kind, int $id)
    {
        abort_unless($this->visible($r->user(), $kind)->where('id', $id)->update(['deleted_at' => now()]), 404);

        return response()->noContent();
    }

    public function progress(Request $r, int $id)
    {
        abort_if($r->user()->isAdmin(), 403);
        $r->validate(['complete' => 'boolean']);
        $this->item($r, 'materials', $id);
        $row = ['material_id' => $id, 'student_id' => $r->user()->id, 'last_opened_at' => now()->format('Y-m-d H:i:s.u')];
        if ($r->boolean('complete')) {
            $row['completed_at'] = now();
        }
        DB::table('material_progress')->upsert([$row], ['material_id', 'student_id'], ['last_opened_at']);
        if (isset($row['completed_at'])) {
            DB::table('material_progress')->where(['student_id' => $row['student_id'], 'material_id' => $id])->whereNull('completed_at')->update(['completed_at' => now()]);
        }

        return response()->noContent();
    }

    public function grades(Request $request)
    {
        $request->validate(['page' => 'integer|min:1', 'assignment_id' => 'integer|min:1']);
        $user = $request->user();
        $scope = $this->visible($user, 'assignments')
            ->when($request->assignment_id, fn ($q, $id) => $q->where('id', $id));
        $query = DB::table('grades as g')
            ->join('submissions as s', 's.id', '=', 'g.submission_id')
            ->join('learning_items as task', 'task.id', '=', 's.assignment_id')
            ->join('users as student', 'student.id', '=', 's.student_id')
            ->whereIn('task.id', (clone $scope)->select('id'))
            ->select('g.id', 'g.submission_id', 'g.score', 'g.max_score', 'g.feedback', 'g.revision',
                'g.revision_due_at', 'g.created_at', 'g.published_at', 's.assignment_id',
                's.student_id', 's.version', 'student.name', 'task.title', 'task.weight');
        if ($user->isAdmin()) {
            $query->join('users as author', 'author.id', '=', 'g.grader_id')
                ->leftJoin('users as publisher', 'publisher.id', '=', 'g.publisher_id')
                ->addSelect('author.name as grader', 'publisher.name as publisher');
        } else {
            $query->where('s.student_id', $user->id)->whereNotNull('g.published_at');
        }
        $rows = $query->orderByDesc('g.id')->simplePaginate(50);
        foreach ($rows as $row) {
            $row->score = $row->score === null ? null : (float) $row->score;
            $row->weight = (float) $row->weight;
            $row->revision = (bool) $row->revision;
        }

        return ['items' => $rows->items(), 'more' => $rows->hasMorePages(), 'total_assignments' => $scope->count()];
    }

    public function history(Request $r, int $id)
    {
        $this->item($r, 'assignments', $id);
        $u = $r->user();
        $rows = DB::table('submissions')->join('users', 'users.id', '=', 'student_id')->where('assignment_id', $id)->when(! $u->isAdmin(), fn ($b) => $b->where('student_id', $u->id))->select('submissions.id', 'student_id', 'users.name', 'version', 'text', 'link', 'submitted_at', 'late')->orderByDesc('submissions.id')->simplePaginate(50);
        $files = $this->files()->whereIn('submission_id', $rows->pluck('id'))->get()->keyBy('submission_id');
        foreach ($rows as $work) {
            $work->file = $files->get($work->id);
        }
        $pending = [];
        if ($u->isAdmin()) {
            $item = $this->item($r, 'assignments', $id);
            $parents = collect([$id, $item->chapter_id, $item->material_id])->filter();
            if ($item->material_id) {
                $parents->push(DB::table('learning_items')->where('id', $item->material_id)->value('chapter_id'));
            }
            $students = User::where('role', 'student')->where('active', true)->whereNotIn('id', DB::table('submissions')->where('assignment_id', $id)->select('student_id'));
            foreach (DB::table('learning_targets')->whereIn('item_id', $parents)->get()->groupBy('item_id') as $targets) {
                $students->whereHas('classes', fn ($b) => $b->whereIn('classes.id', $targets->pluck('class_id')));
            }
            $pending = $students->orderBy('name')->pluck('name');
        }

        return ['items' => $rows->items(), 'more' => $rows->hasMorePages(), 'pending' => $pending];
    }

    public function submit(Request $r, int $id)
    {
        abort_if($r->user()->isAdmin(), 403);
        $data = $r->validate(['request_key' => 'required|uuid', 'text' => 'nullable|string|max:30000|required_without_all:file,link', 'link' => 'nullable|url:http,https|max:2048']);
        DB::transaction(function () use ($r, $id, $data) {
            DB::table('learning_items')->where('id', $id)->lockForUpdate()->first();
            $item = $this->item($r, 'assignments', $id);
            $key = ['assignment_id' => $id, 'student_id' => $r->user()->id];
            $previous = DB::table('submissions')->where($key);
            if ((clone $previous)->where('request_key', $data['request_key'])->exists()) {
                return;
            }
            $last = $previous->orderByDesc('version')->first();
            $version = 1 + ($last->version ?? 0);
            $grade = $last ? DB::table('grades')->where('submission_id', $last->id)
                ->whereNotNull('published_at')->orderByDesc('id')->first() : null;
            $revision = $grade?->revision;
            $now = now()->startOfSecond();
            $late = $now->gt(Carbon::parse($item->due_at));
            if ($revision && $grade->revision_due_at && $now->gt(Carbon::parse($grade->revision_due_at))) {
                throw ValidationException::withMessages(['revision' => 'Tenggat revisi sudah lewat.']);
            }
            if (! $revision && $late && ! $item->late) {
                throw ValidationException::withMessages(['due_at' => 'Tenggat sudah lewat.']);
            }
            if ($version > 1 && ! $item->resubmit && ! $revision) {
                throw ValidationException::withMessages(['version' => 'Pengumpulan ulang tidak diizinkan.']);
            }
            $submission = DB::table('submissions')->insertGetId($key + $data + [
                'version' => $version, 'late' => $late, 'submitted_at' => $now,
                'original_due_at' => $item->due_at, 'revision_grade_id' => $revision ? $grade->id : null,
            ]);
            $this->upload($r, $id, $submission, $item->extensions, $item->max_mb);
        });

        return response()->noContent();
    }

    private function upload(Request $r, int $id, ?int $submission = null, string $types = self::TYPES, int $mb = 25)
    {
        $r->validate(['file' => ['nullable', 'file', 'max:'.($mb * 1024), 'extensions:'.$types]]);
        $f = $r->file('file');
        if (! $f) {
            return;
        }
        $ext = strtolower($f->getClientOriginalExtension());
        $mime = $f->getMimeType();
        $valid = match ($ext) {
            'png','jpeg','jpg' => $mime === ('image/'.($ext === 'jpg' ? 'jpeg' : $ext)) && @getimagesize($f->path()),
            'mp4','webm' => $mime === 'video/'.$ext,
            'pdf' => $mime === 'application/pdf' && file_get_contents($f->path(), false, null, 0, 5) === '%PDF-',
            'docx','pptx' => $this->office($f->path(), $ext, $mime),
            default => false
        };
        if (! $valid) {
            throw ValidationException::withMessages(['file' => 'Isi berkas tidak sesuai format.']);
        }
        $path = $f->store('learning', 'local');
        abort_unless($path, 503);
        DB::table('learning_files')->insert(['item_id' => $id, 'submission_id' => $submission, 'owner_id' => $r->user()->id, 'name' => mb_substr(preg_replace('/[^\pL\pN _.-]/u', '_', $f->getClientOriginalName()), 0, 240), 'path' => $path, 'mime' => $mime, 'bytes' => $f->getSize()]);
    }

    private function office(string $path, string $ext, string $mime): bool
    {
        if ($mime !== 'application/zip' && ! str_starts_with($mime, 'application/vnd.openxmlformats-officedocument.')) {
            return false;
        }
        $zip = new Process(['unzip', '-Z1', $path]);
        $zip->run();
        $names = explode("\n", $zip->getOutput());

        return $zip->isSuccessful() && in_array('[Content_Types].xml', $names) && in_array($ext === 'docx' ? 'word/document.xml' : 'ppt/presentation.xml', $names) && ! preg_grep('/vbaProject\.bin$/i', $names);
    }

    public function file(Request $r, int $id)
    {
        $f = DB::table('learning_files')->whereNull('deleted_at')->find($id) ?? abort(404);
        abort_if($f->submission_id && ! $r->user()->isAdmin() && $f->owner_id !== $r->user()->id, 404);
        $kind = DB::table('learning_items')->where('id', $f->item_id)->value('kind');
        $this->item($r, $kind, $f->item_id);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($f->path), 404);
        $inline = $r->boolean('preview') && in_array($f->mime, ['application/pdf', 'image/png', 'image/jpeg', 'video/mp4', 'video/webm']);

        return response()->file($disk->path($f->path), ['Content-Type' => $f->mime, 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"])->setContentDisposition($inline ? 'inline' : 'attachment', $f->name);
    }
}

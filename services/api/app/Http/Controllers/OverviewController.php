<?php

namespace App\Http\Controllers;

use App\AcademicScope;
use App\Attendance;
use App\Models\User;
use App\Services\Progress;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OverviewController
{
    use AcademicScope;

    private const KINDS = ['materials', 'assignments', 'schedules', 'attendance', 'announcements', 'grades', 'submissions', 'reminders'];

    public function search(Request $r)
    {
        $term = $r->validate(['q' => 'required|string|min:2|max:80'])['q'];
        $u = $r->user();
        $results = [];
        foreach (['materials', 'assignments', 'announcements', 'students'] as $kind) {
            if ($kind === 'students' && ! $u->isAdmin()) {
                continue;
            }
            $query = match ($kind) {
                'students' => User::where('role', 'student'),
                'announcements' => $this->scope($u, $kind),
                default => $this->visible($u, $kind),
            };
            $field = $kind === 'students' ? 'name' : 'title';
            foreach ($query->whereLike($field, '%'.$term.'%')->orderBy($field)->limit(4)->get(['id', $field]) as $item) {
                $results[] = ['kind' => $kind, 'id' => $item->id, 'title' => $item->$field];
            }
        }

        return ['items' => $results];
    }

    public function monitor(Request $r, Progress $progress)
    {
        $r->validate(['class_id' => 'nullable|integer|min:1', 'chapter_id' => 'nullable|integer|min:1', 'student_id' => 'nullable|integer|min:1', 'q' => 'nullable|string|max:100', 'page' => 'integer|min:1']);
        Attendance::sync();
        $u = $r->user();
        $query = User::where('role', 'student');
        if (! $u->isAdmin()) {
            $query->whereKey($u->id);
        } else {
            $query->when($r->class_id, fn ($q, $id) => $q->whereHas('classes', fn ($c) => $c->whereKey($id)))
                ->when($r->student_id, fn ($q, $id) => $q->whereKey($id))
                ->when($r->q, fn ($q, $name) => $q->whereLike('name', '%'.$name.'%'));
        }
        $page = $query->orderBy('name')->orderBy('id')->simplePaginate(10);
        $rows = $page->getCollection()->map(fn ($student) => $progress->sample($student, $r->chapter_id))->values()->all();

        return ['items' => $progress->calculate($rows), 'more' => $page->hasMorePages(), 'chapters' => $this->visible($u, 'chapters')->orderBy('position')->get(['id', 'title'])];
    }

    private function learning(User $u, string $kind)
    {
        return $this->visible($u, $kind)->where('status', 'published')->where('publish_at', '<=', now());
    }

    public function dashboard(Request $r, Progress $progress)
    {
        $u = $r->user();
        Attendance::sync();
        $materials = $this->learning($u, 'materials');
        $tasks = $this->learning($u, 'assignments');
        $works = DB::table('submissions')->whereIn('assignment_id', (clone $tasks)->select('id'))->when(! $u->isAdmin(), fn ($q) => $q->where('student_id', $u->id));
        $recent = (clone $works)->orderByDesc('id')->limit(6)->get(['id', 'student_id', 'assignment_id', 'submitted_at', 'version']);
        $names = User::whereKey($recent->pluck('student_id'))->pluck('name', 'id');
        $titles = (clone $tasks)->whereIn('id', $recent->pluck('assignment_id'))->pluck('title', 'id');
        foreach ($recent as $row) {
            $row->title = $titles[$row->assignment_id] ?? '';
            $row->name = $names[$row->student_id] ?? '';
        }
        $data = [
            'materials' => (clone $materials)->count(), 'tasks' => (clone $tasks)->count(),
            'upcoming' => $this->scope($u, 'schedules')->where('status', 'published')->where('end_at', '>', now())->orderBy('start_at')->limit(5)->get(['id', 'title', 'start_at']),
            'announcements' => $this->scope($u, 'announcements')->where('status', 'published')->where('publish_at', '<=', now())->orderByDesc('pinned')->orderByDesc('publish_at')->limit(4)->get(['id', 'title', 'publish_at']),
            'recent' => $recent,
        ];
        if ($u->isAdmin()) {
            $students = User::where('role', 'student');
            $latest = (clone $works)->selectRaw('max(id)')->groupBy('assignment_id', 'student_id');
            $ungraded = DB::table('submissions')->whereIn('id', $latest)->whereNotIn('id', DB::table('grades')->whereNotNull('published_at')->select('submission_id'))->count();
            $records = DB::table('attendance_records')->whereIn('session_id', $this->scope($u, 'attendance')->where('status', 'closed')->select('id'));
            $total = (clone $records)->count();
            $present = $records->whereIn('result', ['hadir', 'terlambat'])->count();
            $count = (clone $works)->where('version', 1)->count();
            $stats = $progress->calculate([['sessions' => $total, 'present' => $present, 'submitted' => $count, 'timely' => (clone $works)->where('version', 1)->where('late', false)->count()]])[0];
            $data += ['students' => (clone $students)->count(), 'active' => $students->where('active', true)->count(), 'ungraded' => $ungraded, 'graded' => $count - $ungraded, 'stats' => $stats];
        } else {
            $data['stats'] = $progress->calculate([$progress->sample($u)])[0];
            $seen = DB::table('material_progress')->where('student_id', $u->id);
            $data['resume'] = (clone $seen)->join('learning_items', 'learning_items.id', '=', 'material_progress.material_id')->whereIn('material_progress.material_id', (clone $materials)->select('id'))->orderByDesc('last_opened_at')->first(['material_progress.material_id as id', 'title']);
            $materials->whereNotIn('id', $seen->whereNotNull('completed_at')->select('material_id'));
            $tasks->whereNotIn('id', (clone $works)->select('assignment_id'));
            $data['grades'] = DB::table('grades as g')->join('submissions as s', 's.id', '=', 'g.submission_id')->join('learning_items as l', 'l.id', '=', 's.assignment_id')->whereIn('s.id', $works->select('id'))->whereNotNull('g.published_at')->orderByDesc('g.id')->limit(4)->get(['l.title', 'g.score', 'g.max_score', 'g.revision', 'g.published_at']);
        }
        $data['deadlines'] = $tasks->orderByRaw('case when due_at >= ? then 0 else 1 end', [now()])->orderBy('due_at')->limit(5)->get(['id', 'title', 'due_at']);
        $data['lessons'] = $materials->orderByDesc('publish_at')->limit(5)->get(['id', 'title', 'publish_at']);

        return $data;
    }

    private function events(User $u, ?Carbon $from = null, ?Carbon $to = null)
    {
        $events = collect();
        $add = function ($kind, $id, $title, $date, $category = null, $suffix = '') use ($events) {
            $key = ($category ?? $kind).'-'.$kind.'-'.$id.$suffix;
            $events->put($key, ['key' => $key, 'kind' => $kind, 'category' => $category ?? $kind, 'id' => $id, 'title' => $title, 'at' => $date]);
        };
        foreach (['schedules' => 'start_at', 'attendance' => 'start_at', 'announcements' => 'publish_at', 'assignments' => 'due_at', 'materials' => 'publish_at'] as $kind => $date) {
            $q = in_array($kind, ['assignments', 'materials']) ? $this->learning($u, $kind) : $this->scope($u, $kind);
            if (in_array($kind, ['schedules', 'announcements'])) {
                $q->where('status', 'published');
            }
            if ($kind === 'attendance') {
                $q->where('status', '!=', 'cancelled');
            }
            if ($from) {
                $q->where($date, '>=', $from)->where($date, '<', $to);
            }
            $fields = ['id', 'title', $date];
            if (! $from) {
                $fields = array_merge($fields, match ($kind) {
                    'assignments' => ['publish_at'],'schedules','announcements' => ['version', 'updated_at'],'attendance' => ['opened_at', 'status'],default => []
                });
            }
            foreach ($q->get($fields) as $item) {
                if ($from) {
                    $add($kind, $item->id, $item->title, $item->$date);

                    continue;
                }
                if ($kind === 'attendance' && $item->status !== 'open') {
                    continue;
                }
                if ($kind === 'announcements' && $item->publish_at > now()->toDateTimeString()) {
                    continue;
                }
                $time = match ($kind) {
                    'assignments','announcements' => $item->publish_at,'schedules' => $item->updated_at,'attendance' => $item->opened_at,default => $item->$date
                };
                $add($kind, $item->id, $item->title, $time, null, '-'.($item->version ?? 1));
                if (in_array($kind, ['assignments', 'schedules'])) {
                    $minutes = $kind === 'assignments' ? config('services.worker.deadline_minutes', 1440) : config('services.worker.schedule_minutes', 30);
                    $reminder = Carbon::parse($item->$date)->subMinutes($minutes);
                    if ($reminder->lte(now()) && now()->lt($item->$date)) {
                        $add($kind, $item->id, 'Pengingat · '.$item->title, $reminder->toDateTimeString(), 'reminders', '-'.strtotime($item->$date));
                    }
                }
            }
        }
        if (! $from) {
            $cancelled = DB::table('academic_notifications as n')->join('academic_entries as e', 'e.id', '=', 'n.entry_id')->where('n.event', 'cancelled')->where('e.status', 'cancelled');
            if (! $u->isAdmin()) {
                $targets = DB::table('academic_targets')->select('entry_id');
                $cancelled->where(fn ($b) => $b->whereNotIn('e.id', clone $targets)->orWhereIn('e.id', $targets->whereIn('class_id', $u->classes()->reorder()->select('classes.id'))));
            }
            foreach ($cancelled->get(['e.title', 'e.id', 'n.available_at', 'n.version']) as $c) {
                $add('schedules', $c->id, 'Dibatalkan · '.$c->title, $c->available_at, 'schedules', '-cancel-'.$c->version);
            }
            $allowed = $this->learning($u, 'assignments')->select('id');
            $works = DB::table('submissions as s')->join('learning_items as l', 'l.id', '=', 's.assignment_id')->whereIn('s.assignment_id', $allowed)->when(! $u->isAdmin(), fn ($q) => $q->where('student_id', $u->id));
            foreach ((clone $works)->get(['s.id', 's.assignment_id', 's.submitted_at', 'l.title', 's.version']) as $s) {
                $add('assignments', $s->assignment_id, 'Terkumpul · '.$s->title.' · v'.$s->version, $s->submitted_at, 'submissions', '-'.$s->id);
            }
            foreach ($works->join('grades as g', 'g.submission_id', '=', 's.id')->whereNotNull('g.published_at')->get(['g.id', 'g.revision', 'g.published_at', 'l.title', 's.assignment_id']) as $g) {
                $add('grades', $g->assignment_id, ($g->revision ? 'Revisi · ' : 'Nilai · ').$g->title, $g->published_at, 'grades', '-'.$g->id);
            }
        }

        return $events;
    }

    public function calendar(Request $r)
    {
        $r->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from', 'kind' => 'nullable|in:materials,assignments,schedules,attendance,announcements']);
        $from = Carbon::parse($r->from, 'Asia/Jakarta')->utc();
        $to = Carbon::parse($r->to, 'Asia/Jakarta')->addDay()->utc();
        abort_if($from->diffInDays($to) > 42, 422, 'Rentang maksimal 42 hari.');
        $events = $this->events($r->user(), $from, $to);
        if ($r->kind) {
            $events = $events->where('kind', $r->kind);
        }

        return ['items' => $events->sortBy('at')->values()];
    }

    private function feed(User $u)
    {
        $muted = json_decode($u->muted_notices ?? '[]', true);

        return $this->events($u)->reject(fn ($event) => in_array($event['category'], $muted, true))->sortByDesc('at');
    }

    public function notices(Request $r)
    {
        $r->validate(['page' => 'integer|min:1']);
        $u = $r->user();
        $items = $this->feed($u);
        $read = DB::table('notice_reads')->where('user_id', $u->id)->pluck('read_at', 'event_key');
        $page = $items->forPage($r->integer('page', 1), 25)->map(fn ($row) => $row + ['read' => $read->has($row['key'])]);

        return ['items' => $page->values(), 'unread' => $items->diffKeys($read)->count(), 'more' => $items->count() > 25 * $r->integer('page', 1), 'muted' => json_decode($u->muted_notices ?? '[]')];
    }

    public function read(Request $r)
    {
        $r->validate(['key' => 'required_without:all|string|max:120', 'all' => 'sometimes|accepted']);
        $u = $r->user();
        $items = $this->feed($u);
        if (! $r->boolean('all')) {
            abort_unless($items->has($r->input('key')), 404);
            $items = $items->only([$r->input('key')]);
        }
        foreach ($items->keys()->chunk(300) as $keys) {
            DB::table('notice_reads')->insertOrIgnore($keys->map(fn ($key) => ['user_id' => $u->id, 'event_key' => $key, 'read_at' => now()])->values()->all());
        }

        return response()->noContent();
    }

    public function preferences(Request $r)
    {
        $data = $r->validate(['muted' => 'present|array|max:8', 'muted.*' => 'string|distinct|in:'.implode(',', self::KINDS)]);
        $r->user()->forceFill(['muted_notices' => json_encode(array_values($data['muted']))])->save();

        return response()->noContent();
    }
}

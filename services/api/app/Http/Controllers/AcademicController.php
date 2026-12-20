<?php

namespace App\Http\Controllers;

use App\AcademicScope;
use App\Attendance;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AcademicController
{
    use AcademicScope;

    private function page($query)
    {
        request()->validate(['page' => 'integer|min:1']);
        $page = $query->simplePaginate(30);

        return ['items' => $page->items(), 'more' => $page->hasMorePages()];
    }

    public function index(Request $r, string $kind)
    {
        $u = $r->user();
        if ($kind === 'attendance') {
            Attendance::sync();
        }
        $q = $this->scope($u, $kind);
        $summary = [];
        if ($kind === 'attendance' && ! $u->isAdmin()) {
            $summary = DB::table('attendance_records')->where('student_id', $u->id)
                ->whereIn('session_id', (clone $q)->where('status', 'closed')->select('id'))
                ->groupBy('result')->selectRaw('result,count(*) as total')->pluck('total', 'result')->all();
        }
        if ($kind === 'announcements') {
            $q->orderByDesc('pinned')->orderByDesc('publish_at');
        } else {
            $q->orderByDesc('start_at');
        }
        $data = $this->page($q->orderByDesc('id'));
        $ids = array_column($data['items'], 'id');
        $reminders = $kind === 'schedules' ? DB::table('academic_notifications')
            ->whereIn('entry_id', $ids)->where('event', 'reminder')->whereNull('cancelled_at')
            ->where('available_at', '<=', now())->pluck('entry_id') : collect();
        $targets = $u->isAdmin() ? DB::table('academic_targets')->whereIn('entry_id', $ids)->get()->groupBy('entry_id') : collect();
        foreach ($data['items'] as $row) {
            unset($row->path);
            $row->reminder = $reminders->contains($row->id) && $row->start_at > now()->toDateTimeString();
            $row->pinned = (bool) $row->pinned;
            $row->class_ids = $targets->get($row->id, collect())->pluck('class_id');
        }

        return $data + ['summary' => (object) $summary];
    }

    private function upload(Request $r): array
    {
        $r->validate(['file' => 'nullable|file|max:5120|extensions:pdf,png,jpg,jpeg|mimetypes:application/pdf,image/png,image/jpeg']);
        $f = $r->file('file');
        if (! $f) {
            return [];
        }
        $mime = $f->getMimeType();
        $ext = strtolower($f->getClientOriginalExtension());
        $valid = match ($mime) {
            'application/pdf' => $ext === 'pdf' && file_get_contents($f->path(), false, null, 0, 5) === '%PDF-',
            'image/png' => $ext === 'png' && @getimagesize($f->path()),
            'image/jpeg' => in_array($ext, ['jpg', 'jpeg']) && @getimagesize($f->path()),
            default => false
        };
        abort_unless($valid, 422, 'Isi berkas tidak sesuai format.');
        $path = $f->store('academic', 'local');
        abort_unless($path, 503);

        return ['path' => $path, 'filename' => mb_substr(preg_replace('/[^\pL\pN _.-]/u', '_', $f->getClientOriginalName()), 0, 230)];
    }

    public function save(Request $r, string $kind)
    {
        $rules = ['title' => 'required|string|max:180', 'body' => 'nullable|string|max:20000', 'class_ids' => 'array|max:200', 'class_ids.*' => ['integer', 'distinct', Rule::exists('classes', 'id')->whereNull('deleted_at')]];
        if ($kind !== 'attendance') {
            $rules += ['id' => 'nullable|integer|min:1', 'version' => 'required_with:id|integer|min:1'];
        }
        if ($kind !== 'announcements') {
            $rules += ['start_at' => 'required|date', 'end_at' => 'required|date|after:start_at'];
        }
        $rules += match ($kind) {
            'schedules' => ['status' => 'required|in:draft,published,cancelled', 'mode' => 'required|in:online,offline', 'location' => 'nullable|string|max:220', 'link' => 'nullable|url:http,https|max:2048'],
            'announcements' => ['status' => 'required|in:draft,published', 'publish_at' => 'nullable|date', 'priority' => 'required|in:normal,important', 'pinned' => 'required|boolean'],
            'attendance' => ['schedule_id' => 'nullable|integer|min:1', 'cutoff_at' => 'nullable|date|after_or_equal:start_at|before:end_at'],
            default => abort(404)
        };
        $data = $r->validate($rules);
        $classes = $data['class_ids'] ?? [];
        $id = $data['id'] ?? null;
        $version = $data['version'] ?? null;
        unset($data['class_ids'], $data['id'], $data['version']);
        foreach (['start_at', 'end_at', 'cutoff_at', 'publish_at'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = Carbon::parse($data[$key])->utc();
            }
        }
        if ($kind === 'announcements') {
            $data['publish_at'] ??= now();
        }
        if ($kind === 'attendance') {
            $data['status'] = 'scheduled';
            abort_if($data['end_at']->isPast(), 422, 'Waktu tutup sudah lewat.');
        }
        DB::transaction(function () use ($data, $r, $kind, $id, $classes, $version) {
            if (isset($data['schedule_id'])) {
                abort_unless(DB::table('academic_entries')->where('kind', 'schedules')->where('status', 'published')->whereNull('deleted_at')->lockForUpdate()->find($data['schedule_id']), 422, 'Jadwal tidak aktif.');
            }
            $old = $id ? $this->scope($r->user(), $kind)->lockForUpdate()->find($id) : null;
            abort_if($id && ! $old, 404);
            abort_if($old && $old->version !== (int) $version, 409, 'Data berubah. Muat ulang halaman.');
            $data['updated_at'] = now();
            $data['version'] = ($old->version ?? 0) + 1;
            if ($kind === 'announcements') {
                $data += $this->upload($r);
                if ($r->boolean('remove_file')) {
                    $data += ['path' => null, 'filename' => null];
                }
            }
            if ($old) {
                DB::table('academic_entries')->where('id', $id)->update($data);
            } else {
                $id = DB::table('academic_entries')->insertGetId($data + ['kind' => $kind, 'created_at' => now()]);
            }
            DB::table('academic_targets')->where('entry_id', $id)->delete();
            foreach ($classes as $class) {
                DB::table('academic_targets')->insert(['entry_id' => $id, 'class_id' => $class]);
            }
            $detail = (array) DB::table('academic_entries')->find($id);
            unset($detail['path']);
            Attendance::event($id, $old ? 'Ubah' : 'Buat', $r->user()->id, null, $detail + ['class_ids' => $classes]);
            if ($kind === 'schedules') {
                if ($data['status'] !== 'published') {
                    $this->cancelSessions($id, $r->user()->id);
                }
                $this->scheduleEvents($id, $data, $old?->status === 'published');
            }
            if ($kind === 'attendance' && $data['start_at']->lte(now())) {
                Attendance::open(Attendance::locked($id), $r->user()->id);
            }
        });

        return response()->noContent();
    }

    private function scheduleEvents(int $id, array $data, bool $wasPublished): void
    {
        DB::table('academic_notifications')->where('entry_id', $id)->where('event', 'reminder')->whereNull('cancelled_at')->update(['cancelled_at' => now()]);
        $event = ['entry_id' => $id, 'version' => $data['version']];
        if ($wasPublished || $data['status'] === 'published') {
            DB::table('academic_notifications')->insert($event + ['event' => $data['status'] === 'published' ? 'updated' : 'cancelled', 'available_at' => now()]);
        }
        if ($data['status'] === 'published' && $data['start_at']->isFuture()) {
            DB::table('academic_notifications')->insert($event + ['event' => 'reminder', 'available_at' => $data['start_at']->copy()->subMinutes(config('services.worker.schedule_minutes'))]);
        }
    }

    private function cancelSessions(int $id, int $actor): void
    {
        $sessions = DB::table('academic_entries')->where('schedule_id', $id)->whereIn('status', ['scheduled', 'open'])->lockForUpdate()->get();
        foreach ($sessions as $s) {
            DB::table('academic_entries')->where('id', $s->id)->update(['status' => 'cancelled']);
            Attendance::event($s->id, 'Jadwal dibatalkan', $actor);
        }
    }

    public function archive(Request $r, int $id)
    {
        DB::transaction(function () use ($r, $id) {
            $old = DB::table('academic_entries')->whereNull('deleted_at')->lockForUpdate()->find($id) ?? abort(404);
            abort_if($old->kind === 'attendance' && $old->status === 'closed', 409, 'Sesi final harus dipertahankan.');
            if ($old->kind === 'schedules') {
                $this->cancelSessions($id, $r->user()->id);
                $this->scheduleEvents($id, ['status' => 'cancelled', 'version' => $old->version + 1], $old->status === 'published');
            }
            DB::table('academic_entries')->where('id', $id)->update(['deleted_at' => now(), 'status' => 'cancelled']);
            Attendance::event($id, 'Arsipkan', $r->user()->id);
        });

        return response()->noContent();
    }

    public function history(int $id)
    {
        $events = $this->page(DB::table('academic_events as e')->leftJoin('users as u', 'u.id', '=', 'e.actor_id')->where('entry_id', $id)->orderByDesc('e.id')->select('e.*', 'u.name'));
        foreach ($events['items'] as $event) {
            $event->detail = json_decode($event->detail);
        }

        return $events;
    }

    public function control(Request $r, int $id, string $action)
    {
        Attendance::sync();
        DB::transaction(function () use ($id, $action, $r) {
            $s = Attendance::locked($id);
            if ($action === 'open') {
                abort_unless($s->status === 'scheduled' && now()->lt($s->end_at), 409, 'Sesi tidak dapat dibuka.');
                Attendance::open($s, $r->user()->id);
            } else {
                abort_unless($action === 'close' && $s->status === 'open', 409, 'Sesi tidak aktif.');
                Attendance::close($s, $r->user()->id);
            }
        });

        return response()->noContent();
    }

    public function roster(Request $r, int $id)
    {
        Attendance::sync();
        abort_unless($this->scope($r->user(), 'attendance')->find($id), 404);
        $rows = $this->page(DB::table('attendance_records as a')->join('users as u', 'u.id', '=', 'a.student_id')->where('a.session_id', $id)
            ->when(! $r->user()->isAdmin(), fn ($q) => $q->where('student_id', $r->user()->id))
            ->select('a.*', 'u.name')->orderBy('u.name')->orderBy('a.id'));
        foreach ($rows['items'] as $row) {
            unset($row->path);
        }

        return $rows;
    }

    public function participate(Request $r, int $id, string $action)
    {
        abort_if($r->user()->isAdmin(), 403);
        Attendance::sync();
        DB::transaction(function () use ($r, $id, $action) {
            $s = Attendance::locked($id);
            $row = DB::table('attendance_records')->where('session_id', $id)->where('student_id', $r->user()->id)->lockForUpdate()->first() ?? abort(404);
            $time = now()->startOfSecond();
            abort_unless($s->status === 'open' && $time->lt($s->end_at), 409, 'Sesi sudah ditutup.');
            if ($action === 'check-in' && $row->checked_at) {
                return;
            }
            abort_if($row->result || $row->decision === 'pending', 409, 'Presensi atau permohonan sudah tercatat.');
            if ($action === 'check-in') {
                $data = ['checked_at' => $time, 'result' => $s->cutoff_at && $time->gt($s->cutoff_at) ? 'terlambat' : 'hadir'];
            } else {
                abort_if($row->decision, 409, 'Permohonan sudah diproses.');
                $data = $r->validate(['reason' => 'required|in:izin,sakit', 'note' => 'required|string|max:1000']) + ['decision' => 'pending'] + $this->upload($r);
            }
            DB::table('attendance_records')->where('id', $row->id)->update($data);
            Attendance::event($id, $action, $r->user()->id, $row->id, ['status' => $data['result'] ?? $data['reason']]);
        });

        return response()->noContent();
    }

    public function review(Request $r, int $id)
    {
        $input = $r->validate(['action' => 'required|in:approve,reject,correct', 'result' => 'required_if:action,correct|in:hadir,terlambat,izin,sakit,alfa', 'note' => 'required_if:action,correct|nullable|string|max:1000']);
        Attendance::sync();
        DB::transaction(function () use ($input, $r, $id) {
            $session = DB::table('attendance_records')->where('id', $id)->value('session_id') ?? abort(404);
            $s = Attendance::locked($session);
            abort_unless(in_array($s->status, ['open', 'closed']), 409);
            $row = DB::table('attendance_records')->lockForUpdate()->find($id);
            $action = $input['action'];
            if ($action === 'correct') {
                abort_if($row->decision === 'pending', 409, 'Proses permohonan terlebih dahulu.');
                $data = ['result' => $input['result']];
            } else {
                abort_unless($row->decision === 'pending', 409, 'Permohonan sudah diproses.');
                $data = $action === 'approve' ? ['decision' => 'approved', 'result' => $row->reason] : ['decision' => 'rejected', 'result' => $s->status === 'closed' ? 'alfa' : null];
            }
            $data['review_note'] = $input['note'] ?? null;
            DB::table('attendance_records')->where('id', $id)->update($data);
            Attendance::event($session, $action, $r->user()->id, $id, ['student_id' => $row->student_id, 'before' => $row->result, 'after' => $data['result'], 'note' => $data['review_note']]);
        });

        return response()->noContent();
    }

    public function attachment(Request $r, int $id)
    {
        return $this->download($this->scope($r->user(), 'announcements')->find($id) ?? abort(404));
    }

    public function proof(Request $r, int $id)
    {
        $row = DB::table('attendance_records')->find($id) ?? abort(404);
        abort_unless($r->user()->isAdmin() || $row->student_id === $r->user()->id, 404);

        return $this->download($row);
    }

    private function download(object $row)
    {
        $disk = Storage::disk('local');
        abort_unless($row->path && $disk->exists($row->path), 404);

        return $disk->download($row->path, $row->filename, ['X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }
}

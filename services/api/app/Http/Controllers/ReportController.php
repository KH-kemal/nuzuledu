<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ReportController
{
    private function owned(Request $r)
    {
        return DB::table('report_jobs')->where('owner_id', $r->user()->id);
    }

    public function index(Request $r)
    {
        $r->validate(['page' => 'integer|min:1']);
        $page = $this->owned($r)->orderByDesc('id')->simplePaginate(15, ['id', 'format', 'kind', 'status', 'created_at', 'expires_at', 'error', 'filters']);
        foreach ($page as $row) {
            $row->filters = json_decode($row->filters);
            if ($row->expires_at && now()->gte($row->expires_at)) {
                $row->status = 'expired';
            }
        }

        return ['items' => $page->items(), 'more' => $page->hasMorePages()];
    }

    public function store(Request $r)
    {
        $data = $r->validate([
            'kind' => 'required|in:students,materials,assignments,grades,attendance,progress', 'format' => 'required|in:csv,xlsx', 'request_key' => 'required|uuid',
            'class_id' => ['sometimes', 'integer', Rule::exists('classes', 'id')->whereNull('deleted_at')],
            'student_id' => ['sometimes', 'integer', Rule::exists('users', 'id')->where('role', 'student')->whereNull('deleted_at')],
            'chapter_id' => ['sometimes', 'integer', 'prohibited_if:kind,students,attendance', Rule::exists('learning_items', 'id')->where('kind', 'chapters')->whereNull('deleted_at')],
            'from' => 'sometimes|date_format:Y-m-d|prohibited_if:kind,progress', 'to' => 'sometimes|date_format:Y-m-d|prohibited_if:kind,progress',
        ]);
        if (isset($data['from'],$data['to'])) {
            abort_if($data['from'] > $data['to'], 422, 'Rentang tanggal tidak valid.');
        }
        $filters = array_diff_key($data, array_flip(['kind', 'format', 'request_key']));
        $added = DB::table('report_jobs')->insertOrIgnore(['owner_id' => $r->user()->id, 'kind' => $data['kind'], 'format' => $data['format'], 'request_key' => $data['request_key'], 'filters' => json_encode($filters), 'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
        $row = $this->owned($r)->where('request_key', $data['request_key'])->first() ?? abort(409);
        abort_if($row->kind !== $data['kind'] || $row->format !== $data['format'] || json_decode($row->filters, true) != $filters, 409, 'Kunci permintaan telah digunakan.');
        if ($added) {
            $this->enqueue($row->id);
        }

        return response()->noContent(202);
    }

    private function enqueue(int $id): void
    {
        try {
            GenerateReport::dispatch($id);
        } catch (\Throwable $e) {
            DB::table('report_jobs')->where('id', $id)->update(['status' => 'failed', 'error' => 'Antrean tidak tersedia.']);
            abort(503, 'Antrean tidak tersedia.');
        }
    }

    public function retry(Request $r, int $id)
    {
        abort_unless($this->owned($r)->where('id', $id)->where('status', 'failed')->update(['status' => 'queued', 'updated_at' => now(), 'error' => null]), 409, 'Laporan tidak dapat diulang.');
        $this->enqueue($id);

        return response()->noContent(202);
    }

    public function download(Request $r, int $id)
    {
        $row = $this->owned($r)->where('status', 'completed')->where('expires_at', '>', now())->find($id) ?? abort(404);
        $disk = Storage::disk('exports');
        abort_unless($row->path && $disk->exists($row->path), 404);

        return $disk->download($row->path, 'NuzulEdu-'.$row->kind.'-'.$id.'.'.$row->format, ['X-Content-Type-Options' => 'nosniff']);
    }
}

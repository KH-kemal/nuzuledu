<?php

namespace App\Http\Controllers;

use App\Models\AccountEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SettingsController
{
    public function site()
    {
        $row = DB::table('site_settings')->latest('id')->first();

        return ['name' => $row->name ?? 'NuzulEdu', 'subject' => $row->subject ?? null, 'teacher' => $row->teacher ?? null, 'logo' => ($row->logo ?? null) ? '/api/v1/site/logo?v='.$row->id : null];
    }

    public function logo()
    {
        $path = DB::table('site_settings')->latest('id')->value('logo');
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-cache']);
    }

    public function update(Request $r)
    {
        $data = $r->validate(['name' => 'required|string|max:50', 'teacher' => 'nullable|string|max:120', 'subject' => 'nullable|string|max:120', 'logo' => 'nullable|image|mimetypes:image/jpeg,image/png,image/webp|max:2048|dimensions:max_width=2048,max_height=2048']);
        $logo = $r->boolean('remove_logo') ? null : DB::table('site_settings')->latest('id')->value('logo');
        if ($r->hasFile('logo')) {
            $logo = $r->file('logo')->store('site', 'local');
            abort_unless($logo, 503);
        }
        $data['logo'] = $logo;
        DB::table('site_settings')->insert($data + ['actor_id' => $r->user()->id, 'created_at' => now()]);

        return response()->noContent();
    }

    public function preferences(Request $r)
    {
        $data = $r->validate(['theme' => 'required|in:light,dark', 'reduced_motion' => 'required|boolean']);
        DB::transaction(function () use ($r, $data) {
            $r->user()->forceFill($data)->save();
            AccountEvent::record($r->user(), $r->user(), 'preferences_updated');
        });

        return response()->noContent();
    }
}

<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\DB;

trait AcademicScope
{
    private function visible(User $user, string $kind)
    {
        $q = DB::table('learning_items')->whereNull('deleted_at')->where('kind', $kind);
        if ($user->isAdmin()) {
            return $q;
        }
        $target = DB::table('learning_targets')->select('item_id');
        $q->where('status', 'published')->where('publish_at', '<=', now())
            ->where(fn ($b) => $b->whereNotIn('id', clone $target)->orWhereIn('id', $target->whereIn('class_id', $user->classes()->select('classes.id')->reorder())));
        if ($kind !== 'chapters') {
            $q->where(fn ($b) => $b->whereNull('chapter_id')->orWhereIn('chapter_id', $this->visible($user, 'chapters')->select('id')));
        }
        if ($kind === 'assignments') {
            $q->where(fn ($b) => $b->whereNull('material_id')->orWhereIn('material_id', $this->visible($user, 'materials')->select('id')));
        }

        return $q;
    }

    private function scope(User $u, string $kind)
    {
        abort_unless(in_array($kind, ['attendance', 'schedules', 'announcements']), 404);
        $q = DB::table('academic_entries')->where('kind', $kind)->whereNull('deleted_at');
        if ($u->isAdmin()) {
            return $q;
        }
        if ($kind === 'attendance') {
            return $q->whereIn('id', DB::table('attendance_records')->where('student_id', $u->id)->select('session_id'))->whereIn('status', ['open', 'closed']);
        }
        $targets = DB::table('academic_targets')->select('entry_id');
        $q->where('status', 'published')->where(fn ($b) => $b->whereNotIn('id', clone $targets)->orWhereIn('id', $targets->whereIn('class_id', $u->classes()->reorder()->select('classes.id'))));
        if ($kind === 'announcements') {
            $q->where('publish_at', '<=', now());
        }

        return $q;
    }
}

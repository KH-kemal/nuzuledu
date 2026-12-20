<?php

namespace App\Http\Controllers;

use App\Jobs\RequestAccountReset;
use App\Models\AccountEvent;
use App\Models\StudyClass;
use App\Models\User;
use App\Services\Worker;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ImportController
{
    private const HEADER = ['name', 'email', 'student_number', 'class'];

    public function import(Request $r)
    {
        $r->validate(['file' => 'required|file|max:2048|extensions:xlsx,csv', 'apply' => 'required|boolean']);
        $file = $r->file('file');
        $format = strtolower($file->getClientOriginalExtension());
        $mime = $file->getMimeType();
        $types = $format === 'xlsx' ? ['application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'] : ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel'];
        abort_unless(in_array($mime, $types, true), 422, 'Isi file tidak cocok dengan format.');
        try {
            $rows = json_decode(Worker::call('sheets', ['format' => $format, 'data' => base64_encode($file->get())], 10), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            abort(422, 'Berkas tidak dapat dibaca. Periksa format template, batas 500 siswa, atau ketersediaan worker.');
        }
        abort_unless(is_array($rows) && array_shift($rows) === self::HEADER, 422, 'Gunakan kolom name,email,student_number,class sesuai template.');
        $groups = StudyClass::pluck('id', 'name');
        $emails = $numbers = [];
        $result = [];
        foreach ($rows as $i => $values) {
            $values = array_map('trim', $values);
            if (! array_filter($values, fn ($v) => $v !== '')) {
                continue;
            }
            [$name,$email,$number,$class] = array_pad($values, 4, '');
            $email = mb_strtolower($email);
            $data = ['name' => $name, 'email' => $email, 'student_number' => $number === '' ? null : $number];
            $errors = Validator::make($data, ['name' => 'required|string|max:120', 'email' => 'required|email|max:254', 'student_number' => 'nullable|string|max:40'])->errors()->all();
            if (count($values) > 4) {
                $errors[] = 'Kolom berlebih.';
            }
            if ($class !== '' && ! $groups->has($class)) {
                $errors[] = 'Kelas tidak ditemukan.';
            }
            if (isset($emails[$email]) || User::withTrashed()->whereRaw('lower(email) = ?', [$email])->exists()) {
                $errors[] = 'Email duplikat.';
            }
            if ($number !== '' && (isset($numbers[$number]) || User::withTrashed()->where('student_number', $number)->exists())) {
                $errors[] = 'Nomor siswa duplikat.';
            }
            $status = 'invalid';
            if (! $errors) {
                $emails[$email] = true;
                if ($number !== '') {
                    $numbers[$number] = true;
                }
                $status = 'ready';
                if ($r->boolean('apply')) {
                    try {
                        $student = DB::transaction(function () use ($data, $groups, $class, $r) {
                            $student = new User($data + ['password' => Str::random(48)]);
                            $student->role = User::STUDENT;
                            $student->active = true;
                            $student->save();
                            if ($class !== '') {
                                $student->classes()->attach(StudyClass::lockForUpdate()->findOrFail($groups[$class]));
                            }
                            AccountEvent::record($student, $r->user(), 'created');

                            return $student;
                        });
                        $status = 'created';
                        if (! RequestAccountReset::enqueue($student->email, $student->id)) {
                            $errors[] = 'Akun dibuat. Kirim ulang tautan dari detail siswa.';
                        }
                    } catch (UniqueConstraintViolationException) {
                        $status = 'invalid';
                        $errors[] = 'Akun sudah ada.';
                    }
                }
            }
            $result[] = ['row' => $i + 2, 'class' => $class, 'status' => $status, 'errors' => $errors] + $data;
        }

        return ['items' => $result];
    }
}

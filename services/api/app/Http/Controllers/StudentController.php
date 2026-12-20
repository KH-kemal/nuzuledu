<?php

namespace App\Http\Controllers;

use App\Http\Requests\IdentityInput;
use App\Http\Resources\StudentResource;
use App\Jobs\RequestAccountReset;
use App\Models\AccountEvent;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'active' => ['sometimes', Rule::in(['0', '1'])],
            'class_id' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = $this->students()->with('classes')->orderBy('name')->orderBy('id');
        if (($filters['q'] ?? '') !== '') {
            $pattern = '%'.$filters['q'].'%';
            $query->where(fn (Builder $search) => $search->whereLike('name', $pattern)
                ->orWhereLike('email', $pattern)->orWhereLike('student_number', $pattern));
        }
        if (isset($filters['active'])) {
            $query->where('active', $request->boolean('active'));
        }
        if (isset($filters['class_id'])) {
            $query->whereHas('classes', fn (Builder $classes) => $classes->whereKey($filters['class_id']));
        }

        return StudentResource::collection($query->paginate(15)->withQueryString());
    }

    public function store(Request $request): JsonResponse
    {
        $input = $this->validateInput($request);
        $student = $this->write(function () use ($request, $input) {
            $student = new User(Arr::except($input, ['class_ids', 'active']) + ['password' => Str::random(48)]);
            $student->role = User::STUDENT;
            $student->active = true;
            $student->save();
            $this->syncClasses($student, $input['class_ids'] ?? []);
            AccountEvent::record($student, $request->user(), 'created');

            return $student;
        });

        $queued = RequestAccountReset::enqueue($student->email, $student->id);

        return $this->detail($student)->additional(['invitation_queued' => $queued])->response()->setStatusCode(201);
    }

    public function show(int $id): StudentResource
    {
        return $this->detail($this->students()->findOrFail($id));
    }

    public function update(Request $request, int $id): StudentResource
    {
        $student = $this->write(function () use ($request, $id) {
            $student = $this->students()->lockForUpdate()->findOrFail($id);
            $input = $this->validateInput($request, $student);
            $student->fill(Arr::except($input, ['class_ids', 'active']));
            if (isset($input['active'])) {
                $student->active = $input['active'];
            }
            $changedStatus = $student->isDirty('active');
            $changedEmail = $student->isDirty('email');
            if ($changedEmail || ($changedStatus && ! $student->active)) {
                DB::table(config('auth.passwords.users.table'))->where('email', $student->getOriginal('email'))->delete();
                $student->session_version++;
            }
            $changed = $student->isDirty();
            $student->save();
            $classesChanged = array_key_exists('class_ids', $input) && $this->syncClasses($student, $input['class_ids']);

            if ($changed || $classesChanged) {
                $action = $changedStatus ? ($student->active ? 'activated' : 'deactivated') : 'updated';
                AccountEvent::record($student, $request->user(), $action);
            }

            return $student;
        });

        return $this->detail($student);
    }

    public function destroy(Request $request, int $id): Response
    {
        DB::transaction(function () use ($request, $id) {
            $student = $this->students()->lockForUpdate()->findOrFail($id);
            $student->active = false;
            $student->session_version++;
            $student->save();
            Password::deleteToken($student);
            AccountEvent::record($student, $request->user(), 'archived');
            $student->delete();
        });

        return response()->noContent();
    }

    public function requestReset(Request $request, int $id): Response
    {
        $student = $this->students()->findOrFail($id);
        abort_unless($student->active, 409, 'Aktifkan akun sebelum mengirim tautan reset.');
        abort_unless(RequestAccountReset::enqueue($student->email, $student->id), 503);
        AccountEvent::record($student, $request->user(), 'reset_requested');

        return response()->noContent(202);
    }

    private function students(): Builder
    {
        return User::where('role', User::STUDENT);
    }

    private function detail(User $student): StudentResource
    {
        return new StudentResource($student->load([
            'classes',
            'accountEvents' => fn ($events) => $events->with('actor')->latest('id')->limit(50),
        ]));
    }

    private function validateInput(Request $request, ?User $student = null): array
    {
        $fields = ['name', 'email', 'student_number', 'bio', 'class_ids'];
        if ($student !== null) {
            $fields[] = 'active';
        }
        IdentityInput::only($request, $fields);
        if (is_string($email = $request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }

        $required = $student === null ? 'required' : 'sometimes';
        $number = Rule::unique('users', 'student_number');
        if ($student !== null) {
            $number->ignore($student);
        }
        $input = $request->validate([
            'name' => [$required, 'required', 'string', 'max:120'],
            'email' => [$required, 'required', 'email', 'max:254'],
            'student_number' => ['sometimes', 'nullable', 'string', 'max:40', $number],
            'bio' => ['sometimes', 'nullable', 'string', 'max:500'],
            'active' => ['sometimes', 'boolean'],
            'class_ids' => ['sometimes', 'array', 'max:20'],
            'class_ids.*' => ['integer', 'min:1', 'distinct'],
        ]);
        if (isset($input['email'])) {
            $matches = User::withTrashed()->whereRaw('LOWER(email) = ?', [$input['email']]);
            if ($student !== null) {
                $matches->whereKeyNot($student->id);
            }
            if ($matches->exists()) {
                throw ValidationException::withMessages(['email' => 'Email sudah terdaftar.']);
            }
        }

        return $input;
    }

    private function syncClasses(User $student, array $ids): bool
    {
        $ids = array_map(intval(...), $ids);
        $classes = StudyClass::whereKey($ids)->orderBy('id')->lockForUpdate()->get(['id']);
        if ($classes->count() !== count($ids)) {
            throw ValidationException::withMessages(['class_ids' => 'Salah satu kelas tidak tersedia.']);
        }
        $changes = $student->classes()->sync($ids);

        return $changes['attached'] !== [] || $changes['detached'] !== [];
    }

    private function write(callable $callback): User
    {
        try {
            return DB::transaction($callback);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Email atau identitas siswa sudah terdaftar.']);
        }
    }
}

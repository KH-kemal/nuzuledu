<?php

namespace App\Http\Controllers;

use App\Http\Resources\ClassResource;
use App\Models\StudyClass;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudyClassController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ClassResource::collection(StudyClass::withCount('students')->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $class = $this->save($request, new StudyClass);

        return (new ClassResource($class))->response()->setStatusCode(201);
    }

    public function update(Request $request, int $id): ClassResource
    {
        $class = DB::transaction(fn () => $this->save($request, StudyClass::lockForUpdate()->findOrFail($id)));

        return new ClassResource($class);
    }

    public function destroy(int $id): Response
    {
        DB::transaction(function () use ($id) {
            $class = StudyClass::lockForUpdate()->findOrFail($id);
            abort_if($class->students()->exists(), 409, 'Pindahkan siswa dari kelas ini sebelum mengarsipkannya.');
            $class->delete();
        });

        return response()->noContent();
    }

    private function save(Request $request, StudyClass $class): StudyClass
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:80']]);

        try {
            $class->fill($input)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama kelas sudah digunakan.']);
        }

        return $class->loadCount('students');
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Resources\AuthorizedPickupResource;
use App\Models\AuthorizedPickup;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthorizedPickupController extends Controller
{
    public function store(Request $request, string $studentId): JsonResponse
    {
        $student = Student::query()->findOrFail($studentId);

        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'relationship' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:20'],
            'id_document' => ['nullable', 'string', 'max:50'],
        ]);

        $pickup = AuthorizedPickup::query()->create([
            'student_id' => $student->id,
            'name' => data_get($input, 'name'),
            'relationship' => data_get($input, 'relationship'),
            'phone' => data_get($input, 'phone'),
            'id_document' => data_get($input, 'id_document'),
            'active' => true,
        ]);

        return AuthorizedPickupResource::make($pickup)->response()->setStatusCode(201);
    }

    public function destroy(string $id): Response
    {
        $pickup = AuthorizedPickup::query()->findOrFail($id);
        $pickup->update(['active' => false]);

        return response()->noContent();
    }
}

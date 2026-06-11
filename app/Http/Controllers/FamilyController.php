<?php

namespace App\Http\Controllers;

use App\Models\Family;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FamilyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'q' => ['nullable', 'string'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $families = Family::query()
            ->withCount('students')
            ->with('guardians')
            ->when(data_get($input, 'q'), fn ($q, $search) => $q->where('name', 'ilike', "%{$search}%"))
            ->orderBy('name')
            ->paginate((int) data_get($input, 'per_page', 15));

        return $this->data([
            'items' => $families->map(fn (Family $family) => [
                'id' => $family->id,
                'name' => $family->name,
                'students_count' => $family->students_count,
                'guardians' => $family->guardians->map(fn ($g) => [
                    'id' => $g->id,
                    'name' => $g->name,
                    'phone' => $g->phone,
                    'is_primary' => $g->is_primary,
                ]),
            ]),
            'total' => $families->total(),
            'page' => $families->currentPage(),
            'per_page' => $families->perPage(),
        ]);
    }
}

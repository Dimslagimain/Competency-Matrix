<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Skill;
use App\Support\AppSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TaskDimensionController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'dimensions' => $this->buildDimensionSummary(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $request->user()->isAdmin() && ! $request->user()->isHC()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:50',
        ]);

        $name = trim($validated['name']);
        if ($name === '') {
            return response()->json(['message' => 'Nama dimensi tugas tidak boleh kosong.'], 422);
        }

        $current = AppSettings::taskDimensions();
        foreach ($current as $existing) {
            if (strcasecmp($existing, $name) === 0) {
                return response()->json(['message' => 'Dimensi tugas "'.$existing.'" sudah ada.'], 422);
            }
        }

        $current[] = $name;
        AppSettings::saveTaskDimensions($current);

        return response()->json([
            'message' => 'Dimensi tugas berhasil ditambahkan.',
            'dimensions' => $this->buildDimensionSummary(),
        ], 201);
    }

    public function reorder(Request $request): JsonResponse
    {
        if (! $request->user()->isAdmin() && ! $request->user()->isHC()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'dimensions' => 'required|array',
            'dimensions.*' => 'required|string|max:50',
        ]);

        AppSettings::saveTaskDimensions($validated['dimensions']);

        return response()->json([
            'message' => 'Urutan dimensi tugas berhasil disimpan.',
            'dimensions' => $this->buildDimensionSummary(),
        ]);
    }

    public function rename(Request $request): JsonResponse
    {
        if (! $request->user()->isAdmin() && ! $request->user()->isHC()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'old_name' => 'required|string|max:50',
            'new_name' => 'required|string|max:50',
        ]);

        $oldName = trim($validated['old_name']);
        $newName = trim($validated['new_name']);

        if ($newName === '') {
            return response()->json(['message' => 'Nama dimensi tugas baru tidak boleh kosong.'], 422);
        }

        $current = AppSettings::taskDimensions();
        foreach ($current as $existing) {
            if (strcasecmp($existing, $oldName) !== 0 && strcasecmp($existing, $newName) === 0) {
                return response()->json(['message' => 'Dimensi tugas "'.$existing.'" sudah ada.'], 422);
            }
        }

        $updatedSkills = 0;

        DB::transaction(function () use ($oldName, $newName, $current, &$updatedSkills) {
            $updatedSkills = Skill::where('task_dimension', $oldName)
                ->update(['task_dimension' => $newName]);

            $updatedList = array_map(
                fn (string $dim) => $dim === $oldName ? $newName : $dim,
                $current
            );

            if (! in_array($newName, $updatedList, true)) {
                $updatedList[] = $newName;
            }

            AppSettings::saveTaskDimensions($updatedList);
        });

        return response()->json([
            'message' => 'Dimensi tugas berhasil diubah.',
            'updated_skills' => $updatedSkills,
            'dimensions' => $this->buildDimensionSummary(),
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        if (! $request->user()->isAdmin() && ! $request->user()->isHC()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:50',
        ]);

        $name = trim($validated['name']);
        $current = AppSettings::taskDimensions();

        DB::transaction(function () use ($name, $current) {
            Skill::where('task_dimension', $name)
                ->update(['task_dimension' => null]);

            $filtered = array_values(array_filter(
                $current,
                fn (string $dim) => $dim !== $name
            ));

            AppSettings::saveTaskDimensions($filtered);
        });

        return response()->json([
            'message' => 'Dimensi tugas berhasil dihapus.',
            'dimensions' => $this->buildDimensionSummary(),
        ]);
    }

    /**
     * @return array<int, array{name: string, skills_count: int}>
     */
    private function buildDimensionSummary(): array
    {
        $counts = Skill::query()
            ->selectRaw('task_dimension, COUNT(*) as total')
            ->whereNotNull('task_dimension')
            ->where('task_dimension', '!=', '')
            ->groupBy('task_dimension')
            ->pluck('total', 'task_dimension');

        return array_map(
            fn (string $dim) => [
                'name' => $dim,
                'skills_count' => (int) ($counts[$dim] ?? 0),
            ],
            AppSettings::taskDimensions()
        );
    }
}

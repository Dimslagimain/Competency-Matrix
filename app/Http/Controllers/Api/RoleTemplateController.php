<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoleTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleTemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = RoleTemplate::with('skill');
        if ($request->filled('job_role')) {
            $query->where('job_role', $request->string('job_role')->toString());
        }

        return response()->json($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        if (! $request->user()->isAdmin() && ! $request->user()->isHC()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'job_role' => 'required|string|max:100',
            'skill_id' => 'required|exists:skills,id',
            'default_target' => 'required|integer|between:1,4',
        ]);

        $template = RoleTemplate::updateOrCreate(
            ['job_role' => $validated['job_role'], 'skill_id' => $validated['skill_id']],
            ['default_target' => $validated['default_target']]
        );

        return response()->json($template, 201);
    }

    public function destroy(Request $request, RoleTemplate $roleTemplate): JsonResponse
    {
        if (! $request->user()->isAdmin() && ! $request->user()->isHC()) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $roleTemplate->delete();

        return response()->json(['message' => 'Template deleted.']);
    }
}

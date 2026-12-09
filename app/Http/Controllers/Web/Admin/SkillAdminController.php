<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Skill;
use App\Models\Unit;
use App\Support\AppSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SkillAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (! $user->isAdmin() && ! $user->isHC() && ! $user->isManager()) {
            abort(403);
        }

        $query = Skill::with('unit');

        if ($request->filled('unit_id')) {
            $query->where('unit_id', $request->integer('unit_id'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->string('category')->toString());
        }

        if ($request->filled('search')) {
            $term = $request->string('search')->toString();
            $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"));
        }

        $skills = $query->orderBy('unit_id')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->paginate(50)
            ->withQueryString();

        $units = Unit::orderBy('code')->get(['id', 'code', 'name']);
        $categories = Skill::whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return Inertia::render('Admin/Skills', [
            'skills' => $skills,
            'units' => $units,
            'categories' => $categories,
            'dimensions' => AppSettings::taskDimensions(),
            'filters' => $request->only(['unit_id', 'category', 'search']),
        ]);
    }
}

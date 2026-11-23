<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Skill;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SkillController extends Controller
{
    public function show(Request $request, Skill $skill): Response
    {
        return Inertia::render('Skill/Show', [
            'skill_id' => $skill->id,
            'auth_user' => [
                'id' => $request->user()->id,
                'name' => $request->user()->name,
                'email' => $request->user()->email,
                'role' => $request->user()->role,
                'employee_id' => $request->user()->employee_id,
            ],
        ]);
    }
}

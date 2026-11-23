<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (! $user->isAdmin() && ! $user->isHC() && ! $user->isManager()) {
            abort(403);
        }

        $units = $user->isManager()
            ? $user->unitAccess()->get(['units.id', 'code', 'name'])
            : Unit::all(['id', 'code', 'name']);

        return Inertia::render('AuditLog/Index', [
            'units' => $units,
            'auth_user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'employee_id' => $user->employee_id,
            ],
        ]);
    }
}

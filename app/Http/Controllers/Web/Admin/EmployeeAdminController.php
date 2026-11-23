<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Unit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        if (! $user->isAdmin() && ! $user->isHC()) {
            abort(403);
        }

        $query = Employee::with('unit');

        if ($request->filled('unit_id')) {
            $query->where('unit_id', $request->integer('unit_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('search')) {
            $term = $request->string('search')->toString();
            $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('nik', 'like', "%{$term}%"));
        }

        $employees = $query->orderBy('name')
            ->paginate(50)
            ->withQueryString();

        $units = Unit::orderBy('code')->get(['id', 'code', 'name']);

        return Inertia::render('Admin/Employees', [
            'employees' => $employees,
            'units' => $units,
            'filters' => $request->only(['unit_id', 'status', 'search']),
        ]);
    }
}

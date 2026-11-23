<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeController extends Controller
{
    public function show(Request $request, Employee $employee): Response
    {
        return Inertia::render('Employee/Show', [
            'employee_id' => $employee->id,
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

<?php

namespace App\Http\Controllers\Api;

use App\Exports\MatrixExport;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ExportController extends Controller
{
    public function exportMatrix(Request $request)
    {
        $user = $request->user();
        $unitId = $request->integer('unit_id');

        if (! $user->hasUnitAccess($unitId)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return Excel::download(new MatrixExport($unitId), "matrix-unit-{$unitId}.xlsx");
    }
}

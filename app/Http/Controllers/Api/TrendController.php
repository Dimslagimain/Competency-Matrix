<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Snapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrendController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $unitId = $request->integer('unit_id');

        if (! $user->hasUnitAccess($unitId)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $query = Snapshot::where('unit_id', $unitId)->orderBy('snapshot_date');

        if ($request->filled('from')) {
            $query->where('snapshot_date', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->where('snapshot_date', '<=', $request->date('to'));
        }

        $snapshots = $query->get();

        return response()->json([
            'unit_id' => $unitId,
            'snapshots' => $snapshots,
        ]);
    }
}

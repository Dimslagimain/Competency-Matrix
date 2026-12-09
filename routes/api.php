<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\GoogleFormSyncController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\MatrixController;
use App\Http\Controllers\Api\RoleTemplateController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\SkillController;
use App\Http\Controllers\Api\SnapshotController;
use App\Http\Controllers\Api\TaskDimensionController;
use App\Http\Controllers\Api\TrendController;
use App\Http\Controllers\Api\UnitController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    // Current user info
    Route::get('/user', function (Request $request) {
        return $request->user()->load('employee');
    });

    // PRD §10: Core API Endpoints
    Route::get('/dashboard', DashboardController::class);
    Route::get('/matrix/cabin-sheet', [MatrixController::class, 'cabinSheet']);
    Route::get('/matrix', [MatrixController::class, 'index']);
    Route::patch('/assessments/{assessment}', [MatrixController::class, 'update']);
    Route::post('/assessments/bulk', [MatrixController::class, 'bulk']);

    // Master data & details
    Route::apiResource('units', UnitController::class);
    Route::apiResource('employees', EmployeeController::class);
    Route::post('/employees/{employee}/verify', [EmployeeController::class, 'verify']);
    Route::apiResource('skills', SkillController::class);
    Route::get('/task-dimensions', [TaskDimensionController::class, 'index']);
    Route::post('/task-dimensions', [TaskDimensionController::class, 'store']);
    Route::put('/task-dimensions/reorder', [TaskDimensionController::class, 'reorder']);
    Route::patch('/task-dimensions/rename', [TaskDimensionController::class, 'rename']);
    Route::delete('/task-dimensions', [TaskDimensionController::class, 'destroy']);
    Route::apiResource('role-templates', RoleTemplateController::class)->only(['index', 'store', 'destroy']);

    // Import & Export
    Route::post('/import/preview', [ImportController::class, 'preview']);
    Route::post('/import/commit', [ImportController::class, 'commit']);
    Route::get('/export/matrix.xlsx', [ExportController::class, 'exportMatrix']);

    // Trends & Snapshots
    Route::get('/trends', [TrendController::class, 'index']);
    Route::get('/trend', [TrendController::class, 'index']);
    Route::post('/snapshots', [SnapshotController::class, 'store']);

    // Audit Log
    Route::get('/audit-log', [AuditLogController::class, 'index']);
    Route::delete('/audit-log', [AuditLogController::class, 'clear']);

    // Settings
    Route::get('/settings', [SettingController::class, 'index']);
    Route::patch('/settings', [SettingController::class, 'update']);

    // Google Form Sync
    Route::post('/sync/google-form', [GoogleFormSyncController::class, 'sync']);
    Route::post('/sync/google-form/approve', [GoogleFormSyncController::class, 'approve']);
    Route::post('/sync/google-form/auto', [GoogleFormSyncController::class, 'autoSync']);

    // User management (admin only)
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::patch('/users/{user}', [UserController::class, 'update']);
    Route::delete('/users/{user}', [UserController::class, 'destroy']);
});

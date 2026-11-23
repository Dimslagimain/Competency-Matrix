<?php

use App\Http\Controllers\Web\Admin\EmployeeAdminController;
use App\Http\Controllers\Web\Admin\SettingAdminController;
use App\Http\Controllers\Web\Admin\SkillAdminController;
use App\Http\Controllers\Web\Admin\UnitAdminController;
use App\Http\Controllers\Web\AuditLogController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\EmployeeController;
use App\Http\Controllers\Web\MatrixController;
use App\Http\Controllers\Web\SkillController;
use App\Http\Controllers\Web\TrendController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/matrix', [MatrixController::class, 'index'])->name('matrix');
    Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
    Route::get('/skills/{skill}', [SkillController::class, 'show'])->name('skills.show');
    Route::get('/trends', [TrendController::class, 'index'])->name('trends.index');
    Route::get('/trend', [TrendController::class, 'index'])->name('trend.index');
    Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');

    // Admin routes (admin & HC only — enforced in controller)
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/units', [UnitAdminController::class, 'index'])->name('units.index');
        Route::get('/employees', [EmployeeAdminController::class, 'index'])->name('employees.index');
        Route::get('/skills', [SkillAdminController::class, 'index'])->name('skills.index');
        Route::get('/settings', [SettingAdminController::class, 'index'])->name('settings.index');
    });
});

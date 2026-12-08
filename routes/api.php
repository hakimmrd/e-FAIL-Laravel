<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FileRecordController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\AuthController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware(['auth:sanctum', 'active']);

// Search and list files

// Public (dev only, local environment): token login until SSO is ready
Route::post('/login', [AuthController::class, 'devLogin']);

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    // Search and list files (authenticated users only)
    Route::get('/files', [FileRecordController::class, 'index']);
    Route::get('/files/{id}/audit-trail', [FileRecordController::class, 'auditTrail']);
    Route::get('/files/{id}', [FileRecordController::class, 'show']);

    Route::post('/applications', [ApplicationController::class, 'store']);

    Route::get('/applications/my', [ApplicationController::class, 'myApplications']);

    Route::get('/applications/pending', [ApplicationController::class, 'pendingApplications']);
    Route::get('/applications/history', [ApplicationController::class, 'historyApplications']);

    Route::post('/applications/{id}/approve', [ApplicationController::class, 'approve']);

    Route::post('/applications/{id}/reject', [ApplicationController::class, 'reject']);

    Route::post('/applications/jilid', [ApplicationController::class, 'storeJilid']);

    Route::post('/applications/pinjaman', [ApplicationController::class, 'storeBorrowing']);
    Route::post('/applications/penutupan', [ApplicationController::class, 'storeClosure']);
    Route::post('/applications/pengemaskinian', [ApplicationController::class, 'storeUpdate']);
    Route::post('/applications/pemulangan', [ApplicationController::class, 'storeReturn']);
    Route::post('/applications/pemindahan', [ApplicationController::class, 'storeTransfer']);
    Route::get('/applications/all', [ApplicationController::class, 'allApplications']);

    // User Management (Pentadbir only)
    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::get('/users/{id}', [UserController::class, 'show']);
    Route::put('/users/{id}', [UserController::class, 'update']);
    Route::delete('/users/{id}', [UserController::class, 'destroy']);

});



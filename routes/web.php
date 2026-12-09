<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/api/auth/login', [AuthController::class, 'login']);
Route::post('/api/auth/logout', [AuthController::class, 'logout']);
Route::get('/api/auth/me', [AuthController::class, 'me']);

Route::middleware('staff.active')->group(function () {
    Route::post('/api/auth/reauthenticate', [AuthController::class, 'reauthenticate']);
});

Route::middleware(['staff.active', 'staff.admin'])->group(function () {
    Route::get('/api/users', [UserController::class, 'index']);
    Route::post('/api/users', [UserController::class, 'store']);
    Route::match(['put', 'patch'], '/api/users/{user}', [UserController::class, 'update']);
    Route::post('/api/users/{user}/reset-password', [UserController::class, 'resetPassword']);
    Route::delete('/api/users/{user}', [UserController::class, 'destroy']);
});

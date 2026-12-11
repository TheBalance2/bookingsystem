<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ClassroomController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DriverController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\FacilityController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\RequesterAuthController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/api/auth/login', [AuthController::class, 'login']);
Route::post('/api/auth/logout', [AuthController::class, 'logout']);
Route::get('/api/auth/me', [AuthController::class, 'me']);

Route::post('/api/requester/register', [RequesterAuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/api/requester/login', [RequesterAuthController::class, 'login']);
Route::post('/api/requester/logout', [RequesterAuthController::class, 'logout']);
Route::get('/api/requester/me', [RequesterAuthController::class, 'me']);

Route::middleware('requester.active')->group(function () {
    Route::match(['put', 'patch'], '/api/requester/profile', [RequesterAuthController::class, 'updateProfile']);
    Route::get('/api/requester/bookings', [PublicBookingController::class, 'requesterBookings']);
    Route::post('/api/requester/bookings', [PublicBookingController::class, 'store']);
    Route::post('/api/public/bookings', [PublicBookingController::class, 'store']);
    Route::post('/api/public/bookings/lookup-receipt', [PublicBookingController::class, 'lookupReceipt'])
        ->middleware('throttle:15,1,lookup-receipt');
    Route::post('/api/public/bookings/{booking}/receipt', [PublicBookingController::class, 'uploadReceipt'])
        ->whereNumber('booking')
        ->middleware('throttle:10,1,upload-receipt');
});

// Public catalog, schedule, approved PDF payload, symlink-free facility media, and settings read routes
Route::get('/api/public/schedule', [PublicBookingController::class, 'schedule']);
Route::get('/api/public/bookings/{booking}/approved-pdf', [PublicBookingController::class, 'approvedPdf'])
    ->whereNumber('booking');
Route::get('/api/facilities', [FacilityController::class, 'index']);
Route::get('/api/facilities/{facility}/images', [FacilityController::class, 'images']);
Route::get('/media/facilities/{filename}', [MediaController::class, 'show'])->where('filename', '.+');
Route::get('/api/classrooms', [ClassroomController::class, 'index']);
Route::get('/api/vehicles', [VehicleController::class, 'index']);
Route::get('/api/departments', [DepartmentController::class, 'index']);
Route::get('/api/equipments', [EquipmentController::class, 'index']);
Route::get('/api/settings/{key}', [SettingController::class, 'show'])
    ->whereIn('key', ['bookingId', 'signatories', 'system']);

Route::middleware('staff.active')->group(function () {
    Route::post('/api/auth/reauthenticate', [AuthController::class, 'reauthenticate']);

    Route::get('/api/bookings', [BookingController::class, 'index']);
    Route::post('/api/bookings/special', [BookingController::class, 'storeSpecial']);
    Route::match(['put', 'patch'], '/api/bookings/{booking}/status', [BookingController::class, 'updateStatus'])
        ->whereNumber('booking');
    Route::get('/api/bookings/{booking}/receipt', [BookingController::class, 'receipt'])
        ->whereNumber('booking');
    Route::get('/api/bookings/{booking}/letter-of-intent', [BookingController::class, 'letterOfIntent'])
        ->whereNumber('booking');

    Route::get('/api/drivers', [DriverController::class, 'index']);
    Route::match(['put', 'patch'], '/api/settings/signatories', [SettingController::class, 'updateSignatories']);
    Route::post('/api/activity-logs', [ActivityLogController::class, 'store']);
});

Route::middleware(['staff.active', 'staff.admin'])->group(function () {
    Route::get('/api/users', [UserController::class, 'index']);
    Route::post('/api/users', [UserController::class, 'store']);
    Route::match(['put', 'patch'], '/api/users/{user}', [UserController::class, 'update']);
    Route::post('/api/users/{user}/reset-password', [UserController::class, 'resetPassword']);
    Route::delete('/api/users/{user}', [UserController::class, 'destroy']);

    Route::post('/api/facilities', [FacilityController::class, 'store']);
    Route::match(['put', 'patch'], '/api/facilities/{facility}', [FacilityController::class, 'update']);
    Route::delete('/api/facilities/{facility}', [FacilityController::class, 'destroy']);

    Route::post('/api/classrooms', [ClassroomController::class, 'store']);
    Route::match(['put', 'patch'], '/api/classrooms/{classroom}', [ClassroomController::class, 'update']);
    Route::delete('/api/classrooms/{classroom}', [ClassroomController::class, 'destroy']);

    Route::post('/api/vehicles', [VehicleController::class, 'store']);
    Route::match(['put', 'patch'], '/api/vehicles/{vehicle}', [VehicleController::class, 'update']);
    Route::delete('/api/vehicles/{vehicle}', [VehicleController::class, 'destroy']);

    Route::post('/api/drivers', [DriverController::class, 'store']);
    Route::match(['put', 'patch'], '/api/drivers/{driver}', [DriverController::class, 'update']);
    Route::delete('/api/drivers/{driver}', [DriverController::class, 'destroy']);

    Route::post('/api/departments', [DepartmentController::class, 'store']);
    Route::match(['put', 'patch'], '/api/departments/{department}', [DepartmentController::class, 'update']);
    Route::delete('/api/departments/{department}', [DepartmentController::class, 'destroy']);

    Route::post('/api/equipments', [EquipmentController::class, 'store']);
    Route::match(['put', 'patch'], '/api/equipments/{equipment}', [EquipmentController::class, 'update']);
    Route::delete('/api/equipments/{equipment}', [EquipmentController::class, 'destroy']);

    Route::match(['put', 'patch'], '/api/settings/bookingId', [SettingController::class, 'updateBookingId']);
    Route::match(['put', 'patch'], '/api/settings/system', [SettingController::class, 'updateSystem']);

    Route::get('/api/activity-logs', [ActivityLogController::class, 'index']);
    Route::delete('/api/activity-logs/{monthKey}', [ActivityLogController::class, 'destroy']);
});

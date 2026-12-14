<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ClassroomController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DriverController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\FacilityController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\RateLimitController;
use App\Http\Controllers\RequesterAuthController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SystemBackupController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home']);
Route::get('/index.html', [PageController::class, 'home']);
Route::get('/booking', [PageController::class, 'booking']);
Route::get('/booking.html', [PageController::class, 'booking']);
Route::get('/portal', [PageController::class, 'portal']);
Route::get('/portal.html', [PageController::class, 'portal']);
Route::get('/admin', [PageController::class, 'admin']);
Route::get('/admin.html', [PageController::class, 'admin']);
Route::get('/dashboard', [PageController::class, 'dashboard']);
Route::get('/dashboard.html', [PageController::class, 'dashboard']);

Route::get('/api/csrf-token', function () {
    return response()->json(['csrfToken' => csrf_token()]);
});

Route::post('/api/auth/login', [AuthController::class, 'login']);
Route::post('/api/auth/logout', [AuthController::class, 'logout']);
Route::get('/api/auth/me', [AuthController::class, 'me']);

Route::post('/api/requester/register', [RequesterAuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('/api/requester/login', [RequesterAuthController::class, 'login']);
Route::post('/api/requester/logout', [RequesterAuthController::class, 'logout']);
Route::get('/api/requester/me', [RequesterAuthController::class, 'me']);
Route::post('/api/requester/resend-verification', [RequesterAuthController::class, 'resendVerification'])
    ->middleware('throttle:10,5');
Route::get('/requester/verify-email/{id}/{hash}', [RequesterAuthController::class, 'verifyEmail'])
    ->name('requester.verify-email')
    ->whereNumber('id')
    ->middleware('throttle:15,1');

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
    Route::post('/api/rate-limit', [RateLimitController::class, 'check']);
    Route::post('/api/rate-limit.php', [RateLimitController::class, 'check']);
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

// Guarded notification email endpoints (staff web guard or authenticated requester with single-use emailToken)
Route::post('/api/send-email', [EmailController::class, 'send']);
Route::post('/api/send-email.php', [EmailController::class, 'send']);

Route::middleware('staff.active')->group(function () {
    Route::post('/api/auth/reauthenticate', [AuthController::class, 'reauthenticate']);

    Route::get('/api/bookings', [BookingController::class, 'index']);
    Route::post('/api/bookings/special', [BookingController::class, 'storeSpecial']);
    Route::post('/api/bookings/purge-expired-denied', [BookingController::class, 'purgeExpiredDenied']);
    Route::match(['put', 'patch'], '/api/bookings/{booking}/status', [BookingController::class, 'updateStatus'])
        ->whereNumber('booking');
    Route::get('/api/bookings/{booking}/receipt', [BookingController::class, 'receipt'])
        ->whereNumber('booking');
    Route::get('/api/bookings/{booking}/letter-of-intent', [BookingController::class, 'letterOfIntent'])
        ->whereNumber('booking');

    Route::get('/api/drivers', [DriverController::class, 'index']);
    Route::match(['put', 'patch'], '/api/settings/signatories', [SettingController::class, 'updateSignatories']);
    Route::post('/api/activity-logs', [ActivityLogController::class, 'store']);
    Route::post('/api/system-backups/auto-check', [SystemBackupController::class, 'autoCheck']);
});

Route::middleware(['staff.active', 'staff.admin'])->group(function () {
    Route::post('/api/bookings/archive-year', [BookingController::class, 'archiveYear']);
    Route::post('/api/bookings/restore-archived', [BookingController::class, 'restoreArchived']);
    Route::post('/api/bookings/bulk-delete', [BookingController::class, 'bulkDelete']);
    Route::post('/api/bookings/restore-backup', [BookingController::class, 'restoreBackup']);
    Route::post('/api/bookings/{booking}/archive', [BookingController::class, 'archive'])
        ->whereNumber('booking');
    Route::delete('/api/bookings/{booking}', [BookingController::class, 'destroy'])
        ->whereNumber('booking');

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

    Route::get('/api/system-backups', [SystemBackupController::class, 'index']);
    Route::match(['put', 'patch'], '/api/system-backups/settings', [SystemBackupController::class, 'updateSettings']);
    Route::post('/api/system-backups/run', [SystemBackupController::class, 'runNow']);
    Route::post('/api/system-backups/inspect', [SystemBackupController::class, 'inspect']);
    Route::post('/api/system-backups/restore', [SystemBackupController::class, 'restore']);
    Route::get('/api/system-backups/{filename}/download', [SystemBackupController::class, 'download'])
        ->where('filename', '[A-Za-z0-9._-]+');
    Route::delete('/api/system-backups/{filename}', [SystemBackupController::class, 'destroy'])
        ->where('filename', '[A-Za-z0-9._-]+');
});

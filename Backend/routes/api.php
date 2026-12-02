<?php

use App\Http\Controllers\AccountSettingsController;
use App\Http\Controllers\AiModerationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookmarkController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\CommentLikeController;
use App\Http\Controllers\FollowController;
use App\Http\Controllers\ModerationController;
use App\Http\Controllers\ModerationUserController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ReactionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StaffAuthController;
use App\Http\Controllers\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| FaithNova RESTful API Routes
|--------------------------------------------------------------------------
|
| Organized into:
|  1. Public Routes (No authentication required)
|  2. Authenticated Routes (Requires Bearer token via Laravel Sanctum)
|  3. Moderation & Staff Routes (Requires 'admin' or 'moderator' RBAC role)
|
*/

// =========================================================================
// 1. PUBLIC ROUTES (Guests & Readers)
// =========================================================================

// Health check & Database connectivity status
Route::get('/status', function () {
    try {
        DB::connection()->getPdo();
        $dbStatus = 'connected';
        $databaseName = DB::connection()->getDatabaseName();
    } catch (Throwable $e) {
        $dbStatus = 'error: '.$e->getMessage();
        $databaseName = null;
    }

    return response()->json([
        'status' => 'success',
        'message' => 'FaithNova Backend API is running smoothly',
        'laravel_version' => app()->version(),
        'php_version' => PHP_VERSION,
        'database' => [
            'status' => $dbStatus,
            'name' => $databaseName,
            'driver' => config('database.default'),
        ],
        'timestamp' => now()->toISOString(),
    ]);
});

// Authentication (Registration & Login)
Route::prefix('auth')->group(function () {
    // Sign-up is two steps: details + emailed code, then the code confirms the email and creates the account.
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
    Route::post('/register/verify', [AuthController::class, 'verifyRegistration'])->middleware('throttle:10,1');
    Route::post('/register/resend', [AuthController::class, 'resendRegistrationCode'])->middleware('throttle:3,1');
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/google', [AuthController::class, 'google'])->middleware('throttle:10,1');

    // Moderation dashboard: password, then a Google Authenticator code, before a staff token is issued.
    Route::post('/staff/login', [StaffAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/staff/two-factor', [StaffAuthController::class, 'verify'])->middleware('throttle:10,1');
});

// Academic & Spiritual Categories (Public Browsing)
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/categories/{slug}/posts', [CategoryController::class, 'posts']);

// Posts Feed, Full-Text Search & Post Details
Route::get('/posts', [PostController::class, 'index']);
Route::get('/posts/search', [PostController::class, 'search']);
Route::get('/posts/{id}', [PostController::class, 'show']);

// Public Scholar / User Profiles & Published Portfolios
Route::get('/users/{username}', [UserController::class, 'show']);

// =========================================================================
// 2. AUTHENTICATED USER ROUTES (Requires Sanctum Token)
// =========================================================================
Route::middleware('auth:sanctum')->group(function () {

    // Identity & Session Management
    Route::prefix('auth')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
    Route::get('/user', [AuthController::class, 'me']); // Convenient shortcut

    // Profile Management (Supports multipart file uploads for avatar)
    Route::match(['post', 'put'], '/user/profile', [UserController::class, 'updateProfile']);

    // Welcome slides shown once after joining (name, username, field, interests, photo...)
    Route::post('/user/onboarding', [UserController::class, 'completeOnboarding']);

    // Account Settings: password, email and account deletion are confirmed with an emailed 6-digit code
    Route::prefix('user')->group(function () {
        Route::post('/security-codes', [AccountSettingsController::class, 'sendCode'])->middleware('throttle:6,1');
        Route::put('/password', [AccountSettingsController::class, 'updatePassword'])->middleware('throttle:10,1');
        Route::put('/email', [AccountSettingsController::class, 'updateEmail'])->middleware('throttle:10,1');
        Route::delete('/account', [AccountSettingsController::class, 'destroyAccount'])->middleware('throttle:10,1');
        Route::put('/notification-preferences', [AccountSettingsController::class, 'updateNotificationPreferences']);
        Route::get('/sessions', [AccountSettingsController::class, 'sessions']);
        Route::delete('/sessions/others', [AccountSettingsController::class, 'destroyOtherSessions']);
        Route::delete('/sessions/{session}', [AccountSettingsController::class, 'destroySession'])->whereNumber('session');
    });

    // Post Authoring & Management
    Route::post('/posts', [PostController::class, 'store']);
    Route::match(['post', 'put'], '/posts/{post}', [PostController::class, 'update']);
    Route::delete('/posts/{post}', [PostController::class, 'destroy']);

    // Nested Comments & Scholarly Discussions
    Route::post('/posts/{post}/comments', [CommentController::class, 'store']);
    Route::put('/comments/{comment}', [CommentController::class, 'update']);
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy']);
    Route::post('/comments/{comment}/like', [CommentLikeController::class, 'toggle']);

    // Reactions Engine ('like' or 'insightful')
    Route::post('/posts/{post}/reactions', [ReactionController::class, 'toggle']);
    Route::post('/posts/{post}/react', [ReactionController::class, 'toggle']);

    // Saved posts
    Route::get('/bookmarks', [BookmarkController::class, 'index']);
    Route::post('/posts/{post}/bookmark', [BookmarkController::class, 'store']);
    Route::delete('/posts/{post}/bookmark', [BookmarkController::class, 'destroy']);

    // Content Reporting (Polymorphic: Posts & Comments)
    Route::post('/reports', [ReportController::class, 'store']);

    // Followers
    Route::post('/users/{user}/follow', [FollowController::class, 'toggle']);

    // Personal Notifications (moderator messages, report outcomes, announcements)
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read', [NotificationController::class, 'markRead']);
});

// =========================================================================
// 3. MODERATION & STAFF ROUTES (Admin & Moderator RBAC)
// =========================================================================
Route::middleware(['auth:sanctum', 'role:admin,moderator'])->prefix('moderation')->group(function () {

    // Staff RBAC Verification & Ping
    Route::get('/ping', function (Request $request) {
        return response()->json([
            'status' => 'success',
            'message' => 'Role authorization verified: You have staff privileges.',
            'user' => [
                'name' => $request->user()->name,
                'role' => $request->user()->role,
            ],
        ]);
    });

    // Dashboard Aggregate Statistics & Charts
    Route::get('/stats', [ModerationController::class, 'stats']);
    Route::get('/overview', [ModerationController::class, 'overview']);

    // Content Reports Queue & Resolution
    Route::get('/reports', [ModerationController::class, 'reports']);
    Route::post('/reports/{report}/resolve', [ModerationController::class, 'resolveReport']);

    // Remove any post directly
    Route::delete('/posts/{post}', [ModerationController::class, 'destroyPost']);

    // Member Directory & Blocking
    Route::get('/users', [ModerationUserController::class, 'index']);
    Route::post('/users/{user}/block', [ModerationUserController::class, 'block']);
    Route::post('/users/{user}/unblock', [ModerationUserController::class, 'unblock']);

    // Staff Inbox (user reports arrive here) & Outgoing Messages
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/read', [NotificationController::class, 'markRead']);
    Route::post('/notifications/send', [NotificationController::class, 'send']);

    // AI (Gemini) post moderation: policy, thresholds, flagged posts and final decisions
    Route::prefix('ai')->group(function () {
        Route::get('/settings', [AiModerationController::class, 'settings']);
        Route::put('/settings', [AiModerationController::class, 'updateSettings'])->middleware('role:admin');
        Route::post('/test', [AiModerationController::class, 'test'])->middleware('throttle:20,1');
        Route::get('/posts', [AiModerationController::class, 'posts']);
        Route::post('/posts/{post}/decision', [AiModerationController::class, 'decide']);
        Route::post('/posts/{post}/rescan', [AiModerationController::class, 'rescan'])->middleware('throttle:30,1');
    });
});

// Category Administration (Admin only)
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::post('/categories', [CategoryController::class, 'store']);
    Route::put('/categories/{category}', [CategoryController::class, 'update']);
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);
});

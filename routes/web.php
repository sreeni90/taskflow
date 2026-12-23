<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MembersController;
use App\Http\Controllers\Operator\OperatorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TaskFlow\BoardController;
use App\Http\Controllers\TaskFlow\ColumnController;
use App\Http\Controllers\TaskFlow\DiscussionController;
use App\Http\Controllers\TaskFlow\ProgressController;
use App\Http\Controllers\TaskFlow\ProjectController;
use App\Http\Controllers\TaskFlow\RepeatController;
use App\Http\Controllers\TaskFlow\TaskController;
use App\Http\Controllers\TaskFlow\TaskFileController;
use App\Http\Controllers\TaskFlow\TimeController;
use App\Http\Controllers\TransferOwnershipController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceSettingsController;
use Illuminate\Support\Facades\Route;

// Public pages
Route::view('/', 'public.home')->name('home');

// Installer: closed until a setup secret exists, closed for good after setup.
Route::prefix('install')->name('install.')->group(function () {
    Route::get('/', [InstallController::class, 'show'])->name('show');
    Route::post('/unlock', [InstallController::class, 'unlock'])->middleware('throttle:installer')->name('unlock');
    Route::post('/', [InstallController::class, 'store'])->middleware('throttle:installer')->name('store');
});

// Guests
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:auth-mail')->name('register.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:auth-mail')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'exchange'])->name('password.reset');
    Route::get('/reset-password', [PasswordResetController::class, 'edit'])->name('password.reset.form');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:auth-mail')->name('password.update');
});

// Invitations: the emailed token is exchanged for the session, then accepted by POST.
Route::get('/invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:invitations')->name('invitations.show');
Route::get('/invitation', [InvitationController::class, 'accept'])->name('invitations.accept.show');
Route::post('/invitation', [InvitationController::class, 'store'])->middleware(['auth', 'verified', 'throttle:invitations'])->name('invitations.accept');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'show'])->middleware('signed')->name('verification.verify');
    Route::post('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:auth-mail'])->name('verification.confirm');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:auth-mail')->name('verification.send');

    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:auth-mail')->name('password.confirm.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');

    Route::get('/workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('/workspaces/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');

    Route::middleware('operator')->prefix('operator')->name('operator.')->group(function () {
        Route::get('/', [OperatorController::class, 'show'])->name('show');
        Route::put('/', [OperatorController::class, 'update'])->name('update');
        Route::post('/test-mail', [OperatorController::class, 'testMail'])->middleware('throttle:auth-mail')->name('test-mail');
    });

    // Workspace routes resolve {ws} through the user's active membership.
    Route::prefix('w/{ws}')->middleware('workspace')->group(function () {
        Route::get('/', [WorkspaceController::class, 'show'])->name('workspaces.show');
        Route::get('/members', MembersController::class)->name('workspaces.members');
        Route::get('/settings', WorkspaceSettingsController::class)->name('workspaces.settings');
        Route::post('/transfer', TransferOwnershipController::class)->middleware('recent.password')->name('workspaces.transfer');
        Route::delete('/', [WorkspaceController::class, 'destroy'])->middleware('recent.password')->name('workspaces.destroy');

        Route::get('/files', [AttachmentController::class, 'index'])->name('files.index');
        Route::post('/files', [AttachmentController::class, 'store'])->name('files.store');
        Route::get('/files/{attachment}', [AttachmentController::class, 'download'])->whereNumber('attachment')->name('files.download');
        Route::delete('/files/{attachment}', [AttachmentController::class, 'destroy'])->whereNumber('attachment')->name('files.destroy');

        Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');
        Route::get('/activity/export', [ActivityController::class, 'export'])->name('activity.export');

        Route::post('/deliveries/{delivery}/retry', [DeliveryController::class, 'retry'])->whereNumber('delivery')->name('deliveries.retry');

        // TaskFlow: a project opens only for people on its member list (see ProjectAccess).
        Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
        Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
        Route::prefix('projects/{project}')->whereNumber('project')->name('projects.')->group(function () {
            Route::get('/settings', [ProjectController::class, 'settings'])->name('settings');
            Route::put('/', [ProjectController::class, 'update'])->name('update');
            Route::post('/members', [ProjectController::class, 'addMember'])->name('members.store');
            Route::delete('/members/{user}', [ProjectController::class, 'removeMember'])->whereNumber('user')->name('members.destroy');
            Route::post('/labels', [ProjectController::class, 'addLabel'])->name('labels.store');
            Route::delete('/labels/{label}', [ProjectController::class, 'removeLabel'])->whereNumber('label')->name('labels.destroy');
        });
        Route::prefix('boards/{board}')->whereNumber('board')->name('boards.')->group(function () {
            Route::get('/', [BoardController::class, 'show'])->name('show');
            Route::get('/revision', [BoardController::class, 'revision'])->name('revision');
            Route::get('/archived', [BoardController::class, 'archived'])->name('archived');
            Route::get('/progress', ProgressController::class)->name('progress');
            Route::get('/time', [TimeController::class, 'report'])->name('time');
            Route::get('/time/export', [TimeController::class, 'export'])->name('time.export');
            Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
            Route::post('/columns', [ColumnController::class, 'store'])->name('columns.store');
            Route::put('/columns/{column}', [ColumnController::class, 'update'])->whereNumber('column')->name('columns.update');
            Route::delete('/columns/{column}', [ColumnController::class, 'destroy'])->whereNumber('column')->name('columns.destroy');
        });
        Route::prefix('tasks/{task}')->whereNumber('task')->name('tasks.')->group(function () {
            Route::get('/', [TaskController::class, 'show'])->name('show');
            Route::put('/', [TaskController::class, 'update'])->name('update');
            Route::patch('/move', [TaskController::class, 'move'])->name('move');
            Route::post('/archive', [TaskController::class, 'archive'])->name('archive');
            Route::post('/comments', [DiscussionController::class, 'comment'])->name('comments.store');
            Route::post('/checks', [DiscussionController::class, 'addCheck'])->name('checks.store');
            Route::put('/repeat', [RepeatController::class, 'update'])->name('repeat.update');
            Route::post('/files', [TaskFileController::class, 'store'])->name('files.store');
            Route::get('/files/{file}', [TaskFileController::class, 'download'])->whereNumber('file')->name('files.download');
            Route::delete('/files/{file}', [TaskFileController::class, 'destroy'])->whereNumber('file')->name('files.destroy');
            Route::post('/timer', [TimeController::class, 'start'])->name('timer.start');
            Route::delete('/timer', [TimeController::class, 'stop'])->name('timer.stop');
            Route::post('/time', [TimeController::class, 'store'])->name('time.store');
        });
        Route::delete('/time/{entry}', [TimeController::class, 'destroy'])->whereNumber('entry')->name('time.destroy');
        Route::patch('/checks/{check}', [DiscussionController::class, 'setCheck'])->whereNumber('check')->name('checks.update');
        Route::delete('/checks/{check}', [DiscussionController::class, 'removeCheck'])->whereNumber('check')->name('checks.destroy');
    });
});

<?php

use App\Http\Controllers\Inbox\AiDraftController;
use App\Http\Controllers\Inbox\ApprovalController;
use App\Http\Controllers\Inbox\DraftController;
use App\Http\Controllers\Inbox\DraftStatusController;
use App\Http\Controllers\Inbox\InboxController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::prefix('inbox')->name('inbox.')->group(function () {
        Route::get('/', [InboxController::class, 'index'])->name('index');
        Route::get('reviews/{review}', [InboxController::class, 'show'])->whereNumber('review')->name('show');
        // Per signed-in user. AI drafts are paid for; approvals post in public.
        Route::post('reviews/{review}/ai-draft', [AiDraftController::class, 'store'])->whereNumber('review')->middleware('throttle:10,1')->name('ai-draft.store');
        Route::put('reviews/{review}/draft', [DraftController::class, 'update'])->whereNumber('review')->middleware('throttle:60,1')->name('draft.update');
        Route::post('drafts/{draft}/approval', [ApprovalController::class, 'store'])->whereNumber('draft')->middleware('throttle:20,1')->name('approval.store');
        Route::post('drafts/{draft}/status', [DraftStatusController::class, 'store'])->whereNumber('draft')->middleware('throttle:30,1')->name('status.store');
    });
});

require __DIR__.'/settings.php';

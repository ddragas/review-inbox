<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inbox;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inbox\SaveDraftRequest;
use App\Services\ReplyDraftService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final class DraftController extends Controller
{
    public function update(SaveDraftRequest $request, int $review, ReplyDraftService $drafts): RedirectResponse
    {
        $drafts->saveText($review, $request->userId(), $request->body());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft saved. Nothing has been posted.']);

        return back();
    }
}

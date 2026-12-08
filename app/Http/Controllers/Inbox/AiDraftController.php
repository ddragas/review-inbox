<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inbox;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inbox\GenerateAiDraftRequest;
use App\Services\ReplyDraftService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final class AiDraftController extends Controller
{
    public function store(GenerateAiDraftRequest $request, int $review, ReplyDraftService $drafts): RedirectResponse
    {
        $drafts->generateWithAi($review, $request->userId(), $request->tone(), $request->instructions());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'AI draft ready. Read it before you approve.']);

        return back();
    }
}

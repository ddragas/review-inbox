<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inbox;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inbox\ApproveDraftRequest;
use App\Services\ReplyApprovalService;
use Illuminate\Http\RedirectResponse;

final class ApprovalController extends Controller
{
    /**
     * The only request that leads to a reply being posted.
     */
    public function store(ApproveDraftRequest $request, int $draft, ReplyApprovalService $approvals): RedirectResponse
    {
        $approvals->approve($draft, $request->userId(), $request->textSeen());

        return back();
    }
}

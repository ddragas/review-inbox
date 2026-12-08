<?php

declare(strict_types=1);

namespace App\Http\Controllers\Inbox;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inbox\CheckStatusRequest;
use App\Services\ReplyApprovalService;
use Illuminate\Http\RedirectResponse;

final class DraftStatusController extends Controller
{
    /**
     * "Check again": ask the platform now whether a reply that is still posting has arrived.
     */
    public function store(CheckStatusRequest $request, int $draft, ReplyApprovalService $approvals): RedirectResponse
    {
        $approvals->checkStatus($draft);

        return back();
    }
}

<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Exceptions\Drafts\DraftException;
use App\Exceptions\Drafts\DraftNotFound;
use App\Exceptions\Sau\RequestRejected;
use App\Exceptions\Sau\SauException;
use App\Exceptions\Sau\Unauthenticated;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Turns refusals from our rules and from the review platform into something a person can read,
 * so controllers do not need try/catch.
 *
 * - An action (save, AI draft, approve): back to the page with the sentence under `errors.reply`.
 * - Opening the inbox while the platform is unreachable or the key is bad: a page that says so.
 */
final class InboxExceptionRenderer
{
    public function draft(DraftException $exception, Request $request): Response
    {
        if ($exception instanceof DraftNotFound) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        }

        return back()->withErrors(['reply' => $exception->getMessage()]);
    }

    public function platform(SauException $exception, Request $request): Response
    {
        if (! $request->isMethod('GET')) {
            return back()->withErrors(['reply' => $exception->getMessage()]);
        }

        if ($exception instanceof RequestRejected) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        }

        return Inertia::render('inbox/Unavailable', [
            'reason' => $exception instanceof Unauthenticated ? 'key' : 'outage',
            'message' => $exception instanceof Unauthenticated
                ? 'The review platform did not accept the API key. Check SAU_API_KEY and SAU_BASE_URL.'
                : $exception->getMessage(),
        ])->toResponse($request)->setStatusCode(503);
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\DraftStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $review_id
 * @property int $location_id
 * @property string $site_name
 * @property string $body
 * @property DraftStatus $status
 * @property int|null $ai_draft_id
 * @property string|null $ai_body
 * @property string|null $problem_code
 * @property string|null $problem_message
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property int|null $remote_reply_id
 * @property CarbonImmutable|null $posted_at
 * @property int $status_checks
 */
final class ReplyDraftRecord extends Model
{
    protected $table = 'reply_drafts';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DraftStatus::class,
            'approved_at' => 'immutable_datetime',
            'posted_at' => 'immutable_datetime',
        ];
    }
}

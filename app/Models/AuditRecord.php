<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\AuditEvent;
use App\Domain\Enums\DraftStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $reply_draft_id
 * @property int $review_id
 * @property int|null $user_id
 * @property AuditEvent $event
 * @property DraftStatus|null $from_status
 * @property DraftStatus|null $to_status
 * @property string|null $body
 * @property string|null $detail
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
final class AuditRecord extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'audit_entries';

    protected $guarded = [];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => AuditEvent::class,
            'from_status' => DraftStatus::class,
            'to_status' => DraftStatus::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}

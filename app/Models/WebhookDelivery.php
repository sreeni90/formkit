<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One event for one endpoint, with its attempts. The body is rebuilt at each attempt. */
class WebhookDelivery extends Model
{
    public const PENDING = 'pending';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'next_try_at' => 'datetime',
            'lease_until' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(FormWebhook::class, 'form_webhook_id');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function isRetryable(): bool
    {
        return in_array($this->state, [self::PENDING, self::FAILED], true);
    }
}

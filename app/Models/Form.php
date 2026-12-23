<?php

namespace App\Models;

use App\Forms\FormSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A form moves draft → live → closed. Visitors always see the active
 * published version; the draft can change freely without touching it.
 */
class Form extends Model
{
    public const DRAFT = 'draft';

    public const LIVE = 'live';

    public const CLOSED = 'closed';

    // Every attribute is set by an action, never straight from a request.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'draft_json' => 'array',
            'embed_origins' => 'array',
            'retention_days' => 'integer',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FormVersion::class);
    }

    public function activeVersion(): BelongsTo
    {
        return $this->belongsTo(FormVersion::class, 'active_version_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    public function webhooks(): HasMany
    {
        return $this->hasMany(FormWebhook::class);
    }

    public function notifyUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'notify_user_id');
    }

    public function isLive(): bool
    {
        return $this->state === self::LIVE && $this->active_version_id !== null;
    }

    public function draft(): array
    {
        return $this->draft_json ?: FormSchema::empty();
    }

    /** Responses older than this are past the retention period and are never shown or exported. */
    public function retentionCutoff(): ?Carbon
    {
        return $this->retention_days ? now()->subDays($this->retention_days) : null;
    }

    /** Submissions still inside the retention period. */
    public function retainedSubmissions(): HasMany
    {
        $query = $this->submissions();
        if ($cutoff = $this->retentionCutoff()) {
            $query->where('received_at', '>=', $cutoff);
        }

        return $query;
    }

    public static function uniqueSlugFrom(string $title): string
    {
        $base = Str::slug(Str::limit($title, 50, '')) ?: 'form';

        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (self::query()->where('slug', $slug)->exists());

        return $slug;
    }

    public function stateLabel(): string
    {
        return match ($this->state) {
            self::LIVE => 'Live',
            self::CLOSED => 'Closed',
            default => 'Draft',
        };
    }
}

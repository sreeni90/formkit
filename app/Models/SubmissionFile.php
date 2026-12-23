<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A visitor's file. Served only through its response, to managers of the workspace. */
class SubmissionFile extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }
}

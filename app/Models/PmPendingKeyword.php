<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A word that puts a PM remark on the PM Pending review list. */
class PmPendingKeyword extends Model
{
    use Auditable;

    protected $fillable = ['keyword', 'created_by'];

    /** Lowercase, trimmed, single spaces: the form the matcher and the unique index expect. */
    public static function normalize(string $keyword): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $keyword)));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** A Microsoft 365 account the directory sync found that is not on the platform yet. */
class EntraCandidate extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'decided_at' => 'datetime'];

    public function scopePending(Builder $q): Builder
    {
        return $q->where('status', 'pending');
    }

    /** Waiting people, or 0 while the table does not exist yet (database not migrated). */
    public static function pendingCount(): int
    {
        return Schema::hasTable('entra_candidates') ? static::pending()->count() : 0;
    }

    /** The address to sign in with: mail when set, else the UPN. */
    public function address(): ?string
    {
        return $this->email ?: $this->upn;
    }
}

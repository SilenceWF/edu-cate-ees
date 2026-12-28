<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Support\Collection;

/** The roster (active people, or only inactive ones) with each person's progress in a campaign. */
class Roster
{
    /** @return Collection<int, array{user: User, p: array}> */
    public static function rows(Campaign $campaign, bool $inactive = false): Collection
    {
        $users = User::where('is_active', ! $inactive)->with(['group', 'department'])->orderBy('name')->get();
        $progress = new Progress($campaign);

        return $users->map(fn (User $u) => ['user' => $u, 'p' => $progress->of($u)]);
    }

    public static function percent(int $part, int $whole): int
    {
        return $whole ? (int) round($part / $whole * 100) : 0;
    }
}

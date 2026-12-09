<?php

namespace App\Support;

use Throwable;

/**
 * Database migrations that exist in the code but have not been run yet (e.g. after `git pull`
 * without `php artisan migrate`). Shown to admins so a missed step does not turn into a 500.
 */
class PendingMigrations
{
    private ?array $pending = null;

    /** @return string[] migration names, oldest first */
    public function list(): array
    {
        if ($this->pending !== null) {
            return $this->pending;
        }

        try {
            $migrator = app('migrator');
            if (! $migrator->repositoryExists()) {
                return $this->pending = ['(migrations table)'];
            }
            $files = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));
            $this->pending = array_values(array_diff(array_keys($files), $migrator->getRepository()->getRan()));
        } catch (Throwable) {
            $this->pending = [];
        }

        return $this->pending;
    }
}

<?php

namespace Tests\Feature;

use App\Support\PendingMigrations;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class PendingMigrationsTest extends TestCase
{
    public function test_admin_pages_survive_a_missed_migrate_and_say_what_to_do(): void
    {
        $this->installDemo();
        $admin = $this->person('admin@helios-foods.example');

        // Simulate `git pull` without `php artisan migrate`: undo the newest migration.
        Artisan::call('migrate:rollback', ['--path' => 'database/migrations/2026_12_01_000000_entra_sync.php']);
        $this->app->forgetInstance(PendingMigrations::class);

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('php artisan migrate --force');
        $this->actingAs($admin)->get('/admin/settings')->assertOk()
            ->assertSee(__('admin.system.migrations_pending', ['count' => 1, 'names' => '2026_12_01_000000_entra_sync']));

        Artisan::call('migrate', ['--force' => true]);
        $this->app->forgetInstance(PendingMigrations::class);
        $this->actingAs($admin)->get('/admin')->assertOk()->assertDontSee('php artisan migrate --force');
    }
}

<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\EntraCandidate;
use App\Models\TrainingGroup;
use App\Models\User;
use App\Services\EntraSync;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class EntraSyncTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $this->admin = $this->person('admin@helios-foods.example');
        config([
            'services.microsoft.client_id' => 'client-id',
            'services.microsoft.client_secret' => 'secret',
            'services.microsoft.tenant' => 'tenant-id',
        ]);
        Cache::flush();
    }

    private function account(string $id, string $name, ?string $mail, array $overrides = []): array
    {
        return array_merge([
            'id' => $id, 'displayName' => $name, 'mail' => $mail, 'userPrincipalName' => $mail ?? $id.'@tenant.example',
            'accountEnabled' => true, 'assignedLicenses' => [['skuId' => 'sku']], 'userType' => 'Member',
            'jobTitle' => null, 'department' => null,
        ], $overrides);
    }

    /** Every demo user with an email, as an enabled licensed account, plus $extra. */
    private function directory(array $extra = [], array $except = []): array
    {
        $accounts = User::whereNotNull('email')->whereNotIn('email', $except)->get()
            ->map(fn (User $u) => $this->account('ms-'.$u->id, $u->name, $u->email))->all();

        return array_merge($accounts, $extra);
    }

    private array $pages = [];

    private int $status = 200;

    private bool $faked = false;

    /** Serve $accounts as the directory (three per page). Later calls replace the directory. */
    private function fakeGraph(array $accounts, int $status = 200): void
    {
        $this->pages = array_chunk(array_values($accounts), 3) ?: [[]];
        $this->status = $status;
        if ($this->faked) {
            return;
        }
        $this->faked = true;
        Http::fake(function (Request $r) {
            if (str_contains($r->url(), 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'tok', 'expires_in' => 3599]);
            }
            if ($this->status !== 200) {
                return Http::response(['error' => ['code' => 'Authorization_RequestDenied', 'message' => 'Insufficient privileges']], $this->status);
            }
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            $page = (int) ($q['page'] ?? 0);
            $body = ['value' => $this->pages[$page]];
            if (isset($this->pages[$page + 1])) {
                $body['@odata.nextLink'] = 'https://graph.microsoft.com/v1.0/users?page='.($page + 1);
            }

            return Http::response($body);
        });
    }

    private function enable(string $exclusions = ''): void
    {
        app(Settings::class)->set('entra_sync', ['enabled' => true, 'exclusions' => $exclusions]);
        app(Settings::class)->flush();
    }

    private function sync(bool $dry = false, bool $force = false): array
    {
        return app(EntraSync::class)->run($dry, $force);
    }

    public function test_new_licensed_people_go_to_the_waiting_list_and_others_are_skipped(): void
    {
        $this->fakeGraph($this->directory([
            $this->account('new-1', 'Νέα Υπάλληλος', 'new.person@helios-foods.example', ['jobTitle' => 'Λογίστρια']),
            $this->account('shared', 'Accounting Team', 'accounting@helios-foods.example', ['assignedLicenses' => []]),
            $this->account('off', 'Disabled Person', 'off@helios-foods.example', ['accountEnabled' => false]),
            $this->account('guest', 'Guest', 'guest@other.example', ['userType' => 'Guest']),
            $this->account('van', 'Van 01', 'abxvan01@helios-foods.example'),
        ]));
        $this->enable("abxvan*\n");

        $report = $this->sync();

        $this->assertSame(['new-1'], EntraCandidate::pluck('microsoft_id')->all());
        $this->assertSame('Λογίστρια', EntraCandidate::first()->job_title);
        $this->assertSame(4, $report['skipped']);
        $this->assertCount(1, $report['new_candidates']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'graph.microsoft.com/v1.0/users')
            && str_contains(urldecode($r->url()), 'assignedLicenses') && $r->hasHeader('Authorization', 'Bearer tok'));
        // Existing people were linked to their Microsoft account by email.
        $this->assertSame('ms-'.$this->admin->id, $this->admin->fresh()->microsoft_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'entra.sync']);
        $this->assertNotNull(app(EntraSync::class)->lastRun());
    }

    public function test_leavers_are_deactivated_and_come_back_when_re_enabled(): void
    {
        $this->enable();
        $this->fakeGraph($this->directory());
        $this->sync(); // links everyone

        $employee = $this->employee();
        $this->fakeGraph($this->directory([], [$employee->email]));
        $report = $this->sync();

        $this->assertFalse($employee->fresh()->is_active);
        $this->assertNotNull($employee->fresh()->deactivated_by_sync_at);
        $this->assertCount(1, $report['deactivate']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'entra.user_deactivated', 'target_user_id' => $employee->id]);

        $this->fakeGraph($this->directory());
        $this->sync();
        $this->assertTrue($employee->fresh()->is_active);
        $this->assertNull($employee->fresh()->deactivated_by_sync_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'entra.user_reactivated', 'target_user_id' => $employee->id]);
    }

    public function test_manual_deactivations_kiosk_staff_admins_and_unknown_emails_are_left_alone(): void
    {
        $this->enable();
        $employee = $this->employee();
        $employee->update(['is_active' => false]); // deactivated by HR, still enabled in Microsoft 365
        $kiosk = User::whereNull('email')->where('is_active', true)->firstOrFail();
        $stranger = User::create(['name' => 'Typo Person', 'email' => 'typo@helios-foods.example', 'training_group_id' => TrainingGroup::first()->id]);

        // The admin account is disabled in Microsoft 365.
        $this->fakeGraph($this->directory([], [$this->admin->email, 'typo@helios-foods.example']) + [99 => $this->account('ms-'.$this->admin->id, 'Admin', $this->admin->email, ['accountEnabled' => false])]);
        $report = $this->sync();

        $this->assertFalse($employee->fresh()->is_active);
        $this->assertTrue($kiosk->fresh()->is_active);
        $this->assertTrue($this->admin->fresh()->is_active);
        $this->assertTrue($stranger->fresh()->is_active);
        $this->assertSame(['Typo Person <typo@helios-foods.example>'], $report['not_found']);
        $this->assertSame([], $report['deactivate']);
        $this->assertSame(0, EntraCandidate::count()); // the manually deactivated person is not a "new" person
    }

    public function test_safety_brake_skips_mass_deactivation_unless_forced(): void
    {
        $this->enable();
        $group = TrainingGroup::first()->id;
        foreach (range(1, 12) as $i) {
            User::create(['name' => "Person $i", 'email' => "p$i@helios-foods.example", 'training_group_id' => $group]);
        }
        $this->fakeGraph($this->directory());
        $this->sync();

        $leavers = array_map(fn ($i) => "p$i@helios-foods.example", range(1, 12));
        $this->fakeGraph($this->directory([], $leavers));
        $report = $this->sync();

        $this->assertTrue($report['brake']);
        $this->assertFalse($report['applied_deactivations']);
        $this->assertSame(12, User::whereIn('email', $leavers)->where('is_active', true)->count());

        $report = $this->sync(force: true);
        $this->assertTrue($report['applied_deactivations']);
        $this->assertSame(0, User::whereIn('email', $leavers)->where('is_active', true)->count());
    }

    public function test_dry_run_changes_nothing(): void
    {
        $this->fakeGraph($this->directory([$this->account('new-1', 'New Person', 'new@helios-foods.example')], [$this->employee()->email]));
        $before = AuditLog::count();

        $report = $this->sync(dry: true);

        $this->assertCount(1, $report['new_candidates']);
        $this->assertSame(0, EntraCandidate::count());
        $this->assertNull($this->admin->fresh()->microsoft_id);
        $this->assertSame($before, AuditLog::count());
        $this->assertNull(app(EntraSync::class)->lastRun());
    }

    public function test_missing_permission_gives_a_readable_error_and_is_recorded(): void
    {
        $this->enable();
        $this->fakeGraph([], 403);

        try {
            $this->sync();
            $this->fail('Expected an exception');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('User.Read.All', $e->getMessage());
        }
        $this->assertStringContainsString('User.Read.All', app(EntraSync::class)->lastRun()['error']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'entra.sync_failed']);
    }

    public function test_admin_approves_and_ignores_waiting_people(): void
    {
        $this->enable();
        $this->fakeGraph($this->directory([
            $this->account('new-1', 'Νέα Υπάλληλος', 'New.Person@helios-foods.example'),
            $this->account('new-2', 'Shared Desk', 'desk@helios-foods.example'),
        ]));
        $this->sync();
        [$one, $two] = [EntraCandidate::where('microsoft_id', 'new-1')->first(), EntraCandidate::where('microsoft_id', 'new-2')->first()];
        $group = TrainingGroup::first();

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.entra.pending'));
        $this->actingAs($this->admin)->get(route('admin.entra.pending'))->assertOk()->assertSee('Νέα Υπάλληλος')->assertSee('Shared Desk');

        $this->actingAs($this->admin)->post(route('admin.entra.approve'), ['ids' => [$one->id], 'training_group_id' => $group->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $user = User::where('microsoft_id', 'new-1')->firstOrFail();
        $this->assertSame('new.person@helios-foods.example', $user->email);
        $this->assertSame($group->id, $user->training_group_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'entra.candidate_approved', 'target_user_id' => $user->id]);

        $this->actingAs($this->admin)->post(route('admin.entra.ignore'), ['ids' => [$two->id]])->assertRedirect();
        $this->assertSame('ignored', $two->fresh()->status);

        // Next run: the approved person is a normal user, the ignored one stays ignored.
        $this->sync();
        $this->assertSame(['new-2'], EntraCandidate::pluck('microsoft_id')->all());
        $this->assertSame('ignored', EntraCandidate::first()->status);

        $this->actingAs($this->admin)->post(route('admin.entra.restore', $two))->assertRedirect();
        $this->assertSame('pending', $two->fresh()->status);
    }

    public function test_settings_page_saves_and_runs_the_sync(): void
    {
        $this->fakeGraph($this->directory([$this->account('new-1', 'New Person', 'new@helios-foods.example')]));

        $this->actingAs($this->admin)->get(route('admin.settings'))->assertOk()->assertSee(__('admin.entra.title'));
        $this->actingAs($this->admin)->post(route('admin.settings.entra.run'))->assertSessionHasErrors('entra'); // off

        $this->actingAs($this->admin)->put(route('admin.settings.entra'), ['enabled' => 1, 'exclusions' => "abxvan*\r\nAccounting*"])->assertRedirect();
        $this->assertTrue(app(EntraSync::class)->enabled());
        $this->assertSame(['abxvan*', 'Accounting*'], app(EntraSync::class)->exclusions());

        $this->actingAs($this->admin)->post(route('admin.settings.entra.run'))->assertRedirect()->assertSessionHas('entra_report');
        $this->assertSame(1, EntraCandidate::pending()->count());
        $this->actingAs($this->admin)->get(route('admin.settings'))->assertOk()->assertSee('New Person');

        // HR can see and approve the waiting list but not change the sync settings.
        $hr = $this->person('hr@helios-foods.example');
        $this->actingAs($hr)->get(route('admin.entra.pending'))->assertOk();
        $this->actingAs($hr)->put(route('admin.settings.entra'), ['enabled' => 0])->assertForbidden();
    }

    public function test_command_does_nothing_while_switched_off(): void
    {
        $this->fakeGraph($this->directory());
        $this->artisan('entra:sync')->assertSuccessful();
        Http::assertNothingSent();

        $this->artisan('entra:sync --dry-run')->assertSuccessful();
        $this->assertSame(0, EntraCandidate::count());
    }

    public function test_report_lists_people_inactive_here_but_active_in_microsoft_365(): void
    {
        $this->enable();
        $employee = $this->employee();
        $employee->update(['is_active' => false]);
        $this->fakeGraph($this->directory());

        $report = $this->sync();

        $this->assertSame([$employee->name.' <'.$employee->email.'>'], $report['inactive_here']);
        $this->assertFalse($employee->fresh()->is_active); // never re-activated automatically
    }
}

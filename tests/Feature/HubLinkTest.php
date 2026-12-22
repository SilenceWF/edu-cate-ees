<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Services\HubLink;
use App\Services\Progress;
use App\Support\Settings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The link to the company Hub: who has training left is told there; only an address, a title, a date and a link leave this app. */
class HubLinkTest extends TestCase
{
    private const SECRET = 'hub_abcdefghijklmnopqrstuvwxyz0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        config(['portal.local_auth' => true, 'app.url' => 'https://training.example.test']);
        $this->installDemo();
        Http::preventStrayRequests(); // no test may reach the network
        $this->person('admin@helios-foods.example')->update(['locale' => 'en']);
        app()->setLocale('en');
    }

    private function connect(bool $enabled = true): void
    {
        app(HubLink::class)->save($enabled, 'https://hub.example.test/', 'training', self::SECRET);
    }

    private function admin(): User
    {
        return $this->person('admin@helios-foods.example');
    }

    private function hubAnswers(array $answer = ['ok' => true, 'received' => 1, 'matched' => 1, 'created' => 1, 'removed' => 0, 'unknown' => 0]): void
    {
        Http::fake(['hub.example.test/*' => Http::response($answer)]);
    }

    /** Complete everything an employee has to do. */
    private function finish(User $user): void
    {
        $ids = Progress::forUser($user)['required_policies']->pluck('id')->all();
        $this->actingAs($user)->post('/policies', ['policies' => $ids, 'declaration' => '1']);
        foreach (Progress::forUser($user)['modules'] as $module) {
            $this->actingAs($user)->post("/modules/{$module->id}/complete");
        }
        $this->actingAs($user)->get('/quiz');
        $answers = [];
        foreach (session('quiz.ids') as $id) {
            $answers[$id] = QuizQuestion::find($id)->correct_option;
        }
        $this->actingAs($user)->post('/quiz', ['answers' => $answers]);
    }

    public function test_it_is_off_until_it_is_set_up_and_switched_on(): void
    {
        Http::fake();

        $this->assertFalse(app(HubLink::class)->enabled());
        $this->assertSame(0, Artisan::call('hub:sync'));
        app(HubLink::class)->refresh($this->employee());
        $this->connect(false);
        app(HubLink::class)->refresh($this->employee());

        Http::assertNothingSent();
    }

    public function test_only_people_with_training_left_are_listed_and_only_what_is_needed(): void
    {
        $this->connect();
        $this->hubAnswers();
        $done = $this->employee();
        $this->finish($done);
        $campaign = Campaign::current();
        $campaign->update(['ends_on' => '2027-01-15']);

        $alerts = app(HubLink::class)->pending();
        $emails = array_column($alerts, 'email');

        $this->assertNotContains($done->email, $emails, 'finished people are not reminded');
        $this->assertContains('hr@helios-foods.example', $emails);
        $one = collect($alerts)->firstWhere('email', 'hr@helios-foods.example');
        $this->assertSame(['email', 'reference', 'title', 'url', 'due_on'], array_keys($one), 'nothing else leaves this app');
        $this->assertSame('training-due', $one['reference']);
        $this->assertSame('2027-01-15', $one['due_on']);
        $this->assertSame('https://training.example.test', rtrim($one['url'], '/'));
        $this->assertSame('Security awareness training is due', $one['title']['en']);
        $this->assertNotSame($one['title']['en'], $one['title']['el']);
    }

    public function test_people_who_cannot_be_told_are_left_out(): void
    {
        $this->connect();
        $inactive = $this->person('hr@helios-foods.example');
        $inactive->update(['is_active' => false]);
        User::whereNull('email')->update(['is_active' => true]);

        $emails = array_column(app(HubLink::class)->pending(), 'email');

        $this->assertNotContains('hr@helios-foods.example', $emails);
        $this->assertNotContains(null, $emails);
    }

    public function test_the_call_is_signed_the_way_the_hub_checks_it(): void
    {
        $this->connect();
        $this->hubAnswers();

        $result = app(HubLink::class)->sync();

        $this->assertTrue($result['ok']);
        Http::assertSent(function (Request $request) {
            $time = $request->header('X-Hub-Timestamp')[0];
            $expected = 'sha256='.hash_hmac('sha256', $time."\n".$request->body(), self::SECRET);
            $body = json_decode($request->body(), true);

            return $request->url() === 'https://hub.example.test/integrations/alerts' && $request->header('X-Hub-App')[0] === 'training'
                && $request->header('X-Hub-Signature')[0] === $expected && abs(now()->timestamp - (int) $time) < 30
                && $body['mode'] === 'replace' && count($body['alerts']) > 0;
        });
    }

    public function test_the_secret_is_kept_encrypted_and_never_shown(): void
    {
        $this->connect();
        app(Settings::class)->flush();
        $stored = json_encode(app(Settings::class)->get('hub'));

        $this->assertStringNotContainsString(self::SECRET, $stored);
        $this->actingAs($this->admin())->get('/admin/settings')->assertOk()->assertSee('Hub alerts')->assertDontSee(self::SECRET);
    }

    public function test_finishing_clears_the_notice_right_away(): void
    {
        $this->connect();
        $this->hubAnswers();
        $user = $this->employee();

        $this->finish($user);

        $bodies = collect(Http::recorded())->map(fn ($r) => json_decode($r[0]->body(), true));
        $this->assertNotEmpty($bodies, 'each step tells the Hub');
        $last = $bodies->last();
        $this->assertSame('merge', $last['mode']);
        $this->assertSame([], $last['alerts']);
        $this->assertSame([['email' => $user->email, 'reference' => 'training-due']], $last['remove']);
    }

    public function test_a_hub_that_is_down_never_gets_in_the_way_of_training(): void
    {
        $this->connect();
        Http::fake(['hub.example.test/*' => Http::response('boom', 500)]);
        $user = $this->employee();
        $ids = Progress::forUser($user)['required_policies']->pluck('id')->all();

        $this->actingAs($user)->post('/policies', ['policies' => $ids, 'declaration' => '1'])->assertRedirect('/');
        $this->assertTrue(Progress::forUser($user)['policies_done']);
    }

    public function test_the_errors_are_explained_on_the_settings_page(): void
    {
        $this->connect();
        Http::fake(['hub.example.test/*' => Http::sequence()->push('', 401)->push('', 503)]);
        $hub = app(HubLink::class);

        app()->setLocale('en');
        $this->assertStringContainsString('refused', $hub->test()['message']);
        $this->assertStringContainsString('503', $hub->test()['message']);
        $this->actingAs($this->admin())->get('/admin/settings')->assertSee('HTTP 503');
    }

    public function test_an_unreachable_hub_says_so(): void
    {
        $this->connect();
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $result = app(HubLink::class)->test();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Connection refused', $result['message']);
    }

    public function test_settings_are_checked_and_audited_without_the_secret(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put('/admin/settings/hub', ['enabled' => '1', 'url' => 'ftp://x', 'app' => 'training', 'secret' => self::SECRET])->assertSessionHasErrors('url');
        $this->actingAs($admin)->put('/admin/settings/hub', ['enabled' => '1', 'url' => 'https://hub.example.test', 'app' => 'training'])->assertSessionHasErrors('hub');
        $this->actingAs($admin)->put('/admin/settings/hub', ['enabled' => '1', 'url' => 'https://hub.example.test', 'app' => 'training', 'secret' => self::SECRET])->assertSessionHasNoErrors();

        $this->assertTrue(app(HubLink::class)->enabled());
        $entry = AuditLog::where('action', 'hub.settings_changed')->latest('id')->firstOrFail();
        $this->assertStringNotContainsString(self::SECRET, json_encode($entry->getAttributes()));

        // saving again without the secret keeps it
        $this->actingAs($admin)->put('/admin/settings/hub', ['enabled' => '1', 'url' => 'https://hub.example.test', 'app' => 'training', 'secret' => ''])->assertSessionHasNoErrors();
        $this->assertTrue(app(HubLink::class)->configured());
    }

    public function test_only_administrators_may_set_it_up_or_send(): void
    {
        $hr = $this->person('hr@helios-foods.example');

        $this->actingAs($hr)->put('/admin/settings/hub', ['url' => 'https://hub.example.test'])->assertForbidden();
        $this->actingAs($this->employee())->put('/admin/settings/hub', ['then' => 'test'])->assertForbidden();
    }

    public function test_send_now_and_test_buttons(): void
    {
        $this->connect();
        $this->hubAnswers();

        $form = ['enabled' => '1', 'url' => 'https://hub.example.test', 'app' => 'training', 'secret' => ''];
        $this->actingAs($this->admin())->put('/admin/settings/hub', $form + ['then' => 'test'])->assertSessionHas('status', __('admin.hub.test_ok'));
        $this->actingAs($this->admin())->put('/admin/settings/hub', $form + ['then' => 'sync'])->assertSessionHas('status');
        $this->assertNotNull(AuditLog::where('action', 'hub.synced')->first());
    }

    public function test_testing_uses_the_secret_just_typed_not_the_one_saved_before(): void
    {
        $this->connect();
        $this->hubAnswers();
        $new = 'hub_'.str_repeat('n', 48);

        $this->actingAs($this->admin())->put('/admin/settings/hub', ['enabled' => '1', 'url' => 'https://hub.example.test', 'app' => 'dryfo-training', 'secret' => $new, 'then' => 'test'])
            ->assertSessionHas('status');

        Http::assertSent(fn ($request) => $request->hasHeader('X-Hub-App', 'dryfo-training')
            && $request->header('X-Hub-Signature')[0] === 'sha256='.hash_hmac('sha256', $request->header('X-Hub-Timestamp')[0]."\n".$request->body(), $new));
    }

    public function test_the_command_and_schedule(): void
    {
        $this->connect();
        $this->hubAnswers();

        $this->assertSame(0, Artisan::call('hub:sync'));
        $this->assertStringContainsString('Sent', Artisan::output());
        $this->assertStringContainsString('hub:sync', implode("\n", array_map(fn ($e) => (string) $e->command, app(Schedule::class)->events())));
    }
}

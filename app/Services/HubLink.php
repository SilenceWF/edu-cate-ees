<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Tells the company's Hub (the intranet front page, mon-o-lith) who has training left to do, so that the Hub can say so to that
 * person. Only the address, a title, the end of the training cycle and a link leave this app: no results, answers or history.
 * The Hub drops the notice as soon as this app says the training is done, or if it stops confirming it. Off until set up in
 * Admin → Settings. Calls are signed with the secret the Hub showed when the connection was made there.
 */
class HubLink
{
    public const REFERENCE = 'training-due';

    public function __construct(private Settings $settings) {}

    /** @return array{enabled: bool, url: string, app: string, has_secret: bool, last: ?array} */
    public function config(): array
    {
        $hub = (array) $this->settings->get('hub', []);

        return [
            'enabled' => (bool) ($hub['enabled'] ?? false), 'url' => (string) ($hub['url'] ?? ''), 'app' => (string) ($hub['app'] ?? 'training'),
            'has_secret' => ! empty($hub['secret']), 'last' => $hub['last'] ?? null,
        ];
    }

    public function configured(): bool
    {
        $c = $this->config();

        return $c['url'] !== '' && $c['has_secret'];
    }

    public function enabled(): bool
    {
        return $this->configured() && $this->config()['enabled'];
    }

    /** @param  ?string  $secret  null keeps the stored one */
    public function save(bool $enabled, string $url, string $app, ?string $secret): void
    {
        $hub = (array) $this->settings->get('hub', []);
        $hub['enabled'] = $enabled;
        $hub['url'] = rtrim(trim($url), '/');
        $hub['app'] = trim($app) !== '' ? trim($app) : 'training';
        if (filled($secret)) {
            $hub['secret'] = Crypt::encryptString(trim($secret));
        }
        $this->settings->set('hub', $hub);
    }

    // ── What is sent ──────────────────────────────────────────────────────────────────

    /** Everybody who has training left to do in the current cycle. @return array<int, array<string, mixed>> */
    public function pending(): array
    {
        $campaign = Campaign::current();
        $progress = new Progress($campaign);
        $alerts = [];
        foreach (User::where('is_active', true)->whereNotNull('email')->with('group.track')->orderBy('id')->cursor() as $user) {
            if ($alert = $this->alertFor($user, $progress, $campaign)) {
                $alerts[] = $alert;
            }
        }

        return $alerts;
    }

    /** The notice for one person, or null when they have nothing left to do (or cannot be told: no address, no track). */
    public function alertFor(User $user, ?Progress $progress = null, ?Campaign $campaign = null): ?array
    {
        if (! $user->is_active || blank($user->email)) {
            return null;
        }
        $campaign ??= Campaign::current();
        $state = ($progress ?? new Progress($campaign, [$user->id]))->of($user);
        if (! $state['track'] || $state['status'] === 'complete') {
            return null;
        }

        return [
            'email' => $user->email,
            'reference' => self::REFERENCE,
            'title' => collect(['el', 'en', 'vi'])->mapWithKeys(fn ($l) => [$l => __('ui.hub.alert_title', [], $l)])->all(),
            'url' => rtrim((string) config('app.url'), '/').'/', // the configured address, not whatever host a request used
            'due_on' => $campaign->ends_on?->format('Y-m-d'),
        ];
    }

    // ── Sending ───────────────────────────────────────────────────────────────────────

    /** Everything that is open right now; whatever is not listed is over in the Hub. */
    public function sync(): array
    {
        return $this->record(fn () => $this->post(['mode' => 'replace', 'alerts' => $this->pending()]));
    }

    /** One person, right after they did something: add, change or end their notice. */
    public function refresh(User $user): void
    {
        if (! $this->enabled() || blank($user->email)) {
            return;
        }
        $alert = $this->alertFor($user->fresh() ?? $user);
        $this->post($alert
            ? ['mode' => 'merge', 'alerts' => [$alert]]
            : ['mode' => 'merge', 'alerts' => [], 'remove' => [['email' => $user->email, 'reference' => self::REFERENCE]]]);
    }

    /** After the person's request has been answered; a Hub that is down must never get in the way of training. */
    public function refreshLater(User $user): void
    {
        if (! $this->enabled()) {
            return;
        }
        \Illuminate\Support\defer(function () use ($user) {
            try {
                $this->refresh($user);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /** Is the Hub reachable and does it accept the secret? Changes nothing there. */
    public function test(): array
    {
        return $this->record(fn () => $this->post(['mode' => 'merge', 'alerts' => []]));
    }

    /** @return array the Hub's answer */
    private function post(array $payload): array
    {
        $hub = (array) $this->settings->get('hub', []);
        if (empty($hub['url']) || empty($hub['secret'])) {
            throw new RuntimeException(__('admin.hub.not_set_up'));
        }
        try {
            $secret = Crypt::decryptString($hub['secret']);
        } catch (Throwable) {
            throw new RuntimeException(__('admin.hub.secret_unreadable'));
        }
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $time = now()->timestamp;

        try {
            $response = Http::timeout(10)->acceptJson()->withHeaders([
                'X-Hub-App' => (string) ($hub['app'] ?? 'training'),
                'X-Hub-Timestamp' => (string) $time,
                'X-Hub-Signature' => 'sha256='.hash_hmac('sha256', $time."\n".$body, $secret),
            ])->withBody($body, 'application/json')->post($hub['url'].'/integrations/alerts');
        } catch (Throwable $e) {
            throw new RuntimeException(__('admin.hub.unreachable', ['error' => mb_substr($e->getMessage(), 0, 160)]));
        }
        if ($response->status() === 401) {
            throw new RuntimeException(__('admin.hub.refused'));
        }
        if (! $response->successful()) {
            throw new RuntimeException(__('admin.hub.failed', ['status' => $response->status()]));
        }

        return (array) $response->json();
    }

    /** Remember how the last sync or test went, for the settings page. @return array{ok: bool, message: ?string, counts: array} */
    private function record(callable $send): array
    {
        try {
            $answer = $send();
            $result = ['ok' => true, 'message' => null, 'counts' => array_intersect_key($answer, array_flip(['received', 'matched', 'created', 'removed', 'unknown']))];
        } catch (RuntimeException $e) {
            $result = ['ok' => false, 'message' => $e->getMessage(), 'counts' => []];
        }
        $hub = (array) $this->settings->get('hub', []);
        $hub['last'] = ['at' => now()->toIso8601String()] + $result;
        $this->settings->set('hub', $hub);

        return $result;
    }
}

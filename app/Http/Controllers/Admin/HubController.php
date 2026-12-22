<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit;
use App\Services\HubLink;
use Illuminate\Http\Request;

/** The connection to the company's Hub (Admin → Settings). */
class HubController extends Controller
{
    /** Saves what is typed; "test" and "send now" (`then`) then use exactly that. */
    public function save(Request $request, HubLink $hub)
    {
        $data = $request->validate([
            'url' => ['nullable', 'string', 'max:300', 'regex:~^https?://[^\s<>"\']+$~i'],
            'app' => ['nullable', 'string', 'regex:/^[a-z0-9][a-z0-9-]{1,39}$/'],
            'secret' => 'nullable|string|min:16|max:200',
        ], ['url.regex' => __('admin.hub.url_invalid'), 'app.regex' => __('admin.hub.app_invalid')]);
        $enabled = $request->boolean('enabled');
        if ($enabled && (blank($data['url'] ?? null) || (blank($data['secret'] ?? null) && ! $hub->config()['has_secret']))) {
            return back()->withErrors(['hub' => __('admin.hub.need_both')]);
        }
        $before = $hub->config();
        $hub->save($enabled, (string) ($data['url'] ?? ''), (string) ($data['app'] ?? ''), $data['secret'] ?? null);
        $after = $hub->config();
        Audit::log('hub.settings_changed', null, [
            'before' => ['enabled' => $before['enabled'], 'url' => $before['url'], 'app' => $before['app']],
            'after' => ['enabled' => $after['enabled'], 'url' => $after['url'], 'app' => $after['app'], 'secret_changed' => filled($data['secret'] ?? null)],
        ]);

        return match ($request->input('then')) {
            'test' => $this->test($hub),
            'sync' => $this->send($hub),
            default => back()->with('status', __('admin.hub.saved')),
        };
    }

    private function test(HubLink $hub)
    {
        $result = $hub->test();

        return $result['ok'] ? back()->with('status', __('admin.hub.test_ok')) : back()->withErrors(['hub' => $result['message']]);
    }

    private function send(HubLink $hub)
    {
        if (! $hub->enabled()) {
            return back()->withErrors(['hub' => __('admin.hub.enable_first')]);
        }
        $result = $hub->sync();
        Audit::log('hub.synced', null, ['ok' => $result['ok']] + $result['counts']);

        return $result['ok'] ? back()->with('status', __('admin.hub.synced', ['count' => $result['counts']['matched'] ?? 0])) : back()->withErrors(['hub' => $result['message']]);
    }
}

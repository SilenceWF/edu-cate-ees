@extends('layouts.app', ['title' => __('admin.nav.settings')])
@include('admin._nav')

@section('content')
<h1 class="text-4xl sm:text-5xl">{{ __('admin.nav.settings') }}</h1>

<div class="mt-8 grid gap-6 lg:grid-cols-2">
    <section class="card">
        <h2 class="flex items-center gap-3 text-2xl">{!! icon_svg('calendar-range', 'size-6') !!}{{ __('admin.settings.campaigns') }}</h2>
        <p class="mt-2 text-muted">{{ __('admin.settings.campaigns_lead') }}</p>
        <ul class="mt-4 divide-y divide-line">
            @foreach ($campaigns as $c)
                <li class="flex items-center justify-between gap-3 py-3">
                    <span><span class="font-extrabold">{{ $c->name }}</span> <span class="text-sm text-muted">{{ $c->starts_on?->format('d/m/Y') }}{{ $c->ends_on ? ' – '.$c->ends_on->format('d/m/Y') : '' }}</span></span>
                    @if ($c->is_current)<span class="chip bg-emerald-100 text-emerald-800 !text-xs">{{ __('admin.settings.current') }}</span>
                    @else<form method="POST" action="{{ route('admin.settings.campaign') }}">@csrf<button name="make_current" value="{{ $c->id }}" class="btn-ghost btn-sm !min-h-8">{{ __('admin.settings.make_current') }}</button></form>@endif
                </li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('admin.settings.campaign') }}" class="mt-4 grid gap-3 border-t border-line pt-5 sm:grid-cols-3" onsubmit="return confirm(@js(__('admin.settings.confirm_campaign')))">
            @csrf
            <div class="sm:col-span-3"><label class="label" for="cname">{{ __('admin.settings.new_campaign') }}</label><input class="field" id="cname" name="name" placeholder="2027" required></div>
            <div><label class="label" for="cs">{{ __('admin.settings.starts') }}</label><input class="field" id="cs" type="date" name="starts_on"></div>
            <div><label class="label" for="ce">{{ __('admin.settings.ends') }}</label><input class="field" id="ce" type="date" name="ends_on"></div>
            <div class="flex items-end"><button class="btn-dark w-full">{{ __('admin.settings.start_campaign') }}</button></div>
        </form>
    </section>

    <div class="space-y-6">
        <section class="card">
            <h2 class="flex items-center gap-3 text-2xl">{!! icon_svg('tablet-smartphone', 'size-6') !!}{{ __('admin.settings.kiosk_pin') }}</h2>
            <p class="mt-2 text-muted">{{ __('admin.settings.kiosk_pin_lead') }}</p>
            <form method="POST" action="{{ route('admin.settings.kiosk-pin') }}" class="mt-4 grid gap-3 sm:grid-cols-3">
                @csrf @method('PUT')
                <input class="field" type="password" inputmode="numeric" name="pin" placeholder="{{ __('admin.settings.new_pin') }}" aria-label="{{ __('admin.settings.new_pin') }}" required autocomplete="off">
                <input class="field" type="password" inputmode="numeric" name="pin_confirmation" placeholder="{{ __('admin.settings.repeat_pin') }}" aria-label="{{ __('admin.settings.repeat_pin') }}" required autocomplete="off">
                <button class="btn-dark">{{ __('ui.action.save') }}</button>
            </form>
        </section>
        <section class="card">
            <h2 class="flex items-center gap-3 text-2xl">{!! icon_svg('badge-check', 'size-6') !!}{{ __('admin.settings.threshold') }}</h2>
            <form method="POST" action="{{ route('admin.settings.quiz') }}" class="mt-4 flex gap-3">
                @csrf @method('PUT')
                <div class="relative w-32"><input class="field pr-10" type="number" min="1" max="100" name="pass_threshold" value="{{ setting('quiz.pass_threshold', 80) }}" aria-label="{{ __('admin.settings.threshold') }}" required><span class="absolute top-1/2 right-4 -translate-y-1/2 font-bold text-muted">%</span></div>
                <button class="btn-dark">{{ __('ui.action.save') }}</button>
            </form>
        </section>
    </div>

    <section class="card">
        <h2 class="flex items-center gap-3 text-2xl">{!! icon_svg('mail', 'size-6') !!}{{ __('admin.mail.title') }}</h2>
        <p class="mt-2 text-muted">{{ __('admin.mail.lead') }}</p>
        <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
            <dt class="font-bold">{{ __('admin.mail.mailer') }}</dt><dd class="font-mono">{{ $mail->mailer() }}</dd>
            <dt class="font-bold">{{ __('admin.mail.sender') }}</dt><dd class="font-mono break-all">{{ $mail->from() ?? '—' }}</dd>
            <dt class="font-bold">{{ __('admin.mail.status') }}</dt>
            <dd>@if ($mail->canSend())<span class="chip bg-emerald-100 text-emerald-800 !text-xs">{{ __('admin.mail.on') }}</span>@elseif ($mail->configured())<span class="chip bg-amber-100 text-amber-900 !text-xs">{{ __('admin.mail.off') }}</span>@else<span class="chip bg-slate-100 text-slate-700 !text-xs">{{ __('admin.mail.not_configured') }}</span>@endif</dd>
        </dl>
        @error('mail')<p class="mt-3 rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-900">{{ $message }}</p>@enderror
        <a href="{{ route('admin.settings.mail.preview') }}" target="_blank" rel="noopener" class="btn-ghost btn-sm mt-4">{!! icon_svg('eye', 'size-4') !!}{{ __('admin.reminder.preview') }}</a>
        @if ($mail->configured())
            <div class="mt-4 flex flex-wrap gap-3">
                <form method="POST" action="{{ route('admin.settings.mail.test') }}">@csrf<button class="btn-ghost btn-sm">{!! icon_svg('send', 'size-4') !!}{{ __('admin.mail.test') }}</button></form>
                <form method="POST" action="{{ route('admin.settings.mail') }}" @unless ($mail->enabled()) onsubmit="return confirm(@js(__('admin.mail.confirm_enable')))" @endunless>
                    @csrf @method('PUT')
                    <input type="hidden" name="enabled" value="{{ $mail->enabled() ? 0 : 1 }}">
                    <button class="{{ $mail->enabled() ? 'btn-ghost' : 'btn-dark' }} btn-sm">{{ $mail->enabled() ? __('admin.mail.disable') : __('admin.mail.enable') }}</button>
                </form>
            </div>
            <p class="mt-3 text-sm text-muted">{{ __('admin.mail.hint') }}</p>
        @else
            <p class="mt-4 rounded-xl bg-canvas p-3 text-sm">{{ __('admin.mail.setup_hint') }}@if ($mail->missing() !== ['MAIL_MAILER'])<br><strong>{{ __('admin.mail.missing', ['keys' => implode(', ', $mail->missing())]) }}</strong>@endif</p>
        @endif
    </section>

    <section class="card" id="entra">
        @php($last = $entra->lastRun())
        @php($report = session('entra_report'))
        <h2 class="flex items-center gap-3 text-2xl">{!! icon_svg('refresh-cw', 'size-6') !!}{{ __('admin.entra.title') }}</h2>
        <p class="mt-2 text-muted">{{ __('admin.entra.lead') }}</p>
        @if ($entraMissing)
            <p class="mt-4 rounded-xl bg-canvas p-3 text-sm">{{ __('admin.entra.not_configured') }}<br><strong>{{ __('admin.entra.missing', ['keys' => implode(', ', $entraMissing)]) }}</strong></p>
        @endif
        <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
            <dt class="font-bold">{{ __('admin.mail.status') }}</dt>
            <dd>@if ($entra->enabled())<span class="chip bg-emerald-100 text-emerald-800 !text-xs">{{ __('admin.mail.on') }}</span>@else<span class="chip bg-slate-100 text-slate-700 !text-xs">{{ __('admin.mail.off') }}</span>@endif</dd>
            <dt class="font-bold">{{ __('admin.entra.last_run') }}</dt>
            <dd>
                @if ($last)
                    {{ local_dt($last['ran_at'] ?? null) }}
                    @if (! empty($last['error']))<span class="block font-semibold text-red-800">{{ $last['error'] }}</span>
                    @else<span class="block text-muted">{{ __('admin.entra.summary', ['accounts' => $last['accounts'] ?? 0, 'eligible' => $last['eligible'] ?? 0, 'skipped' => $last['skipped'] ?? 0]) }}</span>@endif
                    @if (! empty($last['brake']) && empty($last['applied_deactivations']))<span class="block font-semibold text-amber-800">{{ __('admin.entra.brake', ['count' => count($last['deactivate'] ?? [])]) }}</span>@endif
                @else{{ __('admin.entra.never') }}@endif
            </dd>
        </dl>
        @error('entra')<p class="mt-3 rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-900">{{ $message }}</p>@enderror

        @if ($report)
            <div class="mt-4 rounded-2xl border border-line p-4 text-sm">
                <p class="font-bold">@if ($report['dry_run']){{ __('admin.entra.dry_run_note') }} @endif{{ __('admin.entra.summary', ['accounts' => $report['accounts'], 'eligible' => $report['eligible'], 'skipped' => $report['skipped']]) }}</p>
                @foreach (['new_candidates', 'linked', 'email_updated', 'reactivate', 'deactivate', 'inactive_here', 'not_found'] as $key)
                    @if (! empty($report[$key]))
                        <details class="mt-2" @if (in_array($key, ['deactivate', 'new_candidates', 'inactive_here'])) open @endif>
                            <summary class="cursor-pointer font-bold">{{ __('admin.entra.report.'.$key) }} ({{ count($report[$key]) }})</summary>
                            <ul class="mt-1 list-disc pl-5 text-muted">@foreach ($report[$key] as $line)<li>{{ $line }}</li>@endforeach</ul>
                        </details>
                    @endif
                @endforeach
                @if ($report['brake'] && ! $report['applied_deactivations'])
                    <p class="mt-3 rounded-xl bg-amber-50 p-3 font-semibold text-amber-900">{{ __('admin.entra.brake', ['count' => count($report['deactivate'])]) }}</p>
                    @unless ($report['dry_run'])
                        <form method="POST" action="{{ route('admin.settings.entra.run') }}" class="mt-2" onsubmit="return confirm(@js(__('admin.entra.confirm_force', ['count' => count($report['deactivate'])])))">
                            @csrf<input type="hidden" name="force" value="1"><button class="btn-ghost btn-sm text-red-700">{{ __('admin.entra.force') }}</button>
                        </form>
                    @endunless
                @endif
            </div>
        @endif

        <form method="POST" action="{{ route('admin.settings.entra') }}" class="mt-4 space-y-3">
            @csrf @method('PUT')
            <label class="flex items-center gap-3 font-bold"><input type="checkbox" name="enabled" value="1" class="size-6 accent-[var(--brand)]" @checked($entra->enabled())>{{ __('admin.entra.enabled') }}</label>
            <div>
                <label class="label" for="exclusions">{{ __('admin.entra.exclusions') }}</label>
                <textarea class="field min-h-24 font-mono text-sm" id="exclusions" name="exclusions" rows="3" placeholder="abxvan*">{{ setting('entra_sync.exclusions') }}</textarea>
                <p class="mt-1 text-sm text-muted">{{ __('admin.entra.exclusions_hint') }}</p>
            </div>
            <button class="btn-dark btn-sm">{{ __('ui.action.save') }}</button>
        </form>
        @unless ($entraMissing)
            <div class="mt-4 flex flex-wrap gap-3 border-t border-line pt-4">
                <form method="POST" action="{{ route('admin.settings.entra.run') }}">@csrf<input type="hidden" name="dry_run" value="1"><button class="btn-ghost btn-sm">{!! icon_svg('flask-conical', 'size-4') !!}{{ __('admin.entra.dry_run') }}</button></form>
                @if ($entra->enabled())
                    <form method="POST" action="{{ route('admin.settings.entra.run') }}">@csrf<button class="btn-dark btn-sm">{!! icon_svg('refresh-cw', 'size-4') !!}{{ __('admin.entra.run_now') }}</button></form>
                @endif
                <a href="{{ route('admin.entra.pending') }}" class="btn-ghost btn-sm">{!! icon_svg('user-plus', 'size-4') !!}{{ __('admin.entra.pending_title') }} ({{ \App\Models\EntraCandidate::pendingCount() }})</a>
            </div>
            <p class="mt-3 text-sm text-muted">{{ __('admin.entra.schedule_hint') }}</p>
        @endunless
    </section>

    <section class="card" id="hub">
        <h2 class="flex items-center gap-3 text-2xl">{!! icon_svg('bell-ring', 'size-6') !!}{{ __('admin.hub.title') }}</h2>
        <p class="mt-2 text-muted">{{ __('admin.hub.lead') }}</p>
        <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
            <dt class="font-bold">{{ __('admin.mail.status') }}</dt>
            <dd>@if ($hub['enabled'])<span class="chip bg-emerald-100 text-emerald-800 !text-xs">{{ __('admin.mail.on') }}</span>@else<span class="chip bg-slate-100 text-slate-700 !text-xs">{{ __('admin.mail.off') }}</span>@endif</dd>
            <dt class="font-bold">{{ __('admin.hub.last') }}</dt>
            <dd>
                @if ($hub['last'])
                    {{ local_dt($hub['last']['at'] ?? null) }}
                    @if (empty($hub['last']['ok']))<span class="block font-semibold text-red-800">{{ $hub['last']['message'] ?? '' }}</span>
                    @elseif (isset($hub['last']['counts']['matched']))<span class="block text-muted">{{ __('admin.hub.summary', ['matched' => $hub['last']['counts']['matched'], 'unknown' => $hub['last']['counts']['unknown'] ?? 0]) }}</span>@endif
                @else{{ __('admin.hub.never') }}@endif
            </dd>
        </dl>
        @error('hub')<p class="mt-3 rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-900" role="alert">{{ $message }}</p>@enderror
        <form method="POST" action="{{ route('admin.settings.hub') }}" class="mt-4 space-y-3">
            @csrf @method('PUT')
            <label class="flex items-center gap-3 font-bold"><input type="checkbox" name="enabled" value="1" class="size-6 accent-[var(--brand)]" @checked($hub['enabled'])>{{ __('admin.hub.enabled') }}</label>
            <div>
                <label class="label" for="hub-url">{{ __('admin.hub.url') }}</label>
                <input class="field" id="hub-url" name="url" type="url" maxlength="300" value="{{ old('url', $hub['url']) }}" placeholder="https://hub.company.local" autocomplete="off">
                @error('url')<p class="mt-1 text-sm font-semibold text-red-800">{{ $message }}</p>@enderror
                <p class="mt-1 text-sm text-muted">{{ __('admin.hub.url_hint') }}</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="label" for="hub-app">{{ __('admin.hub.app') }}</label>
                    <input class="field font-mono" id="hub-app" name="app" maxlength="40" value="{{ old('app', $hub['app']) }}" autocomplete="off">
                    @error('app')<p class="mt-1 text-sm font-semibold text-red-800">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="hub-secret">{{ __('admin.hub.secret') }}</label>
                    <input class="field font-mono" id="hub-secret" name="secret" type="password" maxlength="200" autocomplete="new-password" placeholder="{{ $hub['has_secret'] ? '••••••••' : 'hub_…' }}">
                    @error('secret')<p class="mt-1 text-sm font-semibold text-red-800">{{ $message }}</p>@enderror
                </div>
            </div>
            <p class="text-sm text-muted">{{ __('admin.hub.secret_hint') }}</p>
            {{-- One form: testing or sending saves what is typed first, so a secret just pasted is the one used. --}}
            <div class="flex flex-wrap gap-3 border-t border-line pt-4">
                <button class="btn-dark btn-sm">{{ __('ui.action.save') }}</button>
                <button class="btn-ghost btn-sm" name="then" value="test">{!! icon_svg('flask-conical', 'size-4') !!}{{ __('admin.hub.test') }}</button>
                <button class="btn-ghost btn-sm" name="then" value="sync">{!! icon_svg('refresh-cw', 'size-4') !!}{{ __('admin.hub.sync_now') }}</button>
            </div>
        </form>
        <p class="mt-3 text-sm text-muted">{{ __('admin.hub.schedule_hint') }}</p>
        <p class="mt-2 text-sm text-muted">{{ __('admin.hub.link_to') }} <code class="break-all font-bold" translate="no">{{ rtrim((string) config('app.url'), '/') }}/</code></p>
    </section>

    <section class="card">
        <h2 class="flex items-center gap-3 text-2xl">{!! icon_svg('image', 'size-6') !!}{{ __('admin.logo.title') }}</h2>
        <p class="mt-2 text-muted">{{ __('admin.logo.lead') }}</p>
        <div class="mt-4 flex items-center gap-4 rounded-2xl bg-header p-5 text-white">
            @include('partials.logo')
            @unless ($logoUrl)<span class="text-sm text-white/60">· {{ __('admin.logo.none') }}</span>@endunless
        </div>
        @error('logo')<p class="mt-3 rounded-xl bg-red-50 p-3 font-semibold text-red-900">{{ $message }}</p>@enderror
        <form method="POST" action="{{ route('admin.settings.logo') }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap gap-3">
            @csrf
            <input type="file" name="logo" accept=".svg,.png,.jpg,.jpeg,.webp,image/svg+xml,image/png,image/jpeg,image/webp" required class="field flex-1 py-2.5" aria-label="{{ __('admin.logo.title') }}">
            <button class="btn-dark">{!! icon_svg('upload', 'size-5') !!}{{ __('admin.logo.upload') }}</button>
        </form>
        <p class="mt-2 text-sm text-muted">{{ __('admin.logo.hint') }}</p>
        @if ($logoUrl)
            <form method="POST" action="{{ route('admin.settings.logo.remove') }}" class="mt-3" onsubmit="return confirm(@js(__('admin.logo.confirm_remove')))">@csrf @method('DELETE')<button class="btn-ghost btn-sm text-red-700">{!! icon_svg('trash-2', 'size-4') !!}{{ __('admin.logo.remove') }}</button></form>
        @endif

        <div class="mt-6 border-t border-line pt-5">
            <h3 class="text-lg">{{ __('admin.favicon.title') }}</h3>
            <p class="mt-1 text-sm text-muted">{{ __('admin.favicon.lead') }}</p>
            <div class="mt-3 flex items-center gap-3">
                @if ($faviconUrl ?? null)
                    <span class="flex size-12 items-center justify-center rounded-xl border border-line bg-white"><img src="{{ $faviconUrl }}" alt="" class="size-8 object-contain"></span>
                    <span class="flex size-12 items-center justify-center rounded-xl bg-[#202124]"><img src="{{ $faviconUrl }}" alt="" class="size-8 object-contain"></span>
                    <span class="text-sm text-muted">{{ __('admin.favicon.preview') }}</span>
                @else
                    <span class="text-sm text-muted">{{ __('admin.favicon.none') }}</span>
                @endif
            </div>
            @error('favicon')<p class="mt-3 rounded-xl bg-red-50 p-3 font-semibold text-red-900">{{ $message }}</p>@enderror
            <form method="POST" action="{{ route('admin.settings.favicon') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap gap-3">
                @csrf
                <input type="file" name="favicon" accept=".ico,.png,.svg,image/x-icon,image/png,image/svg+xml" required class="field flex-1 py-2.5" aria-label="{{ __('admin.favicon.title') }}">
                <button class="btn-dark">{!! icon_svg('upload', 'size-5') !!}{{ __('admin.logo.upload') }}</button>
            </form>
            @if ($faviconUrl ?? null)
                <form method="POST" action="{{ route('admin.settings.favicon.remove') }}" class="mt-3">@csrf @method('DELETE')<button class="btn-ghost btn-sm text-red-700">{!! icon_svg('trash-2', 'size-4') !!}{{ __('admin.favicon.remove') }}</button></form>
            @endif
        </div>

        <div class="mt-6 border-t border-line pt-5" id="signature">
            <h3 class="text-lg">{{ __('admin.signature.title') }}</h3>
            <p class="mt-1 text-sm text-muted">{{ __('admin.signature.lead', ['name' => setting('company.signatory.name') ?: '—']) }}</p>
            <div class="mt-3 flex min-h-20 items-center rounded-xl border border-line bg-white p-3">
                @if ($signatureUri)<img src="{{ $signatureUri }}" alt="" class="max-h-20 max-w-full">@else<span class="text-sm text-muted">{{ __('admin.signature.none') }}</span>@endif
            </div>
            @error('signature')<p class="mt-3 rounded-xl bg-red-50 p-3 font-semibold text-red-900">{{ $message }}</p>@enderror
            <form method="POST" action="{{ route('admin.settings.signature') }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap gap-3">
                @csrf
                <input type="file" name="signature" accept=".svg,.png,image/svg+xml,image/png" required class="field flex-1 py-2.5" aria-label="{{ __('admin.signature.title') }}">
                <button class="btn-dark">{!! icon_svg('upload', 'size-5') !!}{{ __('admin.logo.upload') }}</button>
            </form>
            <p class="mt-2 text-sm text-muted">{{ __('admin.signature.hint') }}</p>
            @if ($signatureUri)
                <form method="POST" action="{{ route('admin.settings.signature.remove') }}" class="mt-3" onsubmit="return confirm(@js(__('admin.signature.confirm_remove')))">@csrf @method('DELETE')<button class="btn-ghost btn-sm text-red-700">{!! icon_svg('trash-2', 'size-4') !!}{{ __('admin.signature.remove') }}</button></form>
            @endif
        </div>
    </section>

    <section class="card">
        <h2 class="flex items-center gap-3 text-2xl">{!! icon_svg('package', 'size-6') !!}{{ __('admin.settings.pack') }}</h2>
        <p class="mt-2 text-muted">{{ __('admin.settings.pack_lead') }}</p>
        <p class="mt-2 text-sm text-muted">{{ __('admin.settings.pack_limit', ['mb' => \App\Support\SystemCheck::uploadLimitMb()]) }} <code class="font-mono">php artisan pack:install &lt;zip&gt;</code></p>
        <p class="mt-3 text-sm font-bold">{{ setting('pack.slug') }} · v{{ setting('pack.version') }} · {{ local_dt(setting('pack.installed_at')) }}</p>
        <form method="POST" action="{{ route('admin.settings.pack') }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap gap-3">
            @csrf
            <input type="file" name="pack" accept=".zip" required class="field flex-1 py-2.5" aria-label="{{ __('admin.settings.pack') }}">
            <button class="btn-dark">{!! icon_svg('upload', 'size-5') !!}{{ __('admin.settings.pack_upload') }}</button>
        </form>
        <a href="{{ route('admin.settings.pack.export') }}" class="btn-ghost mt-3">{!! icon_svg('download', 'size-5') !!}{{ __('admin.settings.pack_export') }}</a>
    </section>

    <section class="card">
        <h2 class="flex items-center gap-3 text-2xl">{!! icon_svg('shield-check', 'size-6') !!}{{ __('admin.settings.integrity') }}</h2>
        <p class="mt-2 text-muted">{{ __('admin.settings.integrity_lead') }}</p>
        @if ($brokenLink)
            <p class="mt-4 rounded-2xl bg-red-50 p-4 font-bold text-red-900">{{ __('admin.settings.integrity_broken', ['id' => $brokenLink]) }}</p>
        @else
            <p class="mt-4 flex items-center gap-3 rounded-2xl bg-emerald-50 p-4 font-bold text-emerald-900">{!! icon_svg('circle-check', 'size-6') !!}{{ __('admin.settings.integrity_ok') }}</p>
        @endif
    </section>

    <section class="card lg:col-span-2">
        <h2 class="flex items-center gap-3 text-2xl">{!! icon_svg('server', 'size-6') !!}{{ __('admin.system.title') }}</h2>
        <p class="mt-2 text-muted">{{ __('admin.system.lead') }}</p>
        <ul class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($system as $row)
                <li @class(['flex items-start gap-3 rounded-xl p-3', 'bg-emerald-50 text-emerald-900' => $row['ok'], 'bg-red-50 text-red-900' => ! $row['ok'] && empty($row['optional']), 'bg-amber-50 text-amber-900' => ! $row['ok'] && ! empty($row['optional'])])>
                    {!! icon_svg($row['ok'] ? 'circle-check' : (empty($row['optional']) ? 'circle-x' : 'circle-alert'), 'size-5 shrink-0 mt-0.5') !!}
                    <span class="min-w-0"><span class="block font-bold">{{ $row['label'] }}</span>@if ($row['detail'])<span class="block text-sm break-all opacity-80">{{ $row['detail'] }}</span>@endif</span>
                </li>
            @endforeach
        </ul>
    </section>
</div>
@endsection

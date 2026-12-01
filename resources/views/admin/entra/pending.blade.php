@extends('layouts.app', ['title' => __('admin.entra.pending_title')])
@include('admin._nav')

@section('content')
<a href="{{ route('admin.dashboard') }}#people" class="inline-flex items-center gap-2 font-bold text-muted hover:text-ink">{!! icon_svg('arrow-left', 'size-5') !!}{{ __('ui.action.back') }}</a>
<h1 class="mt-5 text-4xl sm:text-5xl">{{ __('admin.entra.pending_title') }}</h1>
<p class="mt-3 max-w-3xl text-muted">{{ __('admin.entra.pending_lead') }}</p>
<p class="mt-2 text-sm text-muted">{{ __('admin.entra.last_run') }}: <span class="font-bold">{{ ($lastRun['ran_at'] ?? null) ? local_dt($lastRun['ran_at']) : __('admin.entra.never') }}</span></p>

<nav class="mt-6 flex gap-2 text-sm font-bold">
    @foreach (['pending', 'ignored'] as $t)
        <a href="{{ route('admin.entra.pending', $t === 'ignored' ? ['tab' => 'ignored'] : []) }}" @class(['rounded-xl px-4 py-2', 'bg-ink text-white' => $tab === $t, 'bg-white border border-line hover:border-ink' => $tab !== $t])>
            {{ __('admin.entra.tab_'.$t) }} <span class="opacity-70">({{ $counts[$t] ?? 0 }})</span>
        </a>
    @endforeach
</nav>

@error('ids')<p class="mt-4 rounded-xl bg-red-50 p-3 font-semibold text-red-900">{{ $message }}</p>@enderror

@if ($tab === 'pending')
    <form method="POST" action="{{ route('admin.entra.approve') }}" class="mt-4" x-data="{ all: false }">
        @csrf
        @if ($candidates->isNotEmpty())
            <div class="card grid gap-3 !p-5 sm:grid-cols-2 lg:grid-cols-3">
                <div><label class="label" for="g">{{ __('admin.cols.group') }}</label>
                    <select class="field" id="g" name="training_group_id" required>
                        <option value="">—</option>
                        @foreach ($groups as $g)<option value="{{ $g->id }}" @selected(old('training_group_id') == $g->id)>{{ loc($g->name) }} · {{ loc($g->track?->name) }}</option>@endforeach
                    </select></div>
                <div><label class="label" for="d">{{ __('admin.cols.department') }}</label>
                    <select class="field" id="d" name="department_id">
                        <option value="">—</option>
                        @foreach ($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id') == $d->id)>{{ $d->name }}</option>@endforeach
                    </select></div>
                @if (auth()->user()->hasRole('admin'))
                    <div><label class="label" for="r">{{ __('admin.cols.role') }}</label>
                        <select class="field" id="r" name="role">
                            @foreach (\App\Models\User::ROLES as $role)<option value="{{ $role }}" @selected(old('role', 'employee') === $role)>{{ __('admin.roles.'.$role) }}</option>@endforeach
                        </select></div>
                @endif
                <div class="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-3">
                    <button class="btn-dark">{!! icon_svg('user-plus', 'size-5') !!}{{ __('admin.entra.add_selected') }}</button>
                    <button class="btn-ghost" formaction="{{ route('admin.entra.ignore') }}" formnovalidate>{!! icon_svg('eye-off', 'size-5') !!}{{ __('admin.entra.ignore_selected') }}</button>
                </div>
            </div>
        @endif

        <div class="card mt-4 overflow-x-auto !p-0">
            <table class="table-clean">
                <thead><tr>
                    <th class="w-10">@if ($candidates->isNotEmpty())<input type="checkbox" class="size-5 accent-[var(--brand)]" x-model="all" @change="$root.querySelectorAll('input[name=\'ids[]\']').forEach(c => c.checked = all)" aria-label="{{ __('admin.entra.select_all') }}">@endif</th>
                    <th>{{ __('admin.cols.name') }}</th><th>{{ __('admin.entra.job_title') }}</th><th>{{ __('admin.entra.entra_department') }}</th><th>{{ __('admin.entra.first_seen') }}</th>
                </tr></thead>
                <tbody>
                @forelse ($candidates as $c)
                    <tr class="hover:bg-canvas/60">
                        <td><input type="checkbox" name="ids[]" value="{{ $c->id }}" id="c{{ $c->id }}" class="size-5 accent-[var(--brand)]" @checked(in_array($c->id, (array) old('ids', [])))></td>
                        <td><label for="c{{ $c->id }}" class="cursor-pointer"><span class="font-extrabold">{{ $c->name }}</span><br><span class="text-xs text-muted break-all">{{ $c->address() }}</span></label></td>
                        <td class="text-muted">{{ $c->job_title ?? '—' }}</td>
                        <td class="text-muted">{{ $c->department_hint ?? '—' }}</td>
                        <td class="text-muted whitespace-nowrap">{{ local_dt($c->first_seen_at, 'd/m/Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="!py-10 text-center text-muted">{{ __('admin.entra.empty') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </form>
@else
    <div class="card mt-4 overflow-x-auto !p-0">
        <table class="table-clean">
            <thead><tr><th>{{ __('admin.cols.name') }}</th><th>{{ __('admin.entra.job_title') }}</th><th>{{ __('admin.audit.when') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($candidates as $c)
                <tr>
                    <td><span class="font-extrabold">{{ $c->name }}</span><br><span class="text-xs text-muted break-all">{{ $c->address() }}</span></td>
                    <td class="text-muted">{{ $c->job_title ?? '—' }}</td>
                    <td class="text-muted whitespace-nowrap">{{ local_dt($c->decided_at, 'd/m/Y') }}</td>
                    <td class="text-right"><form method="POST" action="{{ route('admin.entra.restore', $c) }}">@csrf<button class="btn-ghost btn-sm">{!! icon_svg('undo-2', 'size-4') !!}{{ __('admin.entra.restore') }}</button></form></td>
                </tr>
            @empty
                <tr><td colspan="4" class="!py-10 text-center text-muted">{{ __('admin.entra.empty_ignored') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endif
@endsection

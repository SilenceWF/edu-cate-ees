<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\EntraCandidate;
use App\Models\TrainingGroup;
use App\Models\User;
use App\Services\Audit;
use App\Services\EntraSync;
use App\Services\RosterImporter;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/** The Microsoft 365 waiting list (admin + HR) and the sync settings (admin). */
class EntraController extends Controller
{
    public function pending(Request $request)
    {
        $tab = $request->query('tab') === 'ignored' ? 'ignored' : 'pending';

        return view('admin.entra.pending', [
            'tab' => $tab,
            'candidates' => EntraCandidate::where('status', $tab)->orderBy('name')->get(),
            'counts' => EntraCandidate::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'groups' => TrainingGroup::with('track')->orderBy('sort_order')->get(),
            'departments' => Department::orderBy('name')->get(),
            'lastRun' => app(EntraSync::class)->lastRun(),
        ]);
    }

    /** Add one or more waiting people to the platform with the chosen group / department / role. */
    public function approve(Request $request, RosterImporter $importer)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:entra_candidates,id',
            'training_group_id' => 'required|exists:training_groups,id',
            'department_id' => 'nullable|exists:departments,id',
            'role' => ['nullable', Rule::in(User::ROLES)],
        ], ['ids.required' => __('admin.entra.pick_someone')]);
        $role = $request->user()->hasRole('admin') ? ($data['role'] ?? 'employee') : 'employee';

        $added = [];
        $skipped = [];
        DB::transaction(function () use ($data, $role, $importer, &$added, &$skipped) {
            foreach (EntraCandidate::whereIn('id', $data['ids'])->where('status', 'pending')->get() as $c) {
                $address = Str::lower((string) $c->address());
                if (User::where('microsoft_id', $c->microsoft_id)->orWhere('email', $address)->exists()) {
                    $skipped[] = $c->name;
                    $c->delete();

                    continue;
                }

                $user = User::create([
                    'name' => $c->name,
                    'email' => $address ?: null,
                    'microsoft_id' => $c->microsoft_id,
                    'role' => $role,
                    'training_group_id' => $data['training_group_id'],
                    'department_id' => $data['department_id'] ?? null,
                    'is_active' => true,
                ]);
                $user->load('group.track');
                if ($user->effectiveTrack()?->kiosk_enabled) {
                    $user->update(['employee_code' => $importer->newEmployeeCode()]);
                }

                Audit::log('user.created', $user, [
                    'source' => 'microsoft_365',
                    'after' => $user->only(['name', 'email', 'role', 'training_group_id', 'department_id', 'is_active']),
                ]);
                Audit::log('entra.candidate_approved', $user, ['microsoft_id' => $c->microsoft_id, 'job_title' => $c->job_title]);
                $c->delete();
                $added[] = $user->name;
            }
        });

        $status = trans_choice('admin.entra.added', count($added), ['count' => count($added), 'names' => implode(', ', $added)]);
        if ($skipped) {
            $status .= ' '.__('admin.entra.already_there', ['names' => implode(', ', $skipped)]);
        }

        return back()->with('status', $status);
    }

    public function ignore(Request $request)
    {
        $ids = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer'], ['ids.required' => __('admin.entra.pick_someone')])['ids'];
        foreach (EntraCandidate::whereIn('id', $ids)->where('status', 'pending')->get() as $c) {
            $c->update(['status' => 'ignored', 'decided_by_user_id' => $request->user()->id, 'decided_at' => now()]);
            Audit::log('entra.candidate_ignored', null, ['name' => $c->name, 'email' => $c->address(), 'microsoft_id' => $c->microsoft_id]);
        }

        return back()->with('status', __('admin.entra.ignored_done'));
    }

    public function restore(Request $request, EntraCandidate $candidate)
    {
        $candidate->update(['status' => 'pending', 'decided_by_user_id' => null, 'decided_at' => null]);
        Audit::log('entra.candidate_restored', null, ['name' => $candidate->name, 'email' => $candidate->address()]);

        return back()->with('status', __('admin.entra.restored', ['name' => $candidate->name]));
    }

    // ── Settings (admin only) ─────────────────────────────────────────────

    public function settings(Request $request, Settings $settings)
    {
        $data = $request->validate(['exclusions' => 'nullable|string|max:5000']);
        $before = (array) $settings->get('entra_sync', []);
        $after = [
            'enabled' => $request->boolean('enabled'),
            'exclusions' => trim(str_replace("\r\n", "\n", (string) ($data['exclusions'] ?? ''))),
        ];
        $settings->set('entra_sync', $after);
        Audit::log('entra.settings_changed', null, ['before' => $before ?: null, 'after' => $after]);

        return redirect()->to(route('admin.settings').'#entra')->with('status', __('admin.settings.saved'));
    }

    public function run(Request $request, EntraSync $sync)
    {
        $dry = $request->boolean('dry_run');
        if (! $dry && ! $sync->enabled()) {
            return redirect()->to(route('admin.settings').'#entra')->withErrors(['entra' => __('admin.entra.enable_first')]);
        }

        try {
            $report = $sync->run($dry, $request->boolean('force'), $request->user());
        } catch (RuntimeException $e) {
            return redirect()->to(route('admin.settings').'#entra')->withErrors(['entra' => $e->getMessage()]);
        }

        return redirect()->to(route('admin.settings').'#entra')->with('entra_report', $report)
            ->with('status', $dry ? __('admin.entra.dry_done') : __('admin.entra.done'));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\ProjectAudit;
use App\Services\ProjectSettings;
use App\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class SystemManagementController extends Controller
{
    public function settings(Request $request): View
    {
        return view('admin.settings', ['period' => $request->routeIs('admin.period'), 'project' => ProjectSettings::current()]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:80', 'goal' => 'required|integer|min:100|max:'.config('wellpoint.evidence.max_steps')]);
        $actor = $this->member($request);
        DB::transaction(function () use ($actor, $data): void {
            ProjectSettings::save($actor, 'project.name', $data['name']);
            ProjectSettings::save($actor, 'steps.default_daily_goal', (int) $data['goal']);
        });

        return back()->with('success', 'บันทึกการตั้งค่าแล้ว');
    }

    public function savePeriod(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => 'required|integer|between:2400,3000', 'start' => 'required|date_format:Y-m-d',
            'end' => 'required|date_format:Y-m-d|after_or_equal:start',
        ]);
        $actor = $this->member($request);
        DB::transaction(function () use ($actor, $data): void {
            ProjectSettings::save($actor, 'project.year_be', (int) $data['year']);
            ProjectSettings::save($actor, 'project.period', ['start' => $data['start'], 'end' => $data['end']]);
        });

        return back()->with('success', 'บันทึกรอบโครงการแล้ว');
    }

    public function roles(Request $request): View
    {
        $request->validate(['q' => 'nullable|string|max:120']);
        $search = $request->string('q')->trim()->toString();

        return view('admin.roles', [
            'search' => $search, 'roles' => ['staff' => 'ผู้ใช้ทั่วไป', 'admin' => 'ผู้ดูแลระบบ', 'super-admin' => 'ผู้ดูแลระบบสูงสุด'],
            'items' => User::query()->with('roles')->whereNotNull('approved_at')->where('status', 'active')
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('name', "%{$search}%")->orWhereLike('email', "%{$search}%")))
                ->orderBy('name')->orderBy('id')->paginate()->withQueryString(),
        ]);
    }

    public function assign(Request $request, int $participant): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::enum(UserRole::class)], 'confirm' => 'accepted']);
        $actor = $this->member($request);
        abort_if($actor->id === $participant, 403);
        DB::transaction(function () use ($actor, $participant, $data): void {
            $target = User::query()->whereNotNull('approved_at')->where('status', 'active')->lockForUpdate()->findOrFail($participant);
            abort_if(str_starts_with((string) $target->employee_no, 'DEMO-'), 403);
            $previous = $target->getRoleNames()->all();
            $target->syncRoles([$data['role']]);
            ProjectAudit::record($actor, $target, 'roles.assigned', ['previous' => $previous, 'role' => $data['role']]);
        });

        return back()->with('success', 'บันทึกบทบาทแล้ว');
    }

    public function audit(): View
    {
        return view('admin.audit', ['items' => AuditLog::query()->with('user:id,name')->latest('id')->paginate()]);
    }

    public function privacy(): View
    {
        return view('admin.privacy', [
            'items' => DB::table('account_deletion_requests as reviews')->leftJoin('users', 'users.id', '=', 'reviews.user_id')
                ->select('reviews.*', 'users.name')->orderByRaw('CASE WHEN resolved_at IS NULL THEN 0 ELSE 1 END')
                ->latest('reviews.id')->paginate(),
        ]);
    }

    public function resolve(Request $request, int $review): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'regex:/\A[A-Za-z0-9_-]{1,80}\z/D']]);
        DB::transaction(function () use ($request, $review, $data): void {
            $updated = DB::table('account_deletion_requests')->where('id', $review)->whereNull('resolved_at')
                ->update(['reference' => $data['reference'], 'resolved_at' => now()]);
            abort_unless($updated === 1, 404);
            $actor = $this->member($request);
            ProjectAudit::record($actor, $actor, 'privacy.reviewed', ['request' => $review, 'reference' => $data['reference']]);
        });

        return back()->with('success', 'บันทึกผลการตรวจสอบแล้ว');
    }

    public function status(): View
    {
        Artisan::call('wellpoint:health', ['--no-interaction' => true]);

        return view('admin.status', ['health' => json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)]);
    }

    public function authentik(): View
    {
        $config = config('oidc.connections.authentik');

        return view('admin.authentik', [
            'ready' => filled($config['base_url']) && filled($config['client_id']) && filled($config['client_secret']),
            'host' => parse_url((string) $config['base_url'], PHP_URL_HOST), 'redirect' => $config['redirect'],
            'logout' => $config['post_logout_redirect_uri'], 'timeouts' => ProjectSettings::timeouts(),
        ]);
    }

    public function configure(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'http_timeout' => 'required|integer|between:5,30',
            'http_connect_timeout' => 'required|integer|between:2,15|lte:http_timeout',
        ]);
        ProjectSettings::save($this->member($request), 'authentik.timeouts', [
            'http_timeout' => (int) $data['http_timeout'], 'http_connect_timeout' => (int) $data['http_connect_timeout'],
        ]);

        return back()->with('success', 'บันทึกเวลาเชื่อมต่อ Authentik แล้ว');
    }
}

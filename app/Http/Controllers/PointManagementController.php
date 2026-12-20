<?php

namespace App\Http\Controllers;

use App\Enums\PointTransactionType;
use App\Models\PointRule;
use App\Models\User;
use App\Services\PointLedger;
use App\Services\ProjectAudit;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Ramsey\Uuid\Uuid;

final class PointManagementController extends Controller
{
    /** @return Builder<User> */
    private function participants(User $actor): Builder
    {
        return User::query()->where('status', 'active')->whereNotNull('approved_at')->whereKeyNot($actor->id)
            ->whereDoesntHave('roles', fn ($roles) => $roles->where('name', '!=', UserRole::Staff->value));
    }

    public function index(Request $request): View
    {
        $request->validate(['q' => 'nullable|string|max:120', 'member' => 'nullable|integer|min:1']);
        $search = $request->string('q')->trim()->toString();
        $query = $this->participants($this->member($request));
        $selected = $request->integer('member') ? (clone $query)->with('pointWallet')->findOrFail($request->integer('member')) : null;

        return view('admin.points', [
            'search' => $search, 'selected' => $selected,
            'members' => $query->with(['department', 'pointWallet'])->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('name', "%{$search}%")->orWhereLike('employee_no', "%{$search}%")->orWhereLike('email', "%{$search}%")))
                ->orderBy('name')->orderBy('id')->paginate()->withQueryString(),
            'history' => $selected?->pointTransactions()->latest('id')->paginate(pageName: 'history')->withQueryString(),
        ]);
    }

    public function adjust(Request $request, int $participant, PointLedger $ledger): RedirectResponse
    {
        $data = $request->validate([
            'request_id' => 'required|uuid',
            'amount' => 'required|integer|between:-1000000,1000000|not_in:0,-0,+0',
            'reason' => 'required|string|min:3|max:500',
        ]);
        $actor = $this->member($request);
        DB::transaction(function () use ($actor, $participant, $ledger, $data): void {
            $member = $this->participants($actor)->lockForUpdate()->findOrFail($participant);
            $key = Uuid::uuid5(Uuid::NAMESPACE_URL, "wellpoint:adjust:{$actor->id}:{$participant}:{$data['request_id']}")->toString();
            $entry = $ledger->post($member->id, $actor, PointTransactionType::Adjustment, (int) $data['amount'],
                now(config('wellpoint.display_timezone'))->toDateString(), ['reason' => $data['reason']], $key);
            if ($entry->wasRecentlyCreated) {
                ProjectAudit::record($actor, $entry, 'points.adjusted', ['member' => $member->id, 'amount' => $entry->amount]);
            }
        }, 3);

        return back()->with('success', 'บันทึกรายการปรับคะแนนแล้ว');
    }

    public function rules(Request $request): View
    {
        $rules = PointRule::query()->where('rule_type', 'step_tier');

        return view('admin.rules', [
            'editing' => $request->integer('edit') ? (clone $rules)->findOrFail($request->integer('edit')) : null,
            'items' => $rules->latest('effective_from')->orderBy('minimum_value')->orderBy('id')->paginate(),
        ]);
    }

    public function saveRule(Request $request, ?int $rule = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:150', 'minimum_value' => 'required|integer|between:0,1000000',
            'maximum_value' => 'present|nullable|integer|gte:minimum_value|max:1000000',
            'points' => 'required|integer|between:0,1000000', 'daily_cap' => 'present|nullable|integer|between:0,1000000',
            'priority' => 'required|integer|between:0,32767', 'effective_from' => 'required|date_format:Y-m-d',
            'effective_until' => 'present|nullable|date_format:Y-m-d|after_or_equal:effective_from', 'is_active' => 'required|boolean',
        ]);
        DB::transaction(function () use ($request, $data, $rule): void {
            $item = $rule === null ? new PointRule : PointRule::query()->where('rule_type', 'step_tier')->lockForUpdate()->findOrFail($rule);
            if (PointRule::query()->when($rule, fn ($q) => $q->whereKeyNot($rule))->where('name', $data['name'])->whereDate('effective_from', $data['effective_from'])->exists()) {
                throw ValidationException::withMessages(['name' => 'ชื่อเกณฑ์และวันเริ่มต้นซ้ำกับรายการเดิม']);
            }
            $item->fill([...$data, 'rule_type' => 'step_tier'])->save();
            ProjectAudit::record($this->member($request), $item, 'points.rule_saved', $data);
        });

        return to_route('admin.rules')->with('success', 'บันทึกเกณฑ์คะแนนแล้ว');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\User;
use App\Services\ProjectAudit;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class ParticipantController extends Controller
{
    private const STATUSES = [
        'pending' => 'รออนุมัติ',
        'approved' => 'อนุมัติแล้ว',
        'rejected' => 'ไม่อนุมัติ',
        'suspended' => 'ระงับการใช้งาน',
    ];

    /** @return Builder<User> */
    private function participants(User $actor): Builder
    {
        return User::query()
            ->whereKeyNot($actor->id)
            ->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('name', '!=', UserRole::Staff->value));
    }

    public function index(Request $request): View|RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $participants = $this->participants($actor);
        $active = (clone $participants)->where('status', 'active');
        $search = is_string($request->query('q')) ? $request->string('q')->trim()->substr(0, 120)->toString() : '';
        $filter = $request->query('status');
        $filter = is_string($filter) && isset(self::STATUSES[$filter]) ? $filter : '';

        $items = (clone $participants)->with('department:id,name');
        if ($filter !== '') {
            $items->where('status', in_array($filter, ['pending', 'approved'], true) ? '=' : '!=', 'active');
            if (in_array($filter, ['pending', 'rejected'], true)) {
                $items->whereNull('approved_at');
            } else {
                $items->whereNotNull('approved_at');
            }
        }

        if ($search !== '') {
            $items->where(fn (Builder $query) => $query
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('email', "%{$search}%")
                ->orWhereLike('employee_no', "%{$search}%"));
        }

        $page = $items->orderByRaw("CASE WHEN status = 'active' AND approved_at IS NULL THEN 0 ELSE 1 END")
            ->latest('id')->paginate(columns: ['id', 'name', 'email', 'employee_no', 'department_id', 'status', 'approved_at', 'created_at'])
            ->withQueryString();
        if ($page->currentPage() > $page->lastPage()) {
            $request->session()->keep(['success', 'errors']);

            return redirect()->to($page->url($page->lastPage()));
        }

        return view('project.participants', [
            'search' => $search,
            'filter' => $filter,
            'statuses' => self::STATUSES,
            'total' => $participants->count(),
            'pending' => (clone $active)->whereNull('approved_at')->count(),
            'approved' => $active->whereNotNull('approved_at')->count(),
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'items' => $page,
        ]);
    }

    public function update(Request $request, int $participant): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $data = $request->validate([
            'decision' => ['required', 'string', Rule::in(['approve', 'reject', 'reopen', 'suspend', 'restore', 'department'])],
            'department_id' => [
                'exclude_unless:decision,department', 'present', 'nullable', 'integer',
                Rule::exists(Department::class, 'id')->where('is_active', true)->whereNull('deleted_at'),
            ],
        ], [
            'decision.in' => 'กรุณาเลือกการดำเนินการที่ถูกต้อง',
            'department_id.exists' => 'กรุณาเลือกหน่วยงานที่เปิดใช้งานอยู่',
        ]);

        DB::transaction(function () use ($actor, $participant, $data): void {
            $user = $this->participants($actor)->lockForUpdate()->findOrFail($participant);
            $previous = $user->participationStatus();

            $changes = match ([$previous, $data['decision']]) {
                ['pending', 'approve'] => ['approved_at' => now(), 'joined_project_at' => $user->joined_project_at ?? now()],
                ['pending', 'reject'] => ['status' => 'inactive'],
                ['rejected', 'reopen'], ['suspended', 'restore'] => ['status' => 'active'],
                ['approved', 'suspend'] => ['status' => 'suspended'],
                ['approved', 'department'] => ['department_id' => $data['department_id']],
                default => throw ValidationException::withMessages(['decision' => 'สถานะผู้เข้าร่วมเปลี่ยนไปแล้ว กรุณาตรวจสอบอีกครั้ง']),
            };

            $user->update($changes);
            $event = $data['decision'] === 'department' ? 'department_updated' : $user->participationStatus();
            ProjectAudit::record($actor, $user, 'participant.'.$event, [
                'previous_status' => $previous,
                'status' => $user->participationStatus(),
                'department_id' => $user->department_id,
            ]);
        }, attempts: 3);

        return back()->with('success', 'บันทึกข้อมูลผู้เข้าร่วมแล้ว');
    }
}

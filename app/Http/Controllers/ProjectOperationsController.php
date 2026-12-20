<?php

namespace App\Http\Controllers;

use App\Models\ActivitySubmission;
use App\Models\Department;
use App\Models\StepEvidence;
use App\Models\User;
use App\Services\AdminMetrics;
use App\Services\ProjectAudit;
use App\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class ProjectOperationsController extends Controller
{
    public function overview(AdminMetrics $metrics): View
    {
        $members = User::query()->where('status', 'active')
            ->whereDoesntHave('roles', fn ($roles) => $roles->where('name', '!=', UserRole::Staff->value));

        return view('admin.overview', [
            'stats' => $metrics->summary(),
            'members' => (clone $members)->whereNotNull('approved_at')->count(),
            'pending' => $members->whereNull('approved_at')->count(),
            'activities' => ActivitySubmission::query()->where('status', 'pending')->count(),
            'tickets' => DB::table('support_tickets')->where('status', '!=', 'resolved')->count(),
        ]);
    }

    public function departments(Request $request): View
    {
        $id = $request->integer('edit');

        return view('admin.departments', [
            'editing' => $id ? Department::query()->findOrFail($id) : null,
            'parents' => Department::query()->whereKeyNot($id)->orderBy('name')->get(['id', 'name']),
            'items' => Department::query()->with('parent:id,name')->withCount('users')->orderBy('name')->orderBy('id')->paginate(),
        ]);
    }

    public function saveDepartment(Request $request, ?int $department = null): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('departments')->ignore($department)],
            'name' => 'required|string|max:255', 'parent_id' => 'present|nullable|integer|min:1', 'is_active' => 'required|boolean',
        ]);
        DB::transaction(function () use ($request, $department, $data): void {
            $tree = Department::query()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $item = $department === null ? new Department : $tree->get($department);
            abort_unless($item instanceof Department, 404);
            $visited = [$department => true];
            $parent = $data['parent_id'];
            while ($parent !== null) {
                if (isset($visited[$parent]) || ! $tree->has($parent)) {
                    throw ValidationException::withMessages(['parent_id' => 'ไม่พบหน่วยงานแม่หรือเลือกหน่วยงานซ้อนกันเป็นวง']);
                }
                $visited[$parent] = true;
                $parent = $tree->get($parent)?->parent_id;
            }
            $item->fill($data)->save();
            ProjectAudit::record($this->member($request), $item, 'department.saved', $data);
        }, 3);

        return to_route('admin.departments')->with('success', 'บันทึกหน่วยงานแล้ว');
    }

    public function risks(): View
    {
        return view('admin.risks', [
            'steps' => StepEvidence::query()->where('status', 'pending')->whereIn('risk_level', ['high', 'medium'])
                ->with('user:id,name')->orderByDesc('risk_score')->orderBy('id')->paginate(pageName: 'steps')->withQueryString(),
            'activities' => ActivitySubmission::query()->where('status', 'pending')->whereIn('risk_level', ['high', 'medium'])
                ->with(['user:id,name', 'activity:id,name'])->orderBy('risk_level')->orderBy('id')->paginate(pageName: 'activities')->withQueryString()->fragment('activities'),
        ]);
    }
}

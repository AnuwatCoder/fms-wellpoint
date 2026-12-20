<?php

namespace App\Http\Controllers;

use App\Services\ProjectSettings;
use App\Services\ReportWorkbook;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProjectReportController extends Controller
{
    public function index(Request $request, ReportWorkbook $workbook, ?string $format = null): View|StreamedResponse
    {
        $project = ProjectSettings::current();
        $filters = validator([
            'from' => $request->query('from', $project['start']),
            'to' => $request->query('to', $project['end']),
            'group' => $request->query('group', 'member'),
        ], [
            'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'group' => 'required|in:member,department',
        ])->validate();
        $departments = $filters['group'] === 'department';
        $columns = ['department' => 'หน่วยงาน'] + ($departments ? ['members' => 'สมาชิก'] : ['member' => 'ผู้เข้าร่วม'])
            + ['steps' => 'ก้าวยืนยัน', 'earned' => 'สะสมสุทธิ', 'spent' => 'ใช้แลก'];
        $query = $this->summary($filters['from'], $filters['to'], $departments);
        if ($format === 'excel') {
            return $workbook->download($columns, $query->cursor(), "wellpoint-{$filters['group']}-{$filters['from']}-{$filters['to']}.xlsx");
        }

        return view($format === 'print' ? 'admin.print-report' : 'admin.reports', [
            'columns' => $columns, 'filters' => $filters, 'project' => $project,
            'items' => $format === 'print' ? $query->cursor() : $query->paginate()->withQueryString(),
        ]);
    }

    private function summary(string $from, string $to, bool $departments): Builder
    {
        $steps = DB::table('step_records')->select('user_id')->selectRaw('SUM(verified_steps) as steps')
            ->whereDate('activity_date', '>=', $from)->whereDate('activity_date', '<=', $to)->groupBy('user_id');
        $points = DB::table('point_transactions')->select('user_id')
            ->selectRaw("SUM(CASE WHEN type IN ('earn','adjustment','bonus') THEN amount ELSE 0 END) as earned")
            ->selectRaw("SUM(CASE WHEN type = 'redeem' THEN -amount ELSE 0 END) as spent")
            ->whereDate('activity_date', '>=', $from)->whereDate('activity_date', '<=', $to)->groupBy('user_id');
        $members = DB::table('users as u')->leftJoin('departments as d', 'd.id', '=', 'u.department_id')
            ->leftJoinSub($steps, 's', 's.user_id', '=', 'u.id')
            ->leftJoinSub($points, 'p', 'p.user_id', '=', 'u.id')
            ->whereNotNull('u.approved_at')->where('u.status', 'active')
            ->selectRaw("u.id, u.name as member, d.id as department_id, COALESCE(d.name, 'ไม่ระบุหน่วยงาน') as department")
            ->selectRaw('COALESCE(s.steps, 0) as steps, COALESCE(p.earned, 0) as earned, COALESCE(p.spent, 0) as spent');

        if (! $departments) {
            return $members->orderBy('department')->orderBy('u.name')->orderBy('u.id');
        }

        return DB::query()->fromSub($members, 'participants')->select('department')
            ->selectRaw('COUNT(*) as members, SUM(steps) as steps, SUM(earned) as earned, SUM(spent) as spent')
            ->groupBy('department_id', 'department')->orderBy('department')->orderBy('department_id');
    }
}

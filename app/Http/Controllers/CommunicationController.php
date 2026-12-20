<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\User;
use App\Services\ProjectAudit;
use App\Services\ProjectNotice;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class CommunicationController extends Controller
{
    public function announcements(Request $request): View
    {
        $admin = $request->routeIs('admin.announcements');
        $query = DB::table('project_announcements');
        $editing = null;
        if (! $admin) {
            $query->where('is_published', true)->where('publish_at', '<=', now())
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        } elseif ($request->integer('edit')) {
            $editing = (clone $query)->find($request->integer('edit'));
            abort_if($editing === null, 404);
        }

        return view('project.announcements', [
            'admin' => $admin, 'editing' => $editing, 'zone' => config('wellpoint.display_timezone'),
            'items' => $query->latest('publish_at')->latest('id')->paginate(),
        ]);
    }

    public function saveAnnouncement(Request $request, ?int $announcement = null): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:150', 'body' => 'required|string|max:5000',
            'publish_at' => 'required|date_format:Y-m-d\TH:i', 'expires_at' => 'present|nullable|date_format:Y-m-d\TH:i|after:publish_at',
            'is_published' => 'required|boolean',
        ]);
        foreach (['publish_at', 'expires_at'] as $key) {
            if ($data[$key] !== null) {
                $data[$key] = CarbonImmutable::parse($data[$key], config('wellpoint.display_timezone'))->utc();
            }
        }
        DB::transaction(function () use ($request, $announcement, $data): void {
            $table = DB::table('project_announcements');
            $values = [...$data, 'updated_at' => now()];
            if ($announcement === null) {
                $announcement = $table->insertGetId([...$values, 'created_at' => now()]);
            } else {
                abort_unless($table->where('id', $announcement)->update($values) === 1, 404);
            }
            $actor = $this->member($request);
            ProjectAudit::record($actor, $actor, 'announcement.saved', ['announcement' => $announcement, 'published' => (bool) $data['is_published']]);
        });

        return to_route('admin.announcements')->with('success', 'บันทึกประกาศแล้ว');
    }

    public function tickets(Request $request): View
    {
        $admin = $request->routeIs('admin.tickets');
        $query = DB::table('support_tickets as tickets')->join('users', 'users.id', '=', 'tickets.user_id')
            ->select('tickets.*', 'users.name');
        if ($admin) {
            $query->orderByRaw("CASE WHEN tickets.status = 'resolved' THEN 1 ELSE 0 END");
        } else {
            $query->where('tickets.user_id', $this->member($request)->id);
        }

        return view('project.tickets', [
            'admin' => $admin, 'items' => $query->latest('tickets.id')->paginate(),
            'statuses' => ['open' => 'รอรับเรื่อง', 'reviewing' => 'กำลังดำเนินการ', 'resolved' => 'ปิดคำร้องแล้ว'],
        ]);
    }

    public function submit(Request $request): RedirectResponse
    {
        $data = $request->validate(['subject' => 'required|string|max:150', 'body' => 'required|string|max:3000']);
        DB::table('support_tickets')->insert([...$data, 'user_id' => $this->member($request)->id, 'created_at' => now(), 'updated_at' => now()]);

        return to_route('tickets.index')->with('success', 'ส่งคำร้องแล้ว ติดตามผลได้ที่หน้านี้');
    }

    public function respond(Request $request, int $ticket, ProjectNotice $notice): RedirectResponse
    {
        $data = $request->validate(['status' => 'required|in:reviewing,resolved', 'reply' => 'required|string|max:3000']);
        DB::transaction(function () use ($request, $ticket, $data, $notice): void {
            $actor = $this->member($request);
            $item = DB::table('support_tickets')->where('id', $ticket)->where('status', '!=', 'resolved')->lockForUpdate()->first();
            abort_if($item === null, 404);
            $member = User::query()->whereKey($item->user_id)->firstOrFail();
            DB::table('support_tickets')->where('id', $ticket)->update([...$data, 'responded_by' => $actor->id, 'updated_at' => now()]);
            ProjectAudit::record($actor, $member, 'ticket.responded', ['ticket' => $ticket, 'status' => $data['status']]);
            $notice->sendTo($member, 'support', "มีคำตอบสำหรับคำร้อง #{$ticket} เปิดเมนูแจ้งปัญหาเพื่อดูรายละเอียด");
        });

        return back()->with('success', 'ส่งคำตอบแล้ว');
    }

    public function broadcast(): View
    {
        return view('admin.broadcast', ['departments' => Department::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])]);
    }

    public function send(Request $request, ProjectNotice $notice): RedirectResponse
    {
        $data = $request->validate([
            'audience' => 'required|in:all,department',
            'department_id' => ['exclude_unless:audience,department', 'required', 'integer', Rule::exists('departments', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'message' => 'required|string|max:500', 'confirm' => 'accepted',
        ]);
        $department = $data['department_id'] ?? null;
        DB::transaction(function () use ($request, $notice, $department, $data): void {
            $members = User::query()->with('profile')->where('status', 'active')->whereNotNull('approved_at')
                ->when($department, fn ($q) => $q->where('department_id', $department));
            foreach ($members->lazyById(100) as $member) {
                $notice->sendTo($member, 'announcements', $data['message']);
            }
            $actor = $this->member($request);
            ProjectAudit::record($actor, $actor, 'notice.broadcast', ['department' => $department]);
        });

        return back()->with('success', 'ส่งตามการตั้งค่าการแจ้งเตือนของผู้รับแล้ว');
    }
}

<?php

namespace App\Http\Controllers;

use App\Jobs\SendWellPointPush;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NoticeController extends Controller
{
    public const OPTIONS = ['in_app' => 'กล่องแจ้งเตือนในแอป', 'push' => 'Web Push บนอุปกรณ์ที่ลงทะเบียน', 'activities' => 'ผลตรวจหลักฐานกิจกรรม', 'achievements' => 'ภารกิจและเหรียญ', 'rewards' => 'การแลกและรับรางวัล', 'announcements' => 'ข่าวสารโครงการ', 'support' => 'การตอบคำร้อง'];

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return view('project.notifications', [
            'messages' => $user->notifications()->latest('id')->paginate(), 'options' => self::OPTIONS,
            'preferences' => $user->profile()->first()->notification_preferences ?? [],
            'devices' => PushSubscription::query()->where('user_id', $user->id)->count(),
            'publicKey' => config('wellpoint.vapid.privateKey') ? config('wellpoint.vapid.publicKey') : null,
        ]);
    }

    public function read(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'อ่านทั้งหมดแล้ว');
    }

    public function preferences(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $prefs = $user->profile()->first()->notification_preferences ?? [];
        foreach (self::OPTIONS as $key => $_) {
            $prefs[$key] = $request->boolean($key);
        }
        $user->profile()->updateOrCreate([], ['notification_preferences' => $prefs]);

        return back()->with('success', 'บันทึกการตั้งค่าแล้ว');
    }

    public function subscribe(Request $request): Response
    {
        abort_unless(config('wellpoint.vapid.privateKey') && config('wellpoint.vapid.publicKey'), 503);
        $data = $request->validate(['endpoint' => 'required|string|max:2048', 'keys.p256dh' => 'required|string|regex:/^B[A-Za-z0-9_-]{86}$/D', 'keys.auth' => 'required|string|regex:/^[A-Za-z0-9_-]{22}$/D']);
        if (! SendWellPointPush::supported($data['endpoint'])) {
            throw ValidationException::withMessages(['endpoint' => 'ไม่รองรับผู้ให้บริการนี้']);
        }
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        DB::transaction(function () use ($data, $user): void {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $device = PushSubscription::query()->firstOrNew(['endpoint_hash' => hash('sha256', $data['endpoint'])]);
            abort_if($device->exists && $device->user_id !== $user->id, 409);
            $device->fill(['user_id' => $user->id, 'endpoint' => $data['endpoint'], 'public_key' => $data['keys']['p256dh'], 'auth_token' => $data['keys']['auth'], 'content_encoding' => 'aes128gcm'])->save();
            $prefs = $user->profile()->first()->notification_preferences ?? [];
            $user->profile()->updateOrCreate([], ['notification_preferences' => [...$prefs, 'push' => true]]);
        });

        return response()->noContent();
    }

    public function unsubscribe(Request $request): Response
    {
        $request->validate(['endpoint' => 'required|string|max:2048']);
        PushSubscription::query()->where('user_id', $request->user()->id)->where('endpoint_hash', hash('sha256', $request->input('endpoint')))->delete();

        return response()->noContent();
    }
}

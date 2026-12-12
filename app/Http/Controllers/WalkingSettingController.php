<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\WalkingFeature;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class WalkingSettingController extends Controller
{
    public function edit(WalkingFeature $walkingFeature): View
    {
        return view('admin.walking-setting', [
            'walkingEnabled' => $walkingFeature->isEnabled(),
        ]);
    }

    public function update(Request $request, WalkingFeature $walkingFeature): RedirectResponse
    {
        $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $enabled = $request->boolean('enabled');
        $walkingFeature->setEnabled($actor, $enabled);

        return back()->with(
            'success',
            $enabled
                ? 'เปิดให้สมาชิกเริ่มเดินเรียบร้อยแล้ว'
                : 'ปิดการเริ่มเดินของสมาชิกเรียบร้อยแล้ว',
        );
    }
}

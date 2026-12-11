<?php

namespace App\Http\Requests;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWalkingSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can('steps.submit');
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'client_session_id' => ['required', 'uuid'],
            'started_at' => ['required', 'date'],
            'ended_at' => ['required', 'date', 'after_or_equal:started_at'],
            'active_seconds' => ['required', 'integer', 'min:0', 'max:'.config('wellpoint.walking.max_session_seconds')],
            'estimated_steps' => ['required', 'integer', 'min:0', 'max:'.config('wellpoint.walking.max_steps')],
            'sensor_summary' => ['required', 'array:algorithm_version,sample_count,detected_peaks,permission_state,automatically_paused_count'],
            'sensor_summary.algorithm_version' => ['required', 'string', 'max:20'],
            'sensor_summary.sample_count' => ['required', 'integer', 'min:0', 'max:10000000'],
            'sensor_summary.detected_peaks' => ['required', 'integer', 'min:0', 'max:'.config('wellpoint.walking.max_steps')],
            'sensor_summary.permission_state' => ['required', 'string', Rule::in(['granted', 'not_required'])],
            'sensor_summary.automatically_paused_count' => ['required', 'integer', 'min:0', 'max:1000'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['started_at', 'ended_at', 'active_seconds', 'estimated_steps'])) {
                    return;
                }

                $startedAt = CarbonImmutable::parse($this->string('started_at')->toString());
                $endedAt = CarbonImmutable::parse($this->string('ended_at')->toString());
                $now = CarbonImmutable::now();

                if ($startedAt->isBefore($now->subDays((int) config('wellpoint.walking.max_offline_days')))) {
                    $validator->errors()->add('started_at', __('เซสชันออฟไลน์ต้องมีอายุไม่เกิน :days วัน', [
                        'days' => config('wellpoint.walking.max_offline_days'),
                    ]));
                }

                if ($endedAt->isAfter($now->addMinutes(5))) {
                    $validator->errors()->add('ended_at', __('เวลาสิ้นสุดเซสชันไม่ถูกต้อง'));
                }

                $elapsedSeconds = (int) $startedAt->diffInSeconds($endedAt);
                $activeSeconds = $this->integer('active_seconds');
                $estimatedSteps = $this->integer('estimated_steps');
                $detectedPeaks = $this->integer('sensor_summary.detected_peaks');
                $sampleCount = $this->integer('sensor_summary.sample_count');

                if ($activeSeconds > $elapsedSeconds + 5) {
                    $validator->errors()->add('active_seconds', __('เวลาเดินต้องไม่มากกว่าระยะเวลาของเซสชัน'));
                }

                if ($estimatedSteps > ($activeSeconds * 5) + 20) {
                    $validator->errors()->add('estimated_steps', __('จำนวนก้าวสูงเกินช่วงเวลาที่บันทึก'));
                }

                if ($detectedPeaks !== $estimatedSteps) {
                    $validator->errors()->add('sensor_summary.detected_peaks', __('ข้อมูลสรุปเซนเซอร์ไม่ตรงกับจำนวนก้าว'));
                }

                if ($sampleCount < $detectedPeaks) {
                    $validator->errors()->add('sensor_summary.sample_count', __('จำนวนตัวอย่างเซนเซอร์ไม่ถูกต้อง'));
                }
            },
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'client_session_id' => 'รหัสเซสชัน',
            'started_at' => 'เวลาเริ่ม',
            'ended_at' => 'เวลาสิ้นสุด',
            'active_seconds' => 'เวลาเดิน',
            'estimated_steps' => 'จำนวนก้าวประมาณการ',
            'sensor_summary' => 'ข้อมูลสรุปเซนเซอร์',
        ];
    }
}

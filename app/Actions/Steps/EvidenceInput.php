<?php

namespace App\Actions\Steps;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

final class EvidenceInput
{
    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'photo' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'extensions:jpg,jpeg,png,webp',
                'max:'.config('wellpoint.evidence.max_size_kilobytes'),
                'dimensions:min_width=320,min_height=320,max_width=5000,max_height=5000',
            ],
            'provider' => ['required', 'string', Rule::in(array_keys(config('wellpoint.evidence.providers')))],
            'evidenceDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::now((string) config('wellpoint.display_timezone'))->toDateString()],
            'confirmedSteps' => ['required', 'integer', 'min:0', 'max:'.config('wellpoint.evidence.max_steps')],
            'ocrSteps' => ['nullable', 'integer', 'min:0', 'max:'.config('wellpoint.evidence.max_steps')],
            'ocrDate' => ['nullable', 'date_format:Y-m-d'],
            'ocrConfidence' => ['nullable', 'numeric', 'between:0,1'],
        ];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'photo' => 'รูปหลักฐาน',
            'provider' => 'แอปหรืออุปกรณ์',
            'evidenceDate' => 'วันที่กิจกรรม',
            'confirmedSteps' => 'จำนวนก้าวที่ยืนยัน',
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{provider:string,evidence_date:string,confirmed_steps:int,ocr_steps:?int,ocr_date:?string,ocr_confidence:?float}
     */
    public static function normalize(array $validated): array
    {
        return [
            'provider' => $validated['provider'],
            'evidence_date' => $validated['evidenceDate'],
            'confirmed_steps' => (int) $validated['confirmedSteps'],
            'ocr_steps' => isset($validated['ocrSteps']) ? (int) $validated['ocrSteps'] : null,
            'ocr_date' => $validated['ocrDate'] ?? null,
            'ocr_confidence' => isset($validated['ocrConfidence']) ? (float) $validated['ocrConfidence'] : null,
        ];
    }
}

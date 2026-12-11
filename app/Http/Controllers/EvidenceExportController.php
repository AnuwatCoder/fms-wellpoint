<?php

namespace App\Http\Controllers;

use App\Enums\RiskLevel;
use App\Enums\StepEvidenceStatus;
use App\Models\StepEvidence;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvidenceExportController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::forUser($user)->authorize('reports.export');

        $validated = validator($request->query(), [
            'status' => ['nullable', Rule::enum(StepEvidenceStatus::class)],
            'risk' => ['nullable', Rule::enum(RiskLevel::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ])->validate();

        $query = StepEvidence::query()
            ->with([
                'user:id,name,email,employee_no,department_id',
                'user.department:id,name',
                'reviewer:id,name',
            ])
            ->when($validated['status'] ?? null, fn ($builder, string $status) => $builder->where('status', $status))
            ->when($validated['risk'] ?? null, fn ($builder, string $risk) => $builder->where('risk_level', $risk))
            ->when($validated['from'] ?? null, fn ($builder, string $from) => $builder->whereDate('evidence_date', '>=', $from))
            ->when($validated['to'] ?? null, fn ($builder, string $to) => $builder->whereDate('evidence_date', '<=', $to))
            ->orderBy('id');

        return response()->streamDownload(function () use ($query): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                return;
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, [
                'รหัสหลักฐาน',
                'วันที่กิจกรรม',
                'รหัสบุคลากร',
                'ชื่อสมาชิก',
                'หน่วยงาน',
                'ผู้ให้บริการ',
                'จำนวนก้าวยืนยัน',
                'OCR',
                'ความมั่นใจ OCR',
                'ระดับความเสี่ยง',
                'สถานะ',
                'ผู้ตรวจสอบ',
                'วันที่ส่ง',
            ]);

            $query->chunkById(200, function ($evidences) use ($stream): void {
                foreach ($evidences as $evidence) {
                    fputcsv($stream, array_map($this->escapeCsvFormula(...), [
                        $evidence->id,
                        $evidence->evidence_date->toDateString(),
                        $evidence->user->employee_no,
                        $evidence->user->name,
                        $evidence->user->department?->name,
                        $evidence->provider,
                        $evidence->confirmed_steps,
                        $evidence->ocr_steps,
                        $evidence->ocr_confidence,
                        $evidence->risk_level->value,
                        $evidence->status->value,
                        $evidence->reviewer?->name,
                        $evidence->created_at->timezone((string) config('wellpoint.display_timezone'))->format('Y-m-d H:i:s'),
                    ]));
                }
            });

            fclose($stream);
        }, 'step-evidences-'.now()->format('Ymd-His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function escapeCsvFormula(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return preg_match('/^[=+\-@]/', $text) === 1 ? "'{$text}" : $text;
    }
}

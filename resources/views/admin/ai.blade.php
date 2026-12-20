@use('App\Services\Ai\AiResult')
<x-project-page title="การใช้งาน AI" admin>
    @if ($notice = session('ai_result'))
        <p role="status" @class([
            'rounded-2xl px-4 py-3 text-sm font-semibold',
            'bg-brand-100 text-brand-900 dark:bg-brand-900 dark:text-brand-100' => $notice['ok'],
            'bg-amber-100 text-amber-950 dark:bg-amber-950 dark:text-amber-100' => ! $notice['ok'],
        ])>
            {{ $notice['message'] }} @if ($notice['http']) · HTTP {{ $notice['http'] }} @endif
        </p>
    @endif

    <section class="rounded-3xl bg-linear-to-br from-indigo-950 to-indigo-800 p-5 text-white sm:p-7">
        <div class="flex flex-wrap items-center gap-3">
            <flux:icon.sparkles class="size-6 text-indigo-200" />
            <h2 class="text-lg font-bold">การเชื่อมต่อ AI</h2>
            <span class="flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold">
                <span @class(['size-2 rounded-full', 'bg-teal-300' => $state === 'ready', 'bg-amber-300' => $state !== 'ready'])></span>
                {{ $state === 'ready' ? 'ตั้งค่าครบ' : ($state === 'disabled' ? 'ปิดใช้งาน' : 'ตรวจสอบการตั้งค่า') }}
            </span>
            <span class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold">
                ผู้ช่วยการเดิน · {{ $state === 'ready' && config('ai.member_enabled') ? 'เปิดให้สมาชิกขอคำแนะนำ' : 'ใช้เฉพาะข้อมูลในระบบ' }}
            </span>
            <span class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold">
                ผู้ช่วยผู้ดูแล · {{ $state === 'ready' && config('ai.admin_enabled') ? 'เปิดใช้งาน AI' : 'ใช้แบบร่างในระบบ' }}
            </span>
            <span class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold">
                AI Smart OCR · {{ app(\App\Services\Ai\SmartOcr::class)->enabled() ? 'เปิดให้อ่านภาพครอป' : 'ใช้ OCR ในเครื่อง' }}
            </span>
        </div>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-4">
            <p class="max-w-xl text-sm leading-6 text-indigo-100">
                @if ($state === 'ready' && ! $withinBudget)
                    โควตาคงเหลือไม่พอสำหรับทดสอบการเชื่อมต่อ กรุณาตรวจสอบเพดานรายวัน
                @elseif ($state === 'ready')
                    การทดสอบส่งข้อความสั้นหนึ่งครั้งโดยไม่ใช้แคชและนับรวมในโควตาวันนี้ ไม่มีการส่งข้อมูลสมาชิก
                @elseif ($state === 'disabled')
                    เซิร์ฟเวอร์ปิดการใช้งาน AI อยู่ ระบบหลักยังทำงานได้ตามปกติ
                @else
                    ตรวจสอบ Endpoint, API Key, โมเดล และค่าโควตาบนเซิร์ฟเวอร์ก่อนทดสอบ
                @endif
            </p>
            <form action="{{ route('admin.ai.test') }}" method="POST" x-data="{ busy: false }" x-on:submit="busy = true">
                @csrf
                <button class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-white px-4 text-sm font-bold text-indigo-900 enabled:cursor-pointer enabled:hover:bg-indigo-50 disabled:opacity-60"
                    @if ($state === 'ready' && $withinBudget) x-bind:disabled="busy" @else disabled @endif>
                    <flux:icon.bolt class="size-4" />
                    <span x-text="busy ? 'กำลังทดสอบ…' : 'ทดสอบการเชื่อมต่อ'">ทดสอบการเชื่อมต่อ</span>
                </button>
            </form>
        </div>
    </section>

    <section class="grid gap-3">
        <div class="flex flex-wrap items-baseline justify-between gap-1">
            <h2 class="text-lg font-bold">โควตาวันนี้</h2>
            <span class="text-xs text-slate-500 dark:text-slate-400">{{ $summary['day'] }} · {{ config('wellpoint.display_timezone') }}</span>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach (['requests' => 'คำขอที่ส่งไปยังผู้ให้บริการ', 'tokens' => 'โทเคนที่ใช้และจองไว้'] as $key => $label)
                @php($limit = config('ai.daily_'.$key))
                <div class="project-card">
                    <p>{{ $label }}</p>
                    <div class="flex items-baseline gap-2 tabular-nums">
                        <strong class="text-3xl">{{ number_format($summary[$key]) }}</strong>
                        <span class="text-sm text-slate-500 dark:text-slate-400">/ {{ number_format($limit) }}</span>
                    </div>
                    <progress class="h-2 w-full overflow-hidden rounded-full bg-slate-100 accent-brand-600 dark:bg-slate-700 [&::-webkit-progress-bar]:bg-transparent [&::-webkit-progress-value]:bg-brand-600" aria-label="{{ $label }}"
                        max="{{ max(1, $limit) }}" value="{{ min($limit, $summary[$key]) }}"></progress>
                    @if ($key === 'requests')
                        <p>จากแคช {{ number_format($summary['cached']) }} ครั้ง · ส่งไม่สำเร็จ {{ number_format($summary['failed']) }} ครั้ง</p>
                    @else
                        <p>ผู้ให้บริการรายงาน {{ number_format($summary['reported']) }} โทเคน</p>
                    @endif
                </div>
            @endforeach
        </div>
        <p class="text-xs leading-5 text-slate-500 dark:text-slate-400">เริ่มนับใหม่ทุกเที่ยงคืน หากไม่ได้รับยอดโทเคน ระบบจะคงยอดจองโดยประมาณไว้จนจบวัน</p>
    </section>

    <section class="project-card">
        <h2>ข้อกำหนดต่อคำขอ</h2>
        <dl class="grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
            @foreach (['timeout' => ['เวลารอ', 'วินาที'], 'cache_seconds' => ['อายุแคช', 'วินาที'], 'max_input_bytes' => ['ข้อความเข้า', 'ไบต์'], 'max_output_tokens' => ['คำตอบสูงสุด', 'โทเคน']] as $key => [$name, $unit])
                <div>
                    <dt class="text-slate-500 dark:text-slate-400">{{ $name }}</dt>
                    <dd class="mt-1 font-semibold">{{ number_format(config('ai.'.$key)) }} {{ $unit }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="project-card scroll-mt-20" id="usage-history">
        <h2>ประวัติการใช้งาน AI</h2>
        @forelse ($logs as $log)
            @php($result = new AiResult($log->status, httpStatus: $log->http_status))
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-3 text-sm dark:border-slate-700">
                <div>
                    <strong>{{ match ($log->feature) {
                        'connection_test' => 'ทดสอบการเชื่อมต่อ',
                        'member_coach' => 'ผู้ช่วยการเดิน',
                        'smart_ocr' => 'AI Smart OCR',
                        'smart_ocr_test' => 'ทดสอบ AI Smart OCR',
                        'admin_step_review' => 'ช่วยตรวจหลักฐานก้าว',
                        'admin_activity_review' => 'ช่วยตรวจการเข้าร่วมกิจกรรม',
                        'admin_activity_draft' => 'ร่างกิจกรรม',
                        'admin_challenge_draft' => 'ร่างภารกิจ',
                        default => $log->feature,
                    } }}</strong>
                    <p>{{ \Carbon\CarbonImmutable::parse($log->created_at, 'UTC')->setTimezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i:s') }}</p>
                </div>
                <div class="sm:text-end">
                    <span @class(['font-semibold', 'text-brand-700 dark:text-brand-300' => $result->successful(), 'text-amber-700 dark:text-amber-300' => ! $result->successful()])>
                        {{ $result->message() }}
                    </span>
                    @if ($log->duration_ms !== null)
                        <p>
                            @if ($log->http_status) HTTP {{ $log->http_status }} · @endif
                            {{ number_format($log->duration_ms) }} ms · {{ $log->reported_tokens === null ? 'ไม่มียอดโทเคน' : number_format($log->reported_tokens).' โทเคน' }}
                        </p>
                    @endif
                </div>
            </div>
        @empty
            <p class="py-4 text-center">ยังไม่มีประวัติการใช้งาน AI</p>
        @endforelse
        {{ $logs->links() }}
    </section>
</x-project-page>

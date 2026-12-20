@use('App\Services\ChallengeService')
<x-project-page title="ภารกิจและเหรียญ">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-lg font-bold">ภารกิจของโครงการ</h2>
        <form method="post" action="{{ route('challenges.refresh') }}">@csrf
            <button class="project-link"><flux:icon.arrow-path class="size-5" />อัปเดตความคืบหน้า</button>
        </form>
    </div>
    <div class="grid gap-4 md:grid-cols-2">
        @forelse($challenges as $challenge)
            @php
                $entry=$participants->get($challenge->id);
                $value=$progress->get($entry?->id)?->current_value ?? 0;
                $zone=config('wellpoint.display_timezone');
                $active=$challenge->status==='published' && now()->between($challenge->starts_at,$challenge->ends_at);
            @endphp
            <article id="challenge-{{ $challenge->id }}" class="project-card scroll-mt-20 target:ring-2 target:ring-brand-500">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="project-tag">{{ ChallengeService::SCOPES[$challenge->scope_type] }} {{ $entry?->team_name }}</span>
                    <strong class="text-amber-700 dark:text-amber-300">+{{ $challenge->bonus_points }} WellPoint</strong>
                </div>
                <h3>{{ $challenge->name }}</h3>
                @if($challenge->description)<p>{{ $challenge->description }}</p>@endif
                <p>{{ $challenge->starts_at->setTimezone($zone)->format('d/m/Y') }} – {{ $challenge->ends_at->setTimezone($zone)->format('d/m/Y') }}</p>
                <p>{{ ChallengeService::METRICS[$challenge->metric] }} · {{ number_format($value) }} / {{ number_format($challenge->target_value) }}</p>
                @if($entry)
                    <progress aria-label="ความคืบหน้า" class="h-3 w-full accent-brand-600" value="{{ min($value,$challenge->target_value) }}" max="{{ $challenge->target_value }}"></progress>
                    <strong>{{ $entry->status==='completed'?'สำเร็จแล้ว':($active?'เข้าร่วมแล้ว':'สิ้นสุดแล้ว') }}</strong>
                @elseif($active)
                    @can('challenges.join')
                        <form class="grid gap-3" method="post" action="{{ route('challenges.join',$challenge) }}">
                            @csrf
                            @if($challenge->scope_type==='team')
                                <label>ชื่อทีม (ใช้ชื่อเดียวกันเพื่อรวมคะแนน)<input name="team" maxlength="60" required></label>
                            @endif
                            <button class="project-button">เข้าร่วมภารกิจ</button>
                        </form>
                    @endcan
                @else
                    <p>ยังไม่ถึงวันเริ่มต้น</p>
                @endif
            </article>
        @empty
            <div class="project-card md:col-span-2"><p>ยังไม่มีภารกิจที่เปิดให้เข้าร่วม</p></div>
        @endforelse
    </div>
    {{ $challenges->links() }}
    <section class="project-card scroll-mt-20" id="badges">
        <h2>เหรียญของฉัน · {{ number_format($earnedCount) }}</h2>
        @if ($earnedCount === 0)
            <p>เหรียญจะปรากฏที่นี่เมื่อคุณทำได้ตามเป้าหมาย</p>
        @endif
        @foreach($badges as $badge)
            @if ($badge->awarded_at)
                <div class="flex items-center gap-3">
                    <div class="rounded-2xl bg-amber-100 p-3 text-amber-700"><flux:icon.trophy /></div>
                    <div><strong>{{ $badge->name }}</strong><p>ได้รับเมื่อ {{ $badge->awarded_at->setTimezone(config('wellpoint.display_timezone'))->format('d/m/Y') }}</p></div>
                </div>
            @else
                <div class="border-t border-slate-200 pt-3 dark:border-slate-700">
                    <strong>{{ $badge->name }}</strong>
                    @if($badge->description)<p>{{ $badge->description }}</p>@endif
                    <p>{{ ChallengeService::METRICS[$badge->rule_configuration['metric']] ?? 'ภารกิจที่สำเร็จ' }} · {{ number_format($badge->rule_configuration['target']) }}</p>
                </div>
            @endif
        @endforeach
        {{ $badges->links() }}
    </section>
</x-project-page>

@use('App\Services\ActivityService')
@use('App\Services\ChallengeService')
<x-project-page :title="'จัดการ'.$sections[$section][0]" admin>
    <nav class="flex flex-wrap gap-2" aria-label="เมนูผู้ดูแลระบบโครงการ">
        @foreach($sections as $key=>[$label,$permission])
            @can($permission)
                <a href="{{ route('project.admin',$key) }}" @if($key===$section) aria-current="page" @endif class="project-link rounded-xl px-3 text-indigo-700 dark:text-indigo-300 aria-[current=page]:bg-indigo-700 aria-[current=page]:text-white">{{ $label }}</a>
            @endcan
        @endforeach
    </nav>

    @if($pickups)
        <form class="project-card" method="post" action="{{ route('project.collect') }}">
            @csrf
            <h2>ยืนยันการส่งมอบรางวัล</h2>
            <x-code-input />
            <button class="project-button">ยืนยันว่ามอบของแล้ว</button>
        </form>
        <section class="project-card">
            <h2>รายการแลกของสมาชิก</h2>
            @forelse($pickups as $pickup)
                <div class="border-t pt-3 dark:border-slate-700">
                    <strong>{{ $pickup->reward->name }} · {{ $pickup->user->name }}</strong>
                    <p>เลขที่ {{ strtoupper(substr($pickup->redemption_code,0,8)) }} · {{ $pickup->points_spent }} WellPoint · {{ $pickup->redeemed_at->setTimezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i') }}
                        · {{ ['approved'=>'รอรับ','collected'=>'รับแล้ว','pending'=>'รออนุมัติ','cancelled'=>'ยกเลิก','expired'=>'หมดอายุ'][$pickup->status] }}
                    </p>
                </div>
            @empty
                <p>ยังไม่มีรายการแลกรางวัล</p>
            @endforelse
            {{ $pickups->links() }}
        </section>
    @endif

    @if($pending)
        <h2 class="text-lg font-bold">รอตรวจสอบ · {{ $pending->total() }}</h2>
        <div class="grid gap-3 md:grid-cols-2">
            @foreach($pending as $row)
                <article class="project-card">
                    <h3>{{ $row->activity->name }}</h3>
                    <p>{{ $row->user->name }} · {{ $row->submitted_at->setTimezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i') }}</p>
                    <p>{{ ActivityService::MODES[$row->submission_data['mode']] }} · {{ $row->submission_data['points'] }} คะแนน</p>
                    @isset($row->submission_data['steps'])<p>{{ number_format($row->submission_data['steps']) }} ก้าว</p>@endisset
                    @if($row->risk_level==='high')<strong class="text-rose-600">พบภาพซ้ำ กรุณาตรวจสอบก่อนอนุมัติ</strong>@endif
                    @if($row->evidence_path)
                        <a target="_blank" rel="noopener" class="project-link" href="{{ URL::temporarySignedRoute('activities.file', now()->addMinutes(10), ['submission'=>$row->id]) }}">เปิดดูภาพหลักฐาน</a>
                    @endif
                    @if($row->user_id===auth()->id())
                        <p>รอผู้ดูแลคนอื่นตรวจสอบ</p>
                    @else
                        <form data-assistant-form class="grid gap-2" method="post" action="{{ route('project.review',$row) }}">
                            @csrf
                            <x-admin-assistant kind="submission" :item="$row" />
                            <label>หมายเหตุ (จำเป็นเมื่อไม่อนุมัติ)<input name="note" maxlength="500"></label>
                            <div class="flex flex-wrap gap-3">
                                <button name="decision" value="approved" class="project-button">อนุมัติ</button>
                                <button name="decision" value="rejected" class="project-link text-rose-600 dark:text-rose-300">ไม่อนุมัติ</button>
                            </div>
                        </form>
                    @endif
                </article>
            @endforeach
        </div>
        {{ $pending->links() }}
    @endif

    <details class="project-card" id="editor" @if($item->exists || $errors->any() || $items->isEmpty()) open @endif>
        <summary class="project-link">{{ $item->exists?'แก้ไข':'+ เพิ่ม' }}{{ $sections[$section][0] }}</summary>
        <form data-assistant-form method="post" action="{{ route('project.save',[$section,$item->getKey()]) }}" class="mt-3 grid min-w-0 gap-4 sm:grid-cols-2">
            @csrf
            <label class="sm:col-span-2">ชื่อ<input name="name" required maxlength="120" value="{{ old('name',$item->name) }}"></label>
            <label class="sm:col-span-2">รายละเอียด<textarea name="description" rows="2" maxlength="1000">{{ old('description',$item->description) }}</textarea></label>
            @if($section==='activities')
                @if($categories->isEmpty())
                    <a href="{{ route('project.admin','categories') }}" class="project-link sm:col-span-2">กรุณาเพิ่มหมวดหมู่ก่อนสร้างกิจกรรม →</a>
                @endif
                <x-project-select label="หมวดหมู่" name="activity_category_id" :options="$categories->pluck('name','id')" :value="$item->activity_category_id" />
                <x-project-select label="สถานะ" name="status" :options="['draft'=>'ฉบับร่าง','published'=>'เปิดใช้งาน','archived'=>'เก็บเข้าคลัง']" :value="$item->status" />
                <x-project-select label="หลักฐาน" name="evidence_type" :options="ActivityService::MODES" :value="$item->evidence_type" />
                <x-project-select label="การตรวจสอบ" name="approval_mode" :options="ActivityService::APPROVALS" :value="$item->approval_mode" />
                <p class="sm:col-span-2">รูปภาพ การยืนยันโดยผู้ดูแล และกิจกรรมไม่จำกัดครั้งต้องตรวจทุกครั้ง</p>
                <x-project-select label="ความถี่" name="frequency" :options="ActivityService::FREQUENCIES" :value="$item->frequency" />
                <label>จำนวนก้าวขั้นต่ำ (เฉพาะแบบนับก้าว)<input type="number" name="minimum_steps" min="1" value="{{ old('minimum_steps',$item->configuration['minimum_steps']??null) }}"></label>
                <label>คะแนนต่อครั้ง<input type="number" name="points" min="0" required value="{{ old('points',$item->points??0) }}"></label>
                <label>คะแนนรวมสูงสุดต่อคน (เว้นว่างได้)<input type="number" min="1" name="maximum_points" value="{{ old('maximum_points',$item->maximum_points) }}"></label>
            @elseif($section==='challenges')
                <x-project-select label="สถานะ" name="status" :options="['draft'=>'ฉบับร่าง','published'=>'เปิดใช้งาน','completed'=>'สิ้นสุด','cancelled'=>'ยกเลิก']" :value="$item->status" />
                <x-project-select label="ระยะเวลานับจากวันเริ่ม" name="period_type" :options="['daily'=>'1 วัน','weekly'=>'7 วัน','monthly'=>'1 เดือน','custom'=>'กำหนดวันสิ้นสุดเอง']" :value="$item->period_type" />
                <x-project-select label="ขอบเขต" name="scope_type" :options="ChallengeService::SCOPES" :value="$item->scope_type" />
                <x-project-select label="ตัวชี้วัด" name="metric" :options="ChallengeService::METRICS" :value="$item->metric" />
                <label>เป้าหมาย<input name="target_value" type="number" min="1" required value="{{ old('target_value',$item->target_value) }}"></label>
                <label>คะแนนโบนัสต่อสมาชิก<input name="bonus_points" type="number" min="0" required value="{{ old('bonus_points',$item->bonus_points??0) }}"></label>
            @elseif($section==='badges')
                <x-project-select label="เกณฑ์สะสมตลอดโครงการ" name="metric" :options="[...ChallengeService::METRICS,'completed_challenges'=>'ภารกิจที่สำเร็จ']" :value="$item->rule_configuration['metric']??null" />
                <label>เป้าหมาย<input name="target" type="number" required min="1" value="{{ old('target',$item->rule_configuration['target']??null) }}"></label>
            @elseif($section==='rewards')
                <label>คะแนนที่ใช้แลก<input type="number" name="points_cost" min="1" required value="{{ old('points_cost',$item->points_cost) }}"></label>
                <label>จำนวนคงเหลือ<input type="number" name="stock_quantity" min="0" required value="{{ $item->stock_quantity??0 }}"></label>
                <input type="hidden" name="previous_stock" value="{{ $item->stock_quantity }}">
            @endif
            @if(in_array($section,['activities','challenges','rewards']))
                @php
                    [$start,$end]=$section==='rewards'?['available_from','available_until']:['starts_at','ends_at'];
                @endphp
                <label>วันเริ่มต้น (เวลาไทย)<input type="date" name="{{ $start }}" @required($section==='challenges') value="{{ old($start,$item->$start?->setTimezone(config('wellpoint.display_timezone'))->format('Y-m-d')) }}"></label>
                <label>วันสิ้นสุด {{ $section==='challenges'?'(เฉพาะกำหนดเอง)':'' }}<input type="date" name="{{ $end }}" value="{{ old($end,$item->$end?->setTimezone(config('wellpoint.display_timezone'))->format('Y-m-d')) }}"></label>
            @endif
            @if(in_array($section,['categories','badges','rewards']))
                <label class="flex! min-h-11 items-center gap-2!"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active',$item->is_active??true))> เปิดใช้งาน</label>
            @endif
            @if(in_array($section,['activities','challenges'],true))
                <x-admin-assistant :kind="$section" />
            @endif
            <div class="flex gap-4 sm:col-span-2">
                <button class="project-button">บันทึก</button>
                @if($item->exists)<a href="{{ route('project.admin',$section) }}" class="project-link">ยกเลิก</a>@endif
            </div>
        </form>
    </details>

    <section class="project-card">
        <h2>{{ $sections[$section][0] }}ทั้งหมด · {{ $items->total() }}</h2>
        @forelse($items as $record)
            <div class="flex flex-wrap items-center justify-between gap-3 border-t py-2 dark:border-slate-700">
                <div class="min-w-0">
                    <strong>{{ $record->name }}</strong>
                    <p>{{ $record->status ? (['published'=>'เปิดใช้งาน','archived'=>'เก็บเข้าคลัง','draft'=>'ฉบับร่าง','completed'=>'สิ้นสุด','cancelled'=>'ยกเลิก'][$record->status]) : ($record->is_active?'เปิดใช้งาน':'ปิดใช้งาน') }}
                    @if($section==='rewards') · เหลือ {{ $record->stock_quantity }} ชิ้น @endif</p>
                    @if($section==='activities' && $record->evidence_type==='qr_code')
                        <x-project-qr :code="\App\Services\ProjectQr::activity($record)" label="แสดง QR กิจกรรม" />
                    @endif
                </div>
                <a class="project-link" href="{{ route('project.admin',[$section,'edit'=>$record->id]) }}#editor">แก้ไข</a>
            </div>
        @empty
            <p>ยังไม่มีรายการ</p>
        @endforelse
        {{ $items->links() }}
    </section>
</x-project-page>

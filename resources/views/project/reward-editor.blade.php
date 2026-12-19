@php
    $zone = config('wellpoint.display_timezone');
    $back = route('project.admin', ['rewards', ...$filters]);
    $stockChanged = $item->exists && old('previous_stock') !== null && (int) old('previous_stock') !== $item->stock_quantity;
@endphp

<x-project-page :title="$item->exists ? 'แก้ไขรางวัล' : 'เพิ่มรางวัล'" admin>
    <x-slot:actions>
        <a class="project-link" href="{{ $back }}"><flux:icon.arrow-left class="size-4" /> กลับไปคลังรางวัล</a>
    </x-slot:actions>

    <form id="editor" method="post" action="{{ route('project.save', ['rewards', $item->getKey(), ...$filters]) }}" class="grid min-w-0 items-start gap-5 lg:grid-cols-[1.2fr_1fr]">
        @csrf
        <section class="project-card gap-4">
            <h2 class="flex items-center gap-2"><flux:icon.gift class="size-5 text-brand-600 dark:text-brand-300" /> ข้อมูลรางวัล</h2>
            <label>ชื่อรางวัล
                <input name="name" required maxlength="120" placeholder="เช่น กระบอกน้ำ WellPoint" value="{{ old('name', $item->name) }}">
            </label>
            <label>รายละเอียด (ถ้ามี)
                <textarea name="description" rows="3" maxlength="1000" placeholder="ขนาด สี หรือเงื่อนไขการรับรางวัล">{{ old('description', $item->description) }}</textarea>
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label>คะแนนที่ใช้แลก (WellPoint)
                    <input type="number" inputmode="numeric" name="points_cost" required min="1" max="1000000" value="{{ old('points_cost', $item->points_cost) }}">
                </label>
                <label>จำนวนคงเหลือ (ชิ้น)
                    <input type="number" inputmode="numeric" name="stock_quantity" required min="0" max="1000000"
                        value="{{ $stockChanged ? $item->stock_quantity : old('stock_quantity', $item->stock_quantity ?? 0) }}">
                </label>
                <input type="hidden" name="previous_stock" value="{{ $item->stock_quantity }}">
            </div>
            @if ($stockChanged)
                <p role="alert" class="rounded-xl bg-amber-50 p-3 text-amber-900! dark:bg-amber-950 dark:text-amber-200!">โหลดจำนวนล่าสุดแล้ว กรุณาตรวจสอบอีกครั้งก่อนบันทึก</p>
            @endif
        </section>

        <section class="project-card gap-4">
            <h2 class="flex items-center gap-2"><flux:icon.calendar-days class="size-5 text-brand-600 dark:text-brand-300" /> ช่วงเวลาแลก</h2>
            <p>ใช้เวลาไทย เว้นว่างได้หากไม่จำกัดวันเริ่มหรือวันสิ้นสุด</p>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                <label>วันเริ่มต้น
                    <input type="date" name="available_from" value="{{ old('available_from', $item->available_from?->setTimezone($zone)->format('Y-m-d')) }}">
                </label>
                <label>วันสิ้นสุด
                    <input type="date" name="available_until" value="{{ old('available_until', $item->available_until?->setTimezone($zone)->format('Y-m-d')) }}">
                </label>
            </div>
            <div class="rounded-xl bg-brand-50 p-4 dark:bg-brand-950">
                <label class="flex! items-center gap-2!">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" class="size-5 accent-brand-700" @checked(old('is_active', $item->is_active ?? true))>
                    เปิดใช้งานรางวัล
                </label>
                <p class="mt-2">สมาชิกแลกได้เมื่ออยู่ในช่วงเวลาที่กำหนดและมีของเหลือ</p>
            </div>
        </section>

        <div class="flex items-center justify-end gap-4 lg:col-span-2">
            <a href="{{ $back }}" class="project-link">ยกเลิก</a>
            <button class="project-button"><flux:icon.check class="size-5" /> บันทึกรางวัล</button>
        </div>
    </form>
</x-project-page>

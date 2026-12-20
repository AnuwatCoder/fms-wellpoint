<x-project-page title="ประวัติการดำเนินการ" admin>
    <section class="project-card">
        <h2>เหตุการณ์ล่าสุด</h2>
        @forelse($items as $item)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t pt-3 dark:border-slate-700">
                <div>
                    <strong>{{ $item->event }}</strong>
                    <p>{{ $item->user?->name ?? 'ระบบ' }} · {{ class_basename((string)$item->auditable_type) }} #{{ $item->auditable_id }}</p>
                </div>
                <span class="text-sm tabular-nums">{{ $item->created_at?->timezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i:s') }}</span>
            </div>
        @empty
            <p>ยังไม่มีประวัติ</p>
        @endforelse
        {{ $items->links() }}
    </section>
</x-project-page>

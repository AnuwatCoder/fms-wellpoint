<table class="w-full text-left text-sm">
    <thead>
        <tr>
            @foreach($columns as $key=>$label)
                <th scope="col" @class(['p-3 whitespace-nowrap', 'text-right'=>!in_array($key,['member','department'])])>{{ $label }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($items as $item)
            <tr class="border-t dark:border-slate-700">
                @foreach($columns as $key=>$label)
                    @if(in_array($key,['member','department']))
                        <td class="p-3">{{ $item->$key }}</td>
                    @else
                        <td class="p-3 text-right tabular-nums">{{ number_format($item->$key) }}</td>
                    @endif
                @endforeach
            </tr>
        @empty
            <tr><td class="p-3" colspan="{{ count($columns) }}">ไม่พบข้อมูล</td></tr>
        @endforelse
    </tbody>
</table>

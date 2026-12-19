@props(['name','label','options','value'=>null, 'locked' => false])
<label>{{ $label }}
    <select name="{{ $name }}" required {{ $attributes }}>
        @foreach($options as $id=>$text)
            <option value="{{ $id }}" @selected((string) ($locked ? $value : old($name, $value)) === (string) $id)>{{ $text }}</option>
        @endforeach
    </select>
</label>

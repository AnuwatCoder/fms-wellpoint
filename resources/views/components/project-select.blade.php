@props(['name','label','options','value'=>null])
<label>{{ $label }}
    <select name="{{ $name }}" required>
        @foreach($options as $id=>$text)
            <option value="{{ $id }}" @selected((string)old($name,$value)===(string)$id)>{{ $text }}</option>
        @endforeach
    </select>
</label>

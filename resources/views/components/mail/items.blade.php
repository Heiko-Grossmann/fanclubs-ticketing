@props(['lines'])
<ul style="margin:12px 0;padding-left:20px">
    @foreach ($lines as $line)
        <li style="margin:2px 0">{{ $line }}</li>
    @endforeach
</ul>

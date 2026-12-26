@props(['rotta', 'parametri' => []])
<div class="dropdown">
    <button class="btn btn-outline-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Esporta <x-icona nome="expand" classe="icon-xs icon-primary" /></button>
    <div class="dropdown-menu"><div class="link-list-wrapper"><ul class="link-list">
        @foreach (['pdf' => 'PDF con intestazione', 'xlsx' => 'Excel', 'csv' => 'CSV'] as $f => $n)
            <li><a class="dropdown-item list-item" href="{{ route($rotta, array_merge((array) $parametri, ['formato' => $f], request()->query())) }}"><span>{{ $n }}</span></a></li>
        @endforeach
    </ul></div></div>
</div>

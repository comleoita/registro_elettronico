@props(['alunno', 'classe', 'sezione', 'sezioni'])
<x-layout :titolo="$sezioni[$sezione].' - '.$alunno->nome">
    <p class="text-secondary">{{ $alunno->nominativo }}, classe {{ $classe->nome_completo }}</p>
    @php($figli = auth()->user()->alunniSeguiti()->filter(fn ($x) => $x->classe))
    @if ($figli->count() > 1)<nav class="scelta-figlio" aria-label="Figli">@foreach ($figli as $f)<a @class(['btn btn-sm', 'btn-primary' => $f->is($alunno), 'btn-outline-primary' => ! $f->is($alunno)]) @if ($f->is($alunno)) aria-current="true" @endif href="{{ route('famiglia.show', [$f, $sezione]) }}">{{ $f->nome }} <small>{{ $f->classe->nome }}</small></a>@endforeach</nav>@endif
    <ul class="nav nav-tabs mb-4 d-none d-lg-flex">@foreach ($sezioni as $s => $n)<li class="nav-item"><a @class(['nav-link', 'active' => $s === $sezione]) href="{{ route('famiglia.show', [$alunno, $s]) }}"><x-icona :nome="\App\Support\Icone::sezione($s)" classe="icona-voce" />{{ $n }}</a></li>@endforeach</ul>
    {{ $slot }}
</x-layout>

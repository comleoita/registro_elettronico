@php($dirige = auth()->user()->dirigenza())
<x-layout titolo="Elezioni">
    <x-slot:azioni>@if ($dirige)<a class="btn btn-primary btn-sm" href="{{ route('elezioni.create') }}">Nuova elezione</a>@endif </x-slot:azioni>
    @include('elezioni.da-votare')
    @if ($nomine->isNotEmpty())<x-scheda titolo="Le tue nomine"><ul class="lista-destinatari mb-0">
        @foreach ($nomine as $n)<li><span><strong>{{ $n->carica }}</strong><br><small>Dal {{ $n->dal->format('d/m/Y') }}@if ($n->stato !== 'in_carica') - {{ mb_strtolower(\App\Models\Elezioni\Nomina::STATI[$n->stato]) }}@endif</small></span><a class="btn btn-outline-primary btn-sm" href="{{ route('elezioni.nomine.decreto', $n) }}">Scarica la nomina</a></li>@endforeach
    </ul></x-scheda>@endif
    <x-scheda titolo="Tutte le elezioni">
        <x-tabella :colonne="['Elezione', 'Si vota', 'Stato']" vuoto="Nessuna elezione.">@foreach ($elezioni as $e)<tr>
            <td><a href="{{ route('elezioni.show', $e) }}"><strong>{{ $e->titolo }}</strong></a><br><small>{{ $e->annoScolastico->nome }}</small></td>
            <td>{{ ucfirst($e->periodo) }}</td><td><span class="stato stato-ele-{{ $e->fase() }}">{{ $e->fase_nome }}</span></td></tr>@endforeach</x-tabella>
        {{ $elezioni->links() }}
    </x-scheda>
    @if (auth()->user()->dirigente())<x-scheda titolo="Altri organi"><ul class="lista-destinatari mb-0">
        @foreach (config('elezioni.da_attivare') as $tipo => $nota)@php($attiva = \App\Services\Elezioni::attiva($tipo))
        <li class="gap-3"><span><strong>{{ config("elezioni.tipi.$tipo.nome") }}</strong> @if ($attiva)<span class="stato stato-in_corso">Attivo</span>@endif<br><small>{{ $nota }}</small></span><x-azione :url="route('elezioni.attiva', $tipo)" :dati="['attiva' => $attiva ? 0 : 1]" classe="btn btn-outline-primary btn-sm">{{ $attiva ? 'Disattiva' : 'Attiva' }}</x-azione></li>@endforeach
    </ul></x-scheda>@endif
</x-layout>

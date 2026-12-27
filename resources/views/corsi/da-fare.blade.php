@php($sezioni = ['ritardo' => 'In ritardo', 'settimana' => 'In scadenza', 'dopo' => 'Più avanti', 'restituiti' => 'Restituiti', 'consegnati' => 'Consegnati, in attesa del docente'])
<x-layout :titolo="auth()->user()->alunno || ! $alunno ? 'Da fare' : 'Da fare: '.$alunno->nome" :percorso="['Classe virtuale' => route('corsi.index')]">
    @include('corsi.figli')
    @if (collect($gruppi)->every(fn ($g) => $g->isEmpty()))<div class="corso-vuoto"><x-icona nome="compiti" classe="icon-primary" /><p>Tutto fatto: non ci sono compiti in sospeso.</p></div>@endif
    @foreach ($sezioni as $k => $n)
        @if (($gruppi[$k] ?? collect())->isNotEmpty())
            <section class="corso-gruppo"><h2 class="h5">{{ $n }} <span class="corso-conta">{{ $gruppi[$k]->count() }}</span></h2>
                <ul class="corso-righe">@foreach ($gruppi[$k] as $e)@include('corsi.riga', ['e' => $e, 'conCorso' => true, 'alunno' => $alunno])@endforeach</ul></section>
        @endif
    @endforeach
</x-layout>

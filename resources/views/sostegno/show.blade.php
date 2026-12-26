@php($u = auth()->user())
<x-layout :titolo="$alunno->nominativo" :percorso="$scrive || $u->dirigenza() ? ['Registro di sostegno' => route('sostegno.index')] : [$classe->nome => route('classi.show', $classe)]">
    @if ($scrive || $u->dirigenza())
        <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('sostegno.stampa', $alunno) }}">Stampa il diario</a></x-slot:azioni>
    @endif
    <p>Classe {{ $classe->nome }}. Docente di sostegno: <strong>{{ $docenti->join(', ') ?: 'da assegnare' }}</strong>. <a href="{{ route('alunni.show', $alunno) }}">Scheda e documenti</a></p>
    @if ($scrive)
        <x-pannello titolo="Nuova attività" :aperto="$attivita->isEmpty()"><form method="post" action="{{ route('sostegno.store', $alunno) }}">@csrf<div class="row">
            <x-campo nome="data" etichetta="Data" tipo="date" :valore="today()" max="{{ today()->format('Y-m-d') }}" col="col-md-4" required /><x-scelta nome="ora" etichetta="Ora" :opzioni="$ore" vuoto="Non indicata" col="col-md-3" />
            <x-area nome="testo" etichetta="Attività svolta" required /><x-spunta nome="visibile_famiglia" etichetta="Mostra ai genitori dello studente" col="col-12" />
        </div><button class="btn btn-primary btn-sm mt-3">Registra</button></form></x-pannello>
    @endif
    <x-scheda titolo="Diario delle attività">
        @forelse ($attivita as $s)
            <div class="border-bottom pb-2 mb-3"><strong>@giorno($s->data)</strong>{{ $s->ora ? ", {$s->ora}ª ora" : '' }} <small class="text-secondary">{{ $s->docente->nominativo }}{{ $s->visibile_famiglia ? ' - visibile ai genitori' : '' }}</small><p class="testo-libero mb-1">{{ $s->testo }}</p>
                @if ($s->docente_id === $u->docente?->id)
                    <details><summary class="small">Modifica</summary><form method="post" action="{{ route('sostegno.update', $s) }}" class="pt-4">@csrf @method('put')<div class="row">
                        <x-campo nome="data" etichetta="Data" tipo="date" :valore="$s->data" col="col-md-4" required /><x-scelta nome="ora" etichetta="Ora" :opzioni="$ore" :valore="$s->ora" vuoto="Non indicata" col="col-md-3" />
                        <x-area nome="testo" etichetta="Attività svolta" :valore="$s->testo" required /><x-spunta nome="visibile_famiglia" etichetta="Mostra ai genitori dello studente" :valore="$s->visibile_famiglia" col="col-12" />
                    </div><button class="btn btn-primary btn-sm mt-3">Salva</button></form>
                    <x-azione :url="route('sostegno.destroy', $s)" metodo="delete" conferma="Eliminare l'attività dal diario?" classe="btn btn-link btn-xs p-0">Elimina</x-azione></details>
                @endif</div>
        @empty<p class="text-secondary mb-0">Nessuna attività registrata.</p>@endforelse
        {{ $attivita->links('pagine') }}
    </x-scheda>
    @if ($periodi)
        <x-scheda titolo="Voti in tutte le materie">
            @foreach ($periodi as $r)<h3 class="h6">{{ $r['periodo']->nome }}</h3>
                <x-tabella :colonne="['Materia', 'Voti', 'Media']" vuoto="Nessun voto nel periodo.">
                    @foreach ($r['materie'] as $m)<tr><td>{{ $m['materia']->nome }}</td><td>@foreach ($m['voti'] as $v)<x-voto :voto="$v" /> @endforeach</td><td @class(['insufficiente' => \App\Support\Valutazione::insufficiente($m['media'], $classe->ordine, $m['materia']->tipo)])>{{ \App\Support\Valutazione::mediaTesto($m['media'], $classe->ordine, $m['materia']->tipo) }}</td></tr>@endforeach
                </x-tabella>
            @endforeach
        </x-scheda>
    @endif
</x-layout>

<x-layout :titolo="'Orario '.($classe?->nome ?? '')" :percorso="['Orario' => route('orari')]">
    @include('orario.passi')
    @if (! $classe || $ore->isEmpty())<p>Servono almeno una classe e la scansione oraria (Orario, Gestione orario).</p>@else
    <div class="d-flex flex-wrap gap-2 mb-4">@foreach ($classi as $c)<a @class(['btn btn-xs', $c->is($classe) ? 'btn-primary' : 'btn-outline-primary']) href="{{ route('orario.index', $c) }}">{{ $c->nome }}</a>@endforeach</div>
    <div class="table-responsive"><table class="table table-bordered align-middle"><thead><tr><th>Ora</th>@foreach (config('registro.giorni') as $g)<th>{{ $g }}</th>@endforeach</tr></thead><tbody>
        @foreach ($ore as $o)<tr><th scope="row">{{ $o->numero }}ª<br><small class="fw-normal">{{ $o->inizio }}-{{ $o->fine }}</small></th>
            @foreach (config('registro.giorni') as $g => $n)<td>@foreach ($griglia["$g-{$o->numero}"] ?? [] as $x)<div class="mb-1"><strong>{{ $x->cattedra->materia->sigla }}</strong>{{ $x->cattedra->gruppo ? ' '.$x->cattedra->gruppo->nome : '' }} {{ $x->cattedra->docente->cognome }} <small>{{ $x->locale }}</small> <x-azione :url="route('orario.blocca', $x)" classe="btn btn-link btn-xs p-0" title="Un'ora bloccata resta dov'è quando si rigenera l'orario">{{ $x->bloccata ? 'Sblocca' : 'Blocca' }}</x-azione> <x-azione :url="route('orario.destroy', $x)" metodo="delete" classe="btn btn-link btn-xs p-0" aria-label="Rimuovi {{ $x->cattedra->materia->nome }}">Rimuovi</x-azione></div>@endforeach</td>@endforeach</tr>@endforeach
    </tbody></table></div>
    <x-scheda titolo="Aggiungi un'ora"><form method="post" action="{{ route('orario.store', $classe) }}">@csrf<div class="row">
        <x-scelta nome="cattedra_id" etichetta="Cattedra" :opzioni="$cattedre->mapWithKeys(fn ($c) => [$c->id => $c->materia_gruppo.' - '.$c->docente->nominativo])" col="col-md-5" required /><x-scelta nome="giorno" etichetta="Giorno" :opzioni="config('registro.giorni')" col="col-md-3" />
        <x-scelta nome="ora" etichetta="Ora" :opzioni="$ore->mapWithKeys(fn ($o) => [$o->numero => $o->numero.'ª'])" col="col-md-2" /><x-scelta nome="aula_id" etichetta="Aula" :opzioni="$aule" :valore="$classe->aula_id" vuoto="-" col="col-md-2" />
    </div><button class="btn btn-primary btn-sm">Aggiungi</button></form></x-scheda>
    @endif
</x-layout>

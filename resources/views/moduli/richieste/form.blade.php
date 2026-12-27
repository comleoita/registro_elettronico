@php
    $numeri = $ore->mapWithKeys(fn ($o) => [$o->numero => match ($modulo->codice) { 'uscita' => "Dopo la {$o->numero}ª ora ({$o->fine})", 'entrata' => "Alla {$o->numero}ª ora ({$o->inizio})", default => "{$o->numero}ª ora ({$o->inizio} - {$o->fine})" }]);
    if ($modulo->codice === 'uscita') { $numeri = $numeri->slice(0, -1, true); } elseif ($modulo->codice === 'entrata') { $numeri = $numeri->slice(1, null, true); }
@endphp
<x-layout :titolo="$modulo->nome" :percorso="['Richieste' => route('moduli.richieste.index', ['vista' => 'mie'])]">
    <form method="post" action="{{ route('moduli.richieste.store', $modulo) }}" enctype="multipart/form-data">@csrf<x-scheda>
        @if ($modulo->istruzioni)<div class="testo-formattato mb-4">{!! $modulo->istruzioni !!}</div>@endif
        @if ($modulo->orario() && $modulo->regoleTesto())<p><strong>{{ $modulo->regoleTesto() }}</strong></p>@endif
        <div class="row">
            @if ($studenti->isNotEmpty())<x-scelta nome="alunno_id" etichetta="Studente" :opzioni="$studenti->mapWithKeys(fn ($a) => [$a->id => $a->nominativo.' ('.$a->classe->nome.')'])" required />
            @elseif ($classi->isNotEmpty())<x-scelta nome="classe_id" etichetta="Classe" :opzioni="$classi" :vuoto="$modulo->classeObbligatoria() ? ($classi->count() > 1 ? 'Scegli' : null) : ($modulo->codice === 'gita' ? 'Più classi o nessuna' : 'Nessuna, riguarda solo me')" :required="$modulo->classeObbligatoria()" />@endif
            @if ($modulo->evacuazione())<x-campo nome="dal" etichetta="Giorno della prova" tipo="date" :valore="today()" :max="today()->format('Y-m-d')" col="col-md-4" required />
            @elseif ($modulo->codice === 'scambio')
                <x-campo nome="dal" etichetta="Giorno dell'ora che cedi" tipo="date" :min="today()->format('Y-m-d')" col="col-6 col-md-3" required /><x-scelta nome="ora" etichetta="Ora che cedi" :opzioni="$numeri" col="col-6 col-md-3" required /><x-scelta nome="collega_id" etichetta="Collega che la prende" :opzioni="$colleghi" vuoto="Scegli" required />
                <x-campo nome="rende_il" etichetta="Giorno dell'ora che prendi in cambio" tipo="date" :min="today()->format('Y-m-d')" col="col-6 col-md-3" aiuto="Vuoto: nessuna restituzione." /><x-scelta nome="rende_ora" etichetta="Ora che prendi" :opzioni="$numeri" vuoto="Nessuna" col="col-6 col-md-3" />
            @elseif ($modulo->personale())
                <x-campo nome="dal" etichetta="Dal" tipo="date" :min="today()->format('Y-m-d')" col="col-6 col-md-3" required /><x-campo nome="al" etichetta="Al" tipo="date" :min="today()->format('Y-m-d')" col="col-6 col-md-3" aiuto="Vuoto: un solo giorno." />
                @if ($modulo->codice !== 'ferie')<x-scelta nome="ora" etichetta="Dalla" :opzioni="$numeri" vuoto="Tutto il giorno" col="col-6 col-md-3" aiuto="Solo per un giorno." /><x-scelta nome="ora_fine" etichetta="Alla" :opzioni="$numeri" vuoto="Solo quell'ora" col="col-6 col-md-3" />@endif
            @elseif ($modulo->codice === 'deroga')
                <x-scelta nome="verso" etichetta="Tipo di deroga" :opzioni="['entrata' => 'Entrata: lo studente entra all\'ora scelta', 'uscita' => 'Uscita: lo studente esce dopo l\'ora scelta']" />
                <x-scelta nome="ora" etichetta="Ora" :opzioni="$numeri" col="col-md-4" required /><x-campo nome="dal" etichetta="Dal" tipo="date" :valore="today()" :min="today()->format('Y-m-d')" col="col-6 col-md-4" required /><x-campo nome="al" etichetta="Al" tipo="date" :valore="anno_corrente()?->fine" col="col-6 col-md-4" required />
                <fieldset class="col-12 domanda"><legend>In quali giorni</legend><div class="scala">@foreach (config('registro.giorni') as $g => $n)<label><input type="checkbox" name="giorni[]" value="{{ $g }}" @checked(in_array((string) $g, old('giorni', []), true))> <span>{{ $n }}</span></label>@endforeach</div><small class="text-secondary">Nessuna scelta: tutti i giorni.</small></fieldset>
            @elseif ($modulo->orario())<x-campo nome="dal" etichetta="Giorno" tipo="date" :min="today()->format('Y-m-d')" col="col-md-3" required /><x-scelta nome="ora" :etichetta="$modulo->codice === 'uscita' ? 'Esce' : 'Entra'" :opzioni="$numeri" col="col-md-3" required />@endif
            @include('moduli.campi', ['campi' => $modulo->campi])
            @if ($modulo->allegati_richiesti)<div class="col-12 mb-4"><label for="allegati">{{ $modulo->allegati_richiesti }}{{ $modulo->allegati_obbligatori ? ' *' : '' }}</label><input class="form-control" type="file" id="allegati" name="allegati[]" multiple @required($modulo->allegati_obbligatori) aria-describedby="allegati-nota"><small id="allegati-nota" class="text-secondary">Massimo 10 MB per file.</small></div>@endif
        </div>
        <p class="small text-secondary">Scrivi solo ciò che serve alla richiesta. La leggono solo le persone incaricate dalla scuola.</p>
        <button class="btn btn-primary">Invia</button></x-scheda></form>
</x-layout>

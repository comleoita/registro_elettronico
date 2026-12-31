@php
    $puo = $scrive && ! $data->isFuture() && ! $senzaLezione && ! $bloccato;
    $adesso = now()->format('H:i');
    $oraAttuale = $data->isToday() ? $ore->first(fn ($o) => substr($o->inizio, 0, 5) <= $adesso && $adesso <= substr($o->fine, 0, 5))?->numero : null;
    $base = ['campi' => ['stato' => 'assente', 'ora' => $oraAttuale ?? 1, 'orario' => $data->isToday() ? $adesso : '', 'motivazione' => '', 'giustifica' => false]];
    $tipi = ['presente' => ['P', 'Presente'], 'assente' => ['A', 'Assente'], 'gita' => ['G', 'In gita'], 'breve' => ['RB', 'Ritardo breve'], 'ritardo' => ['R', 'Ritardo'], 'uscita' => ['U', 'Uscita']];
    $lettere = ['presente' => 'P', 'assente' => 'A', 'fuori' => 'F', 'gita' => 'G'];
    $nomiOra = config('registro.stati_ora') + ['gita' => 'In gita'];
@endphp
<x-scheda titolo="Presenze">
    @if ($classe->articolata())
        <p class="d-flex flex-wrap gap-2">@foreach ([null, ...$classe->gruppi] as $gr)<a @class(['btn btn-xs', 'btn-primary' => $gr?->id === $gruppo?->id, 'btn-outline-primary' => $gr?->id !== $gruppo?->id]) @if ($gr?->id === $gruppo?->id) aria-current="true" @endif href="{{ route('registro.show', array_filter([$classe, 'data' => $g, 'gruppo' => $gr?->id])) }}">{{ $gr?->nome ?? 'Tutti' }}</a>@endforeach</p>
    @endif
    @if ($alunni->isEmpty())<p>Nessuno studente iscritto.</p>@else
    <div data-presenze>
        @if ($puo)<p class="d-flex flex-wrap align-items-center gap-3"><span class="small">Premi la lettera di uno studente per cambiarla, oppure spuntane più di uno.</span><button type="button" class="btn btn-primary btn-xs" data-modale="#cambia-presenza" data-scelti data-base="{{ json_encode($base) }}" disabled>Cambia gli studenti scelti<span></span></button></p>@endif
        <div class="table-responsive"><table class="table align-middle presenze">
            <thead><tr>
                @if ($puo)<th scope="col"><input type="checkbox" data-tutti aria-label="Scegli tutti gli studenti"></th>@endif
                <th scope="col">N.</th><th scope="col">Studente</th><th scope="col" class="text-center">Giornata</th>
                @foreach ($lezioni as $n => $l)<th scope="col" class="text-center ora">{{ $n }}ª ora<small>{{ $l->map(fn ($x) => $x->materia?->sigla ?? 'Sost.')->unique()->join(', ') }}</small></th>@endforeach
            </tr></thead>
            <tbody>
            @foreach ($alunni as $a)
                @php
                    $suoi = ($eventi[$a->id] ?? collect())->toBase();
                    $e = $suoi->keyBy('tipo');
                    $stati = $e->has('assenza') ? ['assente'] : ($e->has('gita') ? ['gita'] : ($e->only(['breve', 'ritardo', 'uscita'])->keys()->sort()->values()->all() ?: ['presente']));
                    $ultimo = $suoi->last();
                    $dettaglio = collect([$e->has('breve') ? 'arriva poco dopo l\'inizio della '.$e['breve']->ora.'ª'.($e['breve']->orario ? ' ('.$e['breve']->orario.')' : '') : null, $e->has('ritardo') ? 'entra alla '.$e['ritardo']->ora.'ª'.($e['ritardo']->orario ? ' ('.$e['ritardo']->orario.')' : '') : null, $e->has('uscita') ? 'esce dopo la '.$e['uscita']->ora.'ª'.($e['uscita']->orario ? ' ('.$e['uscita']->orario.')' : '') : null])->filter();
                    $finestra = ['titolo' => $a->nominativo, 'alunni' => [$a->id], 'campi' => ['stato' => $suoi->isEmpty() ? 'assente' : end($stati), 'ora' => $ultimo?->ora ?? $base['campi']['ora'], 'orario' => $ultimo?->ora ? (string) $ultimo->orario : $base['campi']['orario'], 'motivazione' => (string) $ultimo?->motivazione, 'giustifica' => (bool) $ultimo?->giustificata()]];
                    $etichetta = collect($stati)->map(fn ($s) => $tipi[$s][1])->join(' e ');
                    $via = $estero->get($a->id);
                    $esterne = collect($fuori[$a->id] ?? []);
                    $sueNote = $note->where('alunno_id', $a->id)->where('tipo', 'disciplinare')->whereNull('annullata_il');
                @endphp
                <tr @class(['con-nota' => $sueNote->isNotEmpty()])>
                    @if ($puo)<td><input type="checkbox" @disabled($via) value="{{ $a->id }}" data-studente="{{ $a->nominativo }}" aria-label="Scegli {{ $a->nominativo }}"></td>@endif
                    <td>{{ $loop->iteration }}</td>
                    <td><a class="nome-studente" href="{{ route('registro.studente', [$classe, $a, 'data' => $g]) }}" data-scheda="#scheda-studente">{{ $a->nominativo }}</a>@if ($a->data_nascita)<small class="d-block text-secondary">{{ $a->data_nascita->format('d/m/Y') }}</small>@endif
                        @if ($via)<small class="d-block">Studia all'estero ({{ $via->destinazione }}) fino al @giorno($via->al)</small>@endif
                        @if ($dettaglio->isNotEmpty())<small class="d-block">{{ ucfirst($dettaglio->join(', ')) }}</small>@endif
                        @if ($suoi->isNotEmpty() && ! $e->has('gita') && $suoi->contains(fn ($x) => $x->tipo !== 'breve'))<small @class(['d-block', 'text-secondary' => $suoi->every->giustificata(), 'insufficiente' => ! $suoi->every->giustificata()])>{{ $suoi->every->giustificata() ? 'Giustificato' : 'Da giustificare' }}</small>@endif
                        @if ($esterne->isNotEmpty())<small class="d-block text-secondary">Non a scuola alla {{ $esterne->sort()->map(fn ($o) => $o.'ª')->join(' e ') }} ora, per scelta</small>@endif</td>
                    <td class="text-center">
                        @if ($via)<span class="text-secondary">Estero</span>
                        @elseif ($senzaLezione)<span class="stato-giorno"><span class="lettera p-nl"><b>NL</b>No lezione</span></span>
                        @else
                        @if ($puo)<button type="button" class="stato-giorno" data-modale="#cambia-presenza" data-dati="{{ json_encode($finestra) }}" aria-label="{{ $a->nominativo }}: {{ $etichetta }}. Cambia">@else<span class="stato-giorno" aria-label="{{ $etichetta }}">@endif
                        @foreach ($stati as $s)<span class="lettera p-{{ $s }}"><b>{{ $tipi[$s][0] }}</b>{{ $tipi[$s][1] }}</span>@endforeach
                        @if ($puo)</button>@else</span>@endif @endif
                    </td>
                    @foreach ($lezioni as $n => $l)
                        @php
                            $sue = $l->filter(fn ($x) => $x->riguarda($a, $classe));
                            $singola = $oreSingole[$a->id][$n] ?? null;
                            $s = \App\Services\Frequenza::stato($suoi, $n, $singola);
                        @endphp
                        <td class="text-center">@if ($sue->isEmpty() || $via || $esterne->contains($n))<span class="text-secondary" aria-label="Non ha lezione">-</span>
                            @elseif ($senzaLezione)<span class="stato-ora p-nl" title="No lezione">NL</span>
                            @elseif (! $bloccato && $u->cambiaPresenzaOra($classe, $sue))<button type="button" class="stato-ora p-{{ $s }}" title="{{ $nomiOra[$s] }}" data-modale="#cambia-ora" data-dati="{{ json_encode(['titolo' => $a->nominativo.', '.$n.'ª ora', 'campi' => ['alunno_id' => $a->id, 'ora' => $n, 'stato_ora' => $s === 'gita' ? 'giornata' : $s]]) }}" aria-label="{{ $a->nominativo }}, {{ $n }}ª ora: {{ $nomiOra[$s] }}. Cambia">{{ $lettere[$s] }}</button>
                            @else<span class="stato-ora p-{{ $s }}" title="{{ $nomiOra[$s] }}">{{ $lettere[$s] }}<span class="visually-hidden">: {{ $nomiOra[$s] }}</span></span>@endif</td>
                    @endforeach
                </tr>
                @foreach ($sueNote as $nota)
                    <tr class="riga-nota"><td colspan="{{ 3 + ($puo ? 1 : 0) + $lezioni->count() }}"><div class="nota-studente">
                        @if (! $bloccato && ($u->dirigenza() || $nota->autore_id === $u->id))<x-azione :url="route('registro.annullaNota', $nota)" conferma="Eliminare la nota disciplinare di {{ $a->nominativo }}? Non la vedranno più né i docenti né la famiglia. Resta traccia nel registro delle attività." classe="togli-nota" title="Elimina la nota"><span aria-hidden="true">X</span><span class="visually-hidden">Elimina la nota</span></x-azione>@endif
                        <p><strong>Nota disciplinare</strong> <small class="text-secondary">{{ $nota->autore->nominativo }}</small><br><span class="testo-libero">{{ $nota->testo }}</span>@if ($nota->provvedimento)<br><small>Provvedimento: {{ $nota->provvedimento }}</small>@endif</p></div></td></tr>
                @endforeach
            @endforeach
            </tbody>
        </table></div>
        <p class="small mb-0">@if ($senzaLezione)NL: in questo giorno non c'è lezione. @elseif ($lezioni->isEmpty())Le colonne delle ore compaiono dopo la firma.@else Nelle ore: P presente, A assente, F presente fuori aula, G in gita. Le cambiano il docente di quell'ora, il coordinatore e la dirigenza.@endif</p>
    </div>
    @endif
</x-scheda>
@if ($puo)
    <x-modale id="cambia-presenza" titolo="Presenza" :azione="route('registro.presenza', $classe)" salva="Conferma">
        <div class="col-12" data-stati>
            <input type="hidden" name="data" value="{{ $g }}">
            <div data-alunni>@foreach (array_filter((array) old('alunni'), 'is_scalar') as $x)<input type="hidden" name="alunni[]" value="{{ $x }}">@endforeach</div>
            <fieldset class="scelta-stato"><legend class="visually-hidden">Stato nella giornata</legend>@foreach ($tipi as $k => [$lettera, $nome])<label><input type="radio" name="stato" value="{{ $k }}" @checked(old('stato', 'assente') === $k)><span class="lettera p-{{ $k }}"><b>{{ $lettera }}</b>{{ $nome }}</span></label>@endforeach</fieldset>
            <div class="row" data-per-stato="breve ritardo uscita"><x-scelta nome="ora" etichetta="Entra alla" :opzioni="$numeri->map(fn ($n) => $n.' ora')->all()" col="col-6" /><x-campo nome="orario" etichetta="Orario" tipo="time" col="col-6" /></div>
            <div class="row" data-per-stato="assente breve ritardo uscita gita"><x-campo nome="motivazione" etichetta="Motivo o annotazione" col="col-12" maxlength="255" /></div>
            <div class="row" data-per-stato="assente ritardo uscita"><x-spunta nome="giustifica" etichetta="Già giustificata" :valore="old('giustifica')" col="col-12" /></div>
            <p class="small mb-0" data-per-stato="breve">Lo studente è presente: non perde l'ora e la famiglia non deve giustificare.</p>
        </div>
    </x-modale>
@endif
@if ($lezioni->isNotEmpty() && ! $senzaLezione && ! $bloccato)
    <x-modale id="cambia-ora" titolo="Stato nell'ora" :azione="route('registro.presenzaOra', $classe)" salva="Conferma">
        <div class="col-12">
            <input type="hidden" name="data" value="{{ $g }}"><input type="hidden" name="alunno_id" value="{{ old('alunno_id') }}"><input type="hidden" name="ora" value="{{ old('ora') }}">
            <fieldset class="scelta-stato tre"><legend class="visually-hidden">Stato nell'ora</legend>@foreach (config('registro.stati_ora') as $k => $nome)<label><input type="radio" name="stato_ora" value="{{ $k }}" @checked(old('stato_ora') === $k)><span class="lettera p-{{ $k }}"><b>{{ $lettere[$k] }}</b>{{ $nome }}</span></label>@endforeach
                <label class="larga"><input type="radio" name="stato_ora" value="giornata" @checked(old('stato_ora') === 'giornata')><span class="lettera">Come nella giornata</span></label></fieldset>
        </div>
    </x-modale>
@endif
<div class="modal fade" id="scheda-studente" tabindex="-1" aria-labelledby="scheda-studente-titolo" aria-hidden="true"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title h5" id="scheda-studente-titolo" data-titolo>Studente</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Chiudi"><x-icona nome="close" classe="icon" /></button></div>
    <div class="modal-body" aria-live="polite"></div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-primary btn-sm" data-bs-dismiss="modal">Chiudi</button></div>
</div></div></div>

@use('App\Services\Sostituzioni')
@php
    $g = $q->data->format('Y-m-d');
    $vai = fn ($x) => route('sostituzioni.index', ['data' => $x->format('Y-m-d')]);
    $tipi = ['eccedente' => 'A pagamento', 'recupero' => 'Recupero di un permesso', 'potenziamento' => 'Potenziamento'];
@endphp
<x-layout titolo="Sostituzioni">
    <x-slot:azioni>
        <a class="btn btn-primary btn-sm" href="{{ route('sostituzioni.stampa', ['esporre', 'data' => $g]) }}">Foglio da esporre (A3)</a>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('sostituzioni.stampa', ['dirigenza', 'data' => $g]) }}">Report per la dirigenza (A3)</a>
        @if ($q->data->betweenIncluded(today(), today()->addDays(7)))<a class="btn btn-outline-primary btn-sm" href="{{ route('sostituzioni.giorno', ['data' => $g]) }}">Come la vedono docenti e studenti</a>@endif
        <x-esporta rotta="sostituzioni.esporta" />
    </x-slot:azioni>
    <div class="giorno-scelto"><a class="btn btn-outline-primary btn-sm" href="{{ $vai($q->data->copy()->subDay()) }}" aria-label="Giorno precedente">‹</a>
        <form><label class="visually-hidden" for="giorno">Giorno</label><input class="form-control" type="date" id="giorno" name="data" value="{{ $g }}" data-invia></form>
        <a class="btn btn-outline-primary btn-sm" href="{{ $vai($q->data->copy()->addDay()) }}" aria-label="Giorno successivo">›</a>
        <strong>{{ ucfirst($q->data->translatedFormat('l j F Y')) }}</strong></div>
    @if ($q->chiusura)<div class="alert alert-warning">{{ $q->chiusura }}</div>@endif
    @if ($q->sciopero)<div class="alert alert-warning">Sciopero dei docenti. Le sostituzioni si scelgono una per una, solo fra chi oggi ha già ore a scuola: chi ha il giorno libero non si può chiamare. L'accordo consente di spostare chi non sciopera, se lo sciopero non viene ostacolato: la decisione è del dirigente.</div>@endif

    <div class="row">
        <div class="col-lg-6"><x-scheda titolo="Docenti assenti tutto il giorno"><x-tabella :colonne="['Docente', 'Motivo', 'Fino al']" vuoto="Nessuno.">
            @foreach ($intera as $a)<tr><td>{{ $a->docente->nominativo }}</td><td>{{ etichetta('motivi_assenza_docente', $a->motivo) }}@if ($a->autorizzazione)<br><a class="small" href="{{ route('moduli.autorizzazioni.show', $a->autorizzazione) }}">{{ $a->autorizzazione->titolo }}</a>@endif</td><td>@giorno($a->al)</td></tr>@endforeach
        </x-tabella></x-scheda></div>
        <div class="col-lg-6"><x-scheda titolo="Docenti assenti solo nelle ore"><x-tabella :colonne="['Docente', 'Ore', 'Motivo']" vuoto="Nessuno.">
            @foreach ($parziale as $a)<tr><td>{{ $a->docente->nominativo }}</td><td>{{ $a->ore }}</td><td>{{ etichetta('motivi_assenza_docente', $a->motivo) }}@if ($a->autorizzazione)<br><a class="small" href="{{ route('moduli.autorizzazioni.show', $a->autorizzazione) }}">{{ $a->autorizzazione->titolo }}</a>@endif</td></tr>@endforeach
        </x-tabella></x-scheda></div>
    </div>
    <p><a href="{{ route('supplenze.index', ['data' => $g]) }}">Registra o correggi un'assenza</a></p>

    <x-scheda titolo="Sostituzioni">
        <x-slot:azioni>
            @if ($righe->contains(fn ($r) => $r->supplenza?->automatica))<x-azione :url="route('sostituzioni.azzera')" :dati="['data' => $g]" conferma="Togliere gli abbinamenti automatici di questo giorno? Quelli scelti a mano restano." classe="btn btn-outline-primary btn-sm">Togli le automatiche</x-azione>@endif
            @if ($daAvvisare)<x-azione :url="route('sostituzioni.avvisa')" :dati="['data' => $g]" classe="btn btn-outline-primary btn-sm">Avvisa i docenti</x-azione>@endif
            @unless ($q->sciopero)<x-azione :url="route('sostituzioni.genera')" :dati="['data' => $g]" classe="btn btn-primary btn-sm">Genera le sostituzioni</x-azione>@endunless
        </x-slot:azioni>
        <ul class="legenda"><li><span class="stato stato-sost-scoperta">{{ $conta['scoperta'] ?? 0 }}</span> scoperte</li><li><span class="stato stato-sost-coperta">{{ $conta['coperta'] ?? 0 }}</span> coperte</li><li><span class="stato stato-sost-pagamento">{{ $conta['pagamento'] ?? 0 }}</span> a pagamento</li></ul>
        <x-tabella :colonne="['Ora', 'Classe', 'Aula', 'Materia', 'Assente', 'Sostituto', '']" vuoto="Nessuna ora da coprire." class="sostituzioni">
            @foreach ($righe as $r)
                <tr class="riga-{{ $r->stato }}"><td>{{ $r->ora }}ª</td><td><strong>{{ $r->nome }}</strong></td><td>{{ $r->locale ?? '-' }}</td><td>{{ $r->materia ?? '-' }}</td>
                    <td>@forelse ($r->assenze as $a){{ $a->docente->nominativo }}<br>@empty - @endforelse</td>
                    <td><span class="stato stato-sost-{{ $r->stato }}">{{ Sostituzioni::STATI[$r->stato] }}</span>
                        @if ($r->supplenza) <strong>{{ $r->supplenza->supplente->nominativo }}</strong><br><small>{{ etichetta('tipi_supplenza', $r->supplenza->tipo) }}{{ $r->supplenza->avvisato_il ? ', avvisato' : '' }}</small>@endif
                        @if ($r->nota)<br><small>{{ $r->nota }}</small>@endif
                        @if ($r->stato === 'scoperta')
                            @php($scelte = $q->scelte($r))
                            @if ($scelte)<form method="post" action="{{ route('sostituzioni.store') }}" class="scelta-sostituto">@csrf
                                @foreach (['data' => $g, 'ora' => $r->ora, 'cattedra_id' => $r->cattedra_id] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                                <select name="supplente_id" aria-label="Docente per la {{ $r->ora }}ª ora in {{ $r->nome }}" required><option value="">Scegli un docente libero</option>
                                    @foreach ($scelte as $gruppo => $docentiGruppo)<optgroup label="{{ $gruppo }}">@foreach ($docentiGruppo as $d)<option value="{{ $d->id }}">{{ $d->nominativo }}</option>@endforeach</optgroup>@endforeach</select>
                                <select name="tipo" aria-label="Tipo di ora">@foreach ($tipi as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select>
                                <button class="btn btn-primary btn-xs">Assegna</button></form>
                            @else<br><small>Nessun docente libero a quest'ora.</small>@endif
                        @endif</td>
                    <td>@if ($r->supplenza)<x-azione :url="route('sostituzioni.destroy', $r->supplenza)" metodo="delete" conferma="Annullare la sostituzione?" classe="btn btn-link btn-xs">Annulla</x-azione>@endif</td></tr>
            @endforeach
        </x-tabella>
        <p class="small text-secondary mb-0">"Genera" usa solo chi è a disposizione: prima i docenti della classe, poi chi ne ha fatte meno. Scegliendo a mano, chi è a disposizione o ha la classe in uscita non viene mai segnato a pagamento.</p>
    </x-scheda>

    @if ($proposte->isNotEmpty() || $q->variazioni->isNotEmpty())<x-scheda titolo="Entrate posticipate e uscite anticipate">
        <p>Le prime o le ultime ore di queste classi sono scoperte e non resta nessun docente a disposizione. Confermando, la comunicazione va nell'agenda di studenti e genitori.</p>
        <x-tabella :colonne="['Classe', 'Variazione', '']">
            @foreach ($q->variazioni as $v)<tr><td><strong>{{ $v->classe->nome }}</strong></td><td>{{ $v->testo }} <span class="stato stato-sost-orario">Comunicata</span></td><td><x-azione :url="route('sostituzioni.ripristina', $v)" metodo="delete" conferma="Annullare la variazione per la {{ $v->classe->nome }}? Le famiglie saranno avvisate." classe="btn btn-link btn-xs">Annulla</x-azione></td></tr>@endforeach
            @foreach ($proposte as $v)<tr><td><strong>{{ $v->classe->nome }}</strong></td><td>{{ $v->testo }}</td><td><x-azione :url="route('sostituzioni.riduci')" :dati="['data' => $g, 'classe_id' => $v->classe_id, 'tipo' => $v->tipo]" conferma="{{ $v->classe->nome }}: {{ $v->testo }}. Confermare e avvisare studenti e genitori?" classe="btn btn-primary btn-xs">Conferma e comunica</x-azione></td></tr>@endforeach
        </x-tabella></x-scheda>@endif
    <details class="scheda pannello"><summary class="h5 mb-0">Docenti a disposizione ancora liberi</summary><div class="pt-4"><x-tabella :colonne="['Ora', 'Docenti']">
        @foreach ($disposizione as $o => $d)<tr><td>{{ $o }}ª</td><td>{{ $d->pluck('nominativo')->join(', ') ?: '-' }}</td></tr>@endforeach
    </x-tabella><p class="mb-0"><a href="{{ route('orario.disposizioni') }}">Gestisci le ore a disposizione</a></p></div></details>
    <x-pannello titolo="Aggiungi un'ora che non è in orario"><form method="post" action="{{ route('sostituzioni.store') }}">@csrf<input type="hidden" name="data" value="{{ $g }}"><div class="row">
        <x-scelta nome="ora" etichetta="Ora" :opzioni="$disposizione->keys()->mapWithKeys(fn ($n) => [$n => $n.'ª'])" col="col-6 col-md-2" /><x-scelta nome="classe_id" etichetta="Classe" :opzioni="$classi" col="col-6 col-md-3" /><x-scelta nome="supplente_id" etichetta="Docente" :opzioni="$docenti" col="col-md-4" /><x-scelta nome="tipo" etichetta="Tipo di ora" :opzioni="$tipi" col="col-md-3" />
    </div><button class="btn btn-primary btn-sm">Assegna</button></form></x-pannello>
</x-layout>

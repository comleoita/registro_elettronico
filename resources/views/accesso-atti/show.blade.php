@use('App\Models\AccessoAtti')
@php
    $stato = $r->stato();
    $scadenza = $r->scadenza();
    $legge = $r->scadenzaDiLegge();
    $riesame = $r->scadenzaRiesame();
    $allarme = $r->allarme();
    $viva = ! $r->annullata_il;
    $oggi = today()->format('Y-m-d');
    $data = fn ($d) => $d?->format('d/m/Y');
@endphp
<x-layout :titolo="'Richiesta di accesso n. '.$r->codice">
    <x-slot:azioni>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('accesso-atti.index') }}">Elenco</a>
        @if ($viva)
            @can('dirigenza')@if ($r->siPuoDecidere()) <button type="button" class="btn btn-primary btn-sm" data-modale="#modale-esito">Decidi</button>@endif @endcan
            @if ($r->siPuoConsegnare()) <button type="button" class="btn btn-primary btn-sm" data-modale="#modale-consegna">Registra la consegna</button>@endif
            @can('dirigenza')@if ($r->riesame_il || $r->siPuoRiesaminare()) <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-riesame">Riesame</button>@endif @endcan
        @endif
        @if ($r->esito && $viva) <a class="btn btn-outline-primary btn-sm" href="{{ route('accesso-atti.provvedimento', $r) }}">Provvedimento</a>@endif
    </x-slot:azioni>

    @if (! $viva)<div class="alert alert-danger">Richiesta annullata il {{ $data($r->annullata_il) }}: {{ $r->annullata_motivo }}</div>
    @elseif ($stato === 'silenzio')<div class="alert alert-danger">Sono passati trenta giorni senza risposta: la richiesta si intende respinta (art. 25, c. 4, L. 241/1990). Il richiedente può rivolgersi al TAR o alla Commissione per l'accesso entro trenta giorni. La scuola può ancora rispondere.</div>
    @elseif ($stato === 'scaduta')<div class="alert alert-danger">Il termine è passato: rispondi al più presto. Il richiedente può chiedere il riesame.</div>
    @elseif ($stato === 'attesa')<div class="alert alert-info">Il termine di trenta giorni riparte quando arriva la domanda completata.</div>
    @elseif ($allarme === 'vicina')<div class="alert alert-warning">La scadenza è vicina: {{ $data($r->prossimaScadenza()) }}.</div>@endif

    <x-scheda titolo="Richiesta">
        @if ($viva)<x-slot:azioni><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-dati">Correggi i dati</button></x-slot:azioni> @endif
        <dl class="row mb-0">
            <dt class="col-sm-3">Stato</dt><dd class="col-sm-9">{{ AccessoAtti::STATI[$stato] }}</dd>
            <dt class="col-sm-3">Tipo</dt><dd class="col-sm-9">{{ AccessoAtti::TIPI[$r->tipo] }}</dd>
            <dt class="col-sm-3">Arrivata il</dt><dd class="col-sm-9">{{ $data($r->arrivata_il) }} ({{ AccessoAtti::MEZZI[$r->mezzo] }})@include('protocollo.inriga', ['di' => $r])</dd>
            <dt class="col-sm-3">Scadenza</dt><dd class="col-sm-9">{{ $data($scadenza) ?? 'In attesa della domanda completata' }}@if ($legge && $scadenza->ne($legge))<br><small>Spostata: di legge era il {{ $data($legge) }}. {{ $r->proroga_motivo }}</small>@endif
                @if ($r->integrazione_chiesta_il)<br><small>Precisazioni chieste il {{ $data($r->integrazione_chiesta_il) }}@if ($r->integrazione_ricevuta_il), ricevute il {{ $data($r->integrazione_ricevuta_il) }}@endif. {{ $r->integrazione_nota }}</small>@endif</dd>
            <dt class="col-sm-3">Richiedente</dt><dd class="col-sm-9">{{ $r->richiedente }}@if ($r->email)<br>{{ $r->email }}@endif @if ($r->recapito)<br><span style="white-space:pre-line">{{ $r->recapito }}</span>@endif</dd>
            @if ($r->alunno)<dt class="col-sm-3">Studente</dt><dd class="col-sm-9">{{ $r->alunno->nominativo }}</dd>@endif
            <dt class="col-sm-3">Oggetto</dt><dd class="col-sm-9">{{ $r->oggetto }}</dd>
            @if ($r->motivazione)<dt class="col-sm-3">Motivazione</dt><dd class="col-sm-9" style="white-space:pre-line">{{ $r->motivazione }}</dd>@endif
        </dl>
        @if ($viva && ! $r->esito)
            <div class="d-flex flex-wrap gap-2 mt-3">
                <button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-integrazione">Precisazioni</button>
                @if ($legge)<button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-proroga">Nuova scadenza</button>@endif
            </div>
        @endif
    </x-scheda>

    @if ($r->prevedeControinteressati())
        <x-scheda titolo="Controinteressati">
            @if ($viva)<x-slot:azioni><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-nuovo-controinteressato">Aggiungi</button></x-slot:azioni> @endif
            <x-tabella :colonne="['Chi', 'Avviso', 'Opposizione', '']" vuoto="Nessun controinteressato.">
                @foreach ($r->controinteressati as $c)
                    <tr><td>{{ $c->nome }}@if ($c->recapito)<br><small class="text-secondary">{{ $c->recapito }}</small>@endif</td>
                        <td>@if ($c->avvisato_il){{ $data($c->avvisato_il) }}<br><small class="text-secondary">si può opporre fino al {{ $data($c->termine) }}</small>@else<span class="badge bg-warning text-dark">Da avvisare</span>@endif</td>
                        <td>@if ($c->opposizione_il){{ $data($c->opposizione_il) }}<br><small>{{ $c->opposizione }}</small>@endif @if ($c->esito_comunicato_il)<br><small class="text-secondary">accoglimento comunicato il {{ $data($c->esito_comunicato_il) }}</small>@endif</td>
                        <td class="text-end">@if ($viva)<a class="btn btn-outline-primary btn-xs" href="{{ route('accesso-atti.controinteressati.avviso', [$r, $c]) }}">Lettera</a>
                            <button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-controinteressato" data-dati="{{ json_encode(['azione' => route('accesso-atti.controinteressati.update', [$r, $c]), 'titolo' => $c->nome, 'campi' => ['nome' => $c->nome, 'recapito' => $c->recapito, 'avvisato_il' => $c->avvisato_il?->format('Y-m-d'), 'ricevuto_il' => $c->ricevuto_il?->format('Y-m-d'), 'opposizione_il' => $c->opposizione_il?->format('Y-m-d'), 'opposizione' => $c->opposizione, 'esito_comunicato_il' => $c->esito_comunicato_il?->format('Y-m-d')]]) }}">Modifica</button>
                            @unless ($c->avvisato_il)<x-azione :url="route('accesso-atti.controinteressati.destroy', [$r, $c])" metodo="delete" conferma="Togliere {{ $c->nome }}?" classe="btn btn-link btn-xs">Togli</x-azione>@endunless @endif</td></tr>
                @endforeach
            </x-tabella>
            <p class="small text-secondary mb-0">{{ $r->tipo === 'generalizzato' ? 'L\'avviso sospende il termine fino all\'opposizione, per non più di dieci giorni dal ricevimento.' : 'Si decide dopo i dieci giorni per l\'opposizione; il termine di trenta giorni intanto continua a correre.' }}</p>
        </x-scheda>
    @endif

    @if ($r->esito || $r->riesame_il)
        <x-scheda titolo="Decisione">
            <dl class="row mb-0">
                @if ($r->esito)
                    <dt class="col-sm-3">Esito</dt><dd class="col-sm-9">{{ AccessoAtti::ESITI[$r->esito] }} il {{ $data($r->esito_il) }}@if ($r->differita_al), fino al {{ $data($r->differita_al) }}@endif @if ($r->decisore)<br><small class="text-secondary">{{ $r->decisore->nominativo }}</small>@endif</dd>
                    @if ($r->esito_motivazione)<dt class="col-sm-3">Motivazione</dt><dd class="col-sm-9" style="white-space:pre-line">{{ $r->esito_motivazione }}</dd>@endif
                @endif
                @if ($r->consegnata_il)<dt class="col-sm-3">Consegna</dt><dd class="col-sm-9">{{ AccessoAtti::CONSEGNE[$r->modo_consegna] }}, {{ $data($r->consegnata_il) }}</dd>@endif
                @if ($r->riesame_il)
                    <dt class="col-sm-3">Riesame</dt><dd class="col-sm-9">{{ AccessoAtti::RIESAMI[$r->riesame_a] }}, presentato il {{ $data($r->riesame_il) }}.
                        @if ($r->garante_chiesto_il)<br>Parere del Garante chiesto il {{ $data($r->garante_chiesto_il) }}@if ($r->garante_risposto_il), arrivato il {{ $data($r->garante_risposto_il) }}@endif.@endif
                        @if ($r->riesame_deciso_il)<br>{{ AccessoAtti::RIESAME_ESITI[$r->riesame_esito] }} il {{ $data($r->riesame_deciso_il) }}.
                            @if ($r->tipo === 'documentale' && in_array($r->riesame_esito, ['accolto', 'parziale'], true))<br><strong>La scuola ha trenta giorni per confermare il rifiuto con un provvedimento motivato, altrimenti l'accesso è consentito.</strong>@endif
                        @else<br>La decisione è attesa entro il {{ $data($riesame) }}.@endif</dd>
                @endif
            </dl>
        </x-scheda>
    @endif

    <x-scheda titolo="File">
        <ul class="mb-3">@forelse ($r->allegati as $a)<li><a href="{{ route('accesso-atti.allegato', [$r, $a]) }}">{{ $a->nome }}</a></li>@empty<li class="text-secondary">Nessun file.</li>@endforelse</ul>
        @if ($viva)<form method="post" action="{{ route('accesso-atti.allega', $r) }}" enctype="multipart/form-data" class="d-flex flex-wrap gap-2 align-items-center">@csrf<label class="visually-hidden" for="nuovi-allegati">File da aggiungere</label><input type="file" name="allegati[]" id="nuovi-allegati" class="form-control w-auto" multiple required><button class="btn btn-outline-primary btn-xs">Aggiungi</button></form>@endif
    </x-scheda>

    <x-scheda titolo="Registro degli accessi">
        <p class="mb-2">{{ $r->oggetto_pubblico ? 'Testo pubblico: '.$r->oggetto_pubblico : 'Senza testo pubblico: la richiesta non compare nel registro pubblicato sul sito.' }}</p>
        @if ($viva)<button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-pubblico">Scrivi il testo pubblico</button>@endif
    </x-scheda>

    <x-pannello titolo="Storico">
        <x-tabella :colonne="['Quando', 'Chi', 'Che cosa']">
            @foreach ($r->eventi as $e)<tr><td>{{ $e->creato_il->format('d/m/Y H:i') }}</td><td>{{ $e->operatore }}</td><td>{{ $e->cosa }}@if ($e->nota)<br><small style="white-space:pre-line">{{ $e->nota }}</small>@endif</td></tr>@endforeach
        </x-tabella>
    </x-pannello>
    @if ($viva && (! $r->esito || auth()->user()->dirigenza()))<p class="mt-3"><button type="button" class="btn btn-link btn-xs" data-modale="#modale-annulla">Annulla la richiesta</button></p>@endif

    @if ($viva)
        <x-modale id="modale-dati" titolo="Correggi i dati" :azione="route('accesso-atti.update', $r)" metodo="put" larga>
            <x-campo nome="richiedente" etichetta="Richiedente" :valore="$r->richiedente" required maxlength="200" />
            <x-campo nome="email" etichetta="Email o PEC" tipo="email" :valore="$r->email" maxlength="200" />
            <x-area nome="recapito" etichetta="Indirizzo e altri recapiti" righe="2" :valore="$r->recapito" />
            <x-scelta nome="alunno_id" etichetta="Studente" :opzioni="$studenti" :valore="$r->alunno_id" vuoto="Nessuno" col="col-12" />
            <x-campo nome="oggetto" etichetta="Documenti o dati richiesti" :valore="$r->oggetto" required maxlength="500" col="col-12" />
        </x-modale>
        <x-modale id="modale-integrazione" titolo="Richiesta di precisazioni" :azione="route('accesso-atti.integrazione', $r)" metodo="put">
            <x-campo nome="integrazione_chiesta_il" etichetta="Chiesta il" tipo="date" :valore="$r->integrazione_chiesta_il ?? today()" :max="$oggi" required />
            <x-campo nome="integrazione_ricevuta_il" etichetta="Risposta arrivata il" tipo="date" :valore="$r->integrazione_ricevuta_il" :max="$oggi" />
            <x-area nome="integrazione_nota" etichetta="Che cosa manca" :valore="$r->integrazione_nota" />
            <p class="col-12 small mb-0">{{ $r->tipo === 'documentale' ? 'Se la domanda è irregolare o incompleta va comunicato entro dieci giorni: il termine riparte da quando arriva completata (art. 6, D.P.R. 184/2006).' : 'Per l\'accesso civico la legge non prevede che il termine si fermi.' }}</p>
        </x-modale>
        <x-modale id="modale-proroga" titolo="Nuova scadenza" :azione="route('accesso-atti.proroga', $r)" metodo="put">
            <p class="col-12">La legge non prevede proroghe dei trenta giorni. Usala solo se una norma lo consente, e scrivi quale.</p>
            <x-campo nome="proroga_al" etichetta="Nuova scadenza" tipo="date" :valore="$r->proroga_al" required />
            <x-campo nome="proroga_motivo" etichetta="Motivo e norma" :valore="$r->proroga_motivo" required maxlength="500" col="col-12" />
        </x-modale>
        @if ($r->prevedeControinteressati())
            @foreach (['modale-nuovo-controinteressato' => 'Nuovo controinteressato', 'modale-controinteressato' => 'Controinteressato'] as $id => $titolo)
                @php($nuovo = $id === 'modale-nuovo-controinteressato')
                <x-modale :id="$id" :titolo="$titolo" :azione="$nuovo ? route('accesso-atti.controinteressati.store', $r) : ''" :metodo="$nuovo ? 'post' : 'put'" larga>
                    <x-campo nome="nome" etichetta="Nome" required maxlength="200" />
                    <x-campo nome="recapito" etichetta="Indirizzo o PEC" maxlength="500" />
                    <x-campo nome="avvisato_il" etichetta="Avvisato il" tipo="date" :max="$oggi" />
                    <x-campo nome="ricevuto_il" etichetta="Avviso ricevuto il" tipo="date" :max="$oggi" />
                    <x-campo nome="opposizione_il" etichetta="Opposizione arrivata il" tipo="date" :max="$oggi" />
                    @unless ($nuovo)<x-campo nome="esito_comunicato_il" etichetta="Accoglimento comunicato il" tipo="date" :max="$oggi" aiuto="Serve se si è opposto e si accoglie lo stesso." />@endunless
                    <x-area nome="opposizione" etichetta="Motivi dell'opposizione" />
                </x-modale>
            @endforeach
        @endif
        @can('dirigenza')
            <x-modale id="modale-esito" titolo="Decisione" :azione="route('accesso-atti.esito', $r)" metodo="put" larga>
                <x-scelta nome="esito" etichetta="Esito" :opzioni="AccessoAtti::ESITI" vuoto="Scegli" required />
                <x-campo nome="esito_il" etichetta="Data del provvedimento" tipo="date" :valore="today()" :max="$oggi" required />
                <x-area nome="esito_motivazione" etichetta="Motivazione" righe="5" aiuto="Obbligatoria se non è accolta per intero: indica la norma e i fatti." />
                <x-campo nome="differita_al" etichetta="Differita fino al" tipo="date" aiuto="Solo per il differimento." />
            </x-modale>
            <x-modale id="modale-riesame" titolo="Riesame" :azione="route('accesso-atti.riesame', $r)" metodo="put" larga>
                <x-campo nome="riesame_il" etichetta="Presentato il" tipo="date" :valore="$r->riesame_il ?? today()" :max="$oggi" required />
                <x-scelta nome="riesame_a" etichetta="Presentato a" :opzioni="array_intersect_key(AccessoAtti::RIESAMI, array_flip($r->tipo === 'documentale' ? ['commissione', 'difensore'] : ['rpct', 'difensore']))" :valore="$r->riesame_a" />
                <x-campo nome="garante_chiesto_il" etichetta="Parere del Garante chiesto il" tipo="date" :valore="$r->garante_chiesto_il" :max="$oggi" />
                <x-campo nome="garante_risposto_il" etichetta="Parere arrivato il" tipo="date" :valore="$r->garante_risposto_il" :max="$oggi" />
                <x-campo nome="riesame_deciso_il" etichetta="Deciso il" tipo="date" :valore="$r->riesame_deciso_il" :max="$oggi" />
                <x-scelta nome="riesame_esito" etichetta="Esito del riesame" :opzioni="AccessoAtti::RIESAME_ESITI" :valore="$r->riesame_esito" vuoto="Non ancora deciso" />
                @if ($r->tipo !== 'documentale')<p class="col-12 small mb-0">Per le scuole statali il responsabile della prevenzione della corruzione e della trasparenza è il direttore dell'Ufficio scolastico regionale: decide entro venti giorni.</p>@endif
            </x-modale>
        @endcan
        @if ($r->siPuoConsegnare())
            <x-modale id="modale-consegna" titolo="Consegna dei documenti" :azione="route('accesso-atti.consegna', $r)" metodo="put">
                <x-scelta nome="modo_consegna" etichetta="Come" :opzioni="AccessoAtti::CONSEGNE" />
                <x-campo nome="consegnata_il" etichetta="Il" tipo="date" :valore="today()" :max="$oggi" required />
            </x-modale>
        @endif
        <x-modale id="modale-pubblico" titolo="Testo per il registro pubblico" :azione="route('accesso-atti.testo-pubblico', $r)" metodo="put">
            <x-campo nome="oggetto_pubblico" etichetta="Oggetto, senza nomi né altri dati personali" :valore="$r->oggetto_pubblico" maxlength="300" col="col-12" aiuto="Lascia vuoto per non pubblicarla." />
        </x-modale>
        @if (! $r->esito || auth()->user()->dirigenza())
            <x-modale id="modale-annulla" titolo="Annulla la richiesta" :azione="route('accesso-atti.annulla', $r)" salva="Annulla la richiesta">
                <p class="col-12">La richiesta resta nel registro, segnata come annullata. Il protocollo, se c'è, si annulla dal protocollo.</p>
                <x-campo nome="motivo" etichetta="Motivo" required maxlength="500" col="col-12" />
            </x-modale>
        @endif
    @endif
</x-layout>

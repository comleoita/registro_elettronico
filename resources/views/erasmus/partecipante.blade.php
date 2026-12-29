@use('App\Models\Erasmus\Atto')
@use('App\Models\Erasmus\Documento')
@use('App\Models\Erasmus\Partecipante')
@php
    $v = $p->viaggio ?? [];
    $minorenne = $p->alunno && ! $p->alunno->maggiorenne();
    $possibili = $p->ruolo === 'accompagnatore' ? ['incarico', 'attestato'] : ($p->alunno_id ? ['accordo', 'contratto', 'risultati', 'attestato'] : ['accordo', 'risultati', 'attestato', 'incarico']);
    $atti = $p->atti->filter(fn ($a) => $a->emesso_il || ! $suo || $contabilita);
    $scrive = $gestisce || $contabilita;
    $aperta = in_array($m->stato, ['programmata', 'confermata'], true);
@endphp
<x-layout :titolo="$p->nominativo" :percorso="$suo && ! $contabilita ? ['Erasmus ed eTwinning' => route('erasmus.mie')] : ['Erasmus ed eTwinning' => route('erasmus.index'), $m->titolo => route('erasmus.mobilita.show', $m)]">
    <p>{{ Partecipante::RUOLI[$p->ruolo] }} a "{{ $m->titolo }}": {{ $m->dove }}, {{ $m->periodo }}. <span class="stato stato-era-{{ $m->stato }}">{{ $m::STATI[$m->stato] }}</span></p>
    @if ($m->partner || $m->giorni_viaggio)<p>@if ($m->partner)Ospita {{ $m->partner->nome }}. @endif Partenza il @giorno($m->partenza), rientro il @giorno($m->rientro).@if ($m->polizza) Assicurazione: {{ $m->polizza }}.@endif</p>@endif
    @if ($passi)<x-scheda titolo="A che punto siamo"><ul class="era-passi">@foreach ($passi as [$testo, $ok])<li @class(['manca' => ! $ok])><x-icona :nome="$ok ? 'check-circle' : 'clock'" classe="icon" /><span>{{ $testo }}<span class="visually-hidden">: {{ $ok ? 'fatto' : 'manca' }}</span></span></li>@endforeach</ul></x-scheda>@endif

    @if ($viaggio && ! $p->esterno())<x-scheda :titolo="$p->alunno_id ? 'Dati per il viaggio e autorizzazione' : 'Dati per il viaggio'">
        @if ($risponde && $aperta)<form method="post" action="{{ route('erasmus.partecipanti.viaggio', $p) }}">@csrf @method('put')<div class="row">
            <x-campo nome="emergenza_nome" :etichetta="Partecipante::VIAGGIO['emergenza_nome']" :valore="$v['emergenza_nome'] ?? null" maxlength="160" required /><x-campo nome="emergenza_telefono" :etichetta="Partecipante::VIAGGIO['emergenza_telefono']" :valore="$v['emergenza_telefono'] ?? null" maxlength="40" required />
            <x-campo nome="documento_tipo" :etichetta="Partecipante::VIAGGIO['documento_tipo']" :valore="$v['documento_tipo'] ?? null" maxlength="60" aiuto="Per esempio carta d'identità o passaporto. Il numero non serve." /><x-campo nome="documento_scade" etichetta="Il documento scade il" tipo="date" :valore="$p->documento_scade" />
            <x-area nome="esigenze" :etichetta="Partecipante::VIAGGIO['esigenze']" :valore="$v['esigenze'] ?? null" righe="2" maxlength="2000" aiuto="Facoltativo. Lo leggono solo chi organizza, chi accompagna e il tutor; è salvato in forma cifrata." />
            <x-spunta nome="tessera" etichetta="Tessera sanitaria europea valida" :valore="$p->tessera" /><x-spunta nome="immagini" etichetta="Acconsento a foto e video per raccontare il progetto" :valore="$p->immagini" />
            @if ($p->alunno_id)<div class="col-12 mt-4"><fieldset><legend class="h6">{{ $minorenne ? 'Autorizzo la partenza' : 'Confermo la partenza' }}</legend><div class="form-check form-check-inline"><input type="radio" name="autorizzato" id="aut-si" value="1" @checked(old('autorizzato', $p->autorizzato === null ? null : (int) $p->autorizzato) == '1') required><label for="aut-si">Sì</label></div><div class="form-check form-check-inline"><input type="radio" name="autorizzato" id="aut-no" value="0" @checked(old('autorizzato', $p->autorizzato === null ? null : (int) $p->autorizzato) === 0 || old('autorizzato') === '0')><label for="aut-no">No</label></div></fieldset></div>
                @if ($minorenne)<x-spunta nome="insieme" etichetta="Dichiaro di decidere d'accordo con l'altro genitore o di essere l'unico a esercitare la responsabilità genitoriale" :valore="$p->autorizzato" col="col-12 mb-3" />@endif @endif</div>
            <button class="btn btn-primary btn-sm mt-2">Salva</button></form>
        @else<dl class="row mb-0">@if ($p->alunno_id)<dt class="col-sm-5">{{ $minorenne ? 'Autorizzazione della famiglia' : 'Conferma dello studente' }}</dt><dd class="col-sm-7">{{ $p->autorizzato === null ? 'in attesa' : ($p->autorizzato ? 'sì' : 'no') }}@if ($p->risposta_il), {{ $p->rispondente?->nominativo }} il {{ $p->risposta_il->format('d/m/Y') }}@endif</dd>@endif
            @foreach (Partecipante::VIAGGIO as $k => $n)@if (filled($v[$k] ?? null))<dt class="col-sm-5">{{ $n }}</dt><dd class="col-sm-7">{{ $v[$k] }}</dd>@endif @endforeach
            <dt class="col-sm-5">Documento, scadenza</dt><dd class="col-sm-7">{{ $p->documento_scade?->format('d/m/Y') ?? 'da indicare' }}</dd><dt class="col-sm-5">Tessera sanitaria europea</dt><dd class="col-sm-7">{{ $p->tessera ? 'sì' : 'da indicare' }}</dd><dt class="col-sm-5">Foto e video</dt><dd class="col-sm-7">{{ $p->immagini ? 'consenso dato' : 'nessun consenso' }}</dd></dl>@endif</x-scheda>@endif

    @if ($p->ruolo === 'partecipante')<x-scheda titolo="Apprendimento">
        @if ($gestisce)<form method="post" action="{{ route('erasmus.partecipanti.update', $p) }}">@csrf @method('put')<div class="row">
            <x-area nome="risultati" etichetta="Risultati di apprendimento attesi" :valore="$p->risultati" maxlength="5000" /><x-area nome="attivita" etichetta="Programma e compiti" :valore="$p->attivita" maxlength="5000" /><x-area nome="valutazione" etichetta="Come viene seguito e valutato" :valore="$p->valutazione" maxlength="5000" />
            @unless ($p->esterno())<x-scelta nome="tutor_id" etichetta="Tutor della scuola" :opzioni="$docenti" :valore="$p->tutor_id" vuoto="Da indicare" />@endunless<x-campo nome="tutor_ospitante" etichetta="Tutor dell'ente ospitante" :valore="$p->tutor_ospitante" maxlength="160" />
            @if ($p->alunno_id && modulo('fsl'))<x-campo nome="ore_fsl" etichetta="Ore di scuola-lavoro da riconoscere" tipo="number" step="0.5" min="0.5" max="400" :valore="$p->ore_fsl" aiuto="Si assegnano quando la mobilità si conclude." />@endif<x-campo nome="rapporto_il" etichetta="Rapporto europeo inviato il" tipo="date" :valore="$p->rapporto_il" />
            <x-spunta nome="minori_opportunita" etichetta="Partecipante con minori opportunità" :valore="$p->minori_opportunita" aiuto="Aggiunge il sostegno all'inclusione." /><x-spunta nome="lingua" etichetta="Supporto linguistico fuori dalla piattaforma europea" :valore="$p->lingua" /></div><button class="btn btn-primary btn-sm mt-3">Salva</button></form>
        @else<dl class="row mb-0">@foreach (['risultati' => 'Risultati attesi', 'attivita' => 'Programma', 'valutazione' => 'Valutazione', 'tutor_ospitante' => 'Tutor dell\'ente ospitante'] as $k => $n)@if ($p->$k)<dt class="col-sm-4">{{ $n }}</dt><dd class="col-sm-8 testo-libero">{{ $p->$k }}</dd>@endif @endforeach<dt class="col-sm-4">Tutor della scuola</dt><dd class="col-sm-8">{{ $p->tutor?->nominativo ?? 'da indicare' }}</dd></dl>@endif</x-scheda>
        @if ($p->alunno_id && ($riconosce || $gestisce || $p->riconoscimento))<x-scheda titolo="Riconoscimento del consiglio di classe">@if ($riconosce || $gestisce)<p>Prima della partenza: contenuti essenziali e contatti. Al rientro: che cosa si riconosce e quali prove integrative servono. Non sono ammessi esami di idoneità.</p><form method="post" action="{{ route('erasmus.partecipanti.riconoscimento', $p) }}">@csrf @method('put')<div class="row"><x-area nome="riconoscimento" etichetta="Decisioni" :valore="$p->riconoscimento" righe="4" maxlength="5000" /></div><button class="btn btn-primary btn-sm">Salva</button></form>@else<p class="testo-libero mb-0">{{ $p->riconoscimento }}</p>@endif</x-scheda>@endif
    @endif

    @if ($atti->isNotEmpty() || $gestisce)<x-scheda titolo="Accordi e attestati">@forelse ($atti as $a)@include('erasmus.riga-atto')@empty<p>Nessun documento preparato.</p>@endforelse
        @if ($gestisce && ($restano = array_diff($possibili, $p->atti->pluck('tipo')->all())))<div class="d-flex flex-wrap gap-2 mt-3">@foreach ($restano as $t)<x-azione :url="route('erasmus.atti.partecipante', $p)" :dati="['tipo' => $t]" classe="btn btn-outline-primary btn-sm">Prepara: {{ mb_strtolower(Atto::TIPI[$t][0]) }}</x-azione>@endforeach</div>@endif
        <p class="small text-secondary mt-3 mb-0">Europass Mobilità si rilascia dalla piattaforma nazionale: la copia si carica qui sotto.</p></x-scheda>@endif
    @include('erasmus.documenti', ['di' => $p, 'cosa' => 'partecipante', 'documenti' => $p->documenti, 'carica' => $suo || $contabilita, 'tipi' => $contabilita ? Documento::TIPI['partecipante'] : array_intersect_key(Documento::TIPI['partecipante'], array_flip(\App\Http\Controllers\Erasmus\DocumentoController::DEL_PARTECIPANTE))])

    @if (($suo && $m->dal <= today()) || $p->relazione)<x-scheda titolo="Relazione al rientro">
        @if ($suo)<p>Racconta che cosa hai fatto e imparato e come lo porterai a scuola. Il rapporto ufficiale si compila invece dal link che arriva per email dal sistema europeo.</p><form method="post" action="{{ route('erasmus.partecipanti.relazione', $p) }}">@csrf @method('put')<div class="row"><x-area nome="relazione" etichetta="Relazione" :valore="$p->relazione" righe="6" maxlength="10000" required /><x-campo nome="rapporto_il" etichetta="Ho inviato il rapporto europeo il" tipo="date" :valore="$p->rapporto_il" /></div><button class="btn btn-primary btn-sm">Salva</button></form>
        @else<p class="testo-libero mb-0">{{ $p->relazione }}</p>@endif</x-scheda>@endif
</x-layout>

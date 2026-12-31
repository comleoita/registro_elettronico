@php
    $u = auth()->user();
    $finale = $scrutinio->periodo->finale;
    $aperto = ! $scrutinio->chiuso();
    $ordine = $scrutinio->classe->ordine;
    $colonne = array_merge(['Studente'], $materie->pluck('sigla')->all(), $ordine === 'primaria' ? ['Comp.'] : ['Comp.', 'Media'], $finale ? array_filter([$scrutinio->classe->haCredito() ? 'Credito' : null, $triennio->isNotEmpty() ? 'Totale' : null, 'Esito']) : []);
@endphp
<x-layout :titolo="'Scrutinio '.$scrutinio->classe->nome.' - '.$scrutinio->periodo->nome" :percorso="['Scrutini' => route('scrutini.index')]">
    <x-slot:azioni>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('scrutini.seduta', $scrutinio) }}">Seduta e verbale</a> @if (($riu = $scrutinio->riunione()) && $riu->vede($u))<a class="btn btn-outline-primary btn-sm" href="{{ route('riunioni.show', $riu) }}">Riunione del Consiglio</a>@endif
        @if ($finale && ! $aperto)<a class="btn btn-primary btn-sm" href="{{ route('scrutini.stampa', [$scrutinio, 'esiti']) }}">Tabellone da affiggere</a>@endif
        @include('competenze.collegamenti')
        <div class="dropdown"><button class="btn btn-outline-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Stampe <x-icona nome="expand" classe="icon-xs icon-primary" /></button><div class="dropdown-menu"><div class="link-list-wrapper"><ul class="link-list">
            @foreach (['tabellone' => 'Tabellone voti', 'verbale' => 'Verbale', 'pagelle' => 'Documenti di valutazione', 'recuperi' => 'Comunicazioni carenze'] as $k => $n)<li><a class="dropdown-item list-item" href="{{ route('scrutini.stampa', [$scrutinio, $k]) }}"><span>{{ $n }}</span></a></li>@endforeach
        </ul></div></div></div>
        @if ($gestisce && $aperto)<x-azione :url="route('scrutini.chiudi', $scrutinio)" conferma="Chiudere lo scrutinio? Voti ed esiti non saranno più modificabili." classe="btn btn-primary btn-sm">Chiudi scrutinio</x-azione>@endif
        @if ($u->gestione() && ! $aperto)<x-azione :url="route('scrutini.pubblica', $scrutinio)" conferma="{{ $scrutinio->pubblicato_il ? 'Nascondere i documenti alle famiglie?' : 'Rendere visibili i documenti alle famiglie?' }}" classe="btn btn-primary btn-sm">{{ $scrutinio->pubblicato_il ? 'Revoca pubblicazione' : 'Pubblica alle famiglie' }}</x-azione>@endif
        @if ($u->dirigenza() && ! $aperto)<x-azione :url="route('scrutini.riapri', $scrutinio)" conferma="Riaprire lo scrutinio? La pubblicazione verrà revocata." classe="btn btn-outline-danger btn-sm">Riapri</x-azione>@endif
        @if ($finale && ! $aperto && $ordine === 'secondo_grado' && ! $scrutinio->classe->terminale())<a class="btn btn-outline-primary btn-sm" href="{{ route('scrutini.integrativo', $scrutinio) }}">Scrutinio differito</a>@endif
    </x-slot:azioni>
    <p>Stato: <strong>{{ $aperto ? 'in corso' : 'chiuso il '.$scrutinio->chiuso_il->format('d/m/Y H:i') }}</strong>{{ $scrutinio->pubblicato_il ? ', pubblicato alle famiglie' : '' }}.</p>
    @if ($scrutinio->pubblicato_il && ($gestisce || $u->gestione()))<p><a class="btn btn-outline-primary btn-sm" href="{{ route('scrutini.letture', $scrutinio) }}">Chi ha letto</a></p>@endif
    @if ($finale && ! $aperto)<p class="small text-secondary">Il tabellone da affiggere contiene solo nomi ed esiti, senza voti: si espone all'interno della scuola, mai online.@if ($ordine === 'secondo_grado' && $scrutinio->classe->terminale()) <strong>Per le quinte l'O.M. 54/2026 prevedeva gli esiti solo nell'area riservata del registro: controlla l'ordinanza dell'anno prima di affiggerlo.</strong>@endif</p>@endif
    @if (! $aperto)
        @php($riunione = $scrutinio->riunione() ?? $scrutinio->riunione(true))
        <x-protocollo :di="$scrutinio" :tipi="$riunione ? ['tabellone'] : ['tabellone', 'verbale_scrutinio']" />
        @if ($riunione)@include('scrutini.verbale-riunione')@endif
    @endif
    @if ($gestisce && $aperto)
        <div class="d-flex flex-wrap gap-2 mb-4"><x-azione :url="route('scrutini.importa', $scrutinio)">Copia i voti proposti mancanti</x-azione><x-azione :url="route('scrutini.importa', $scrutinio)" :dati="['sovrascrivi' => 1]" conferma="Sostituire anche i voti definitivi già inseriti?">Copia e sovrascrivi</x-azione></div>
    @endif
    @if (($rapp = $u->rappresentati($scrutinio))->isNotEmpty())<div class="alert alert-info">In questo scrutinio sostituisci {{ $rapp->pluck('nominativo')->join(', ') }}.</div>@endif
    @include('scrutini.consiglio')
    @if ($materie->contains('tipo', 'civica') && ($aperto || $scrutinio->civica_discussa))
        <x-scheda titolo="Educazione civica"><p class="mb-2">Tutti i docenti della classe danno voti. {{ $scrutinio->classe->coordinatore ? 'La proposta è del coordinatore, '.$scrutinio->classe->coordinatore->nominativo.',' : 'La classe non ha ancora un coordinatore: va nominato perché proponga il voto,' }} e il Consiglio la discute e delibera.</p>
            @if ($scrutinio->civica_discussa)<p class="mb-0"><strong>Il Consiglio ha discusso il voto.</strong> @if ($gestisce && $aperto)<x-azione :url="route('scrutini.civica', $scrutinio)" metodo="put" :dati="['discussa' => 0]" classe="btn btn-link btn-xs">Annulla la conferma</x-azione>@endif</p>
            @elseif ($gestisce)<x-azione :url="route('scrutini.civica', $scrutinio)" metodo="put" :dati="['discussa' => 1]" conferma="Confermi che il Consiglio ha discusso e deliberato insieme il voto di educazione civica? Sarà scritto nel verbale." classe="btn btn-outline-primary btn-sm">Voto discusso dal Consiglio</x-azione>@endif</x-scheda>
    @endif
    <x-tabella :colonne="$colonne" class="tabellone" vuoto="Nessuno studente da scrutinare.">
        @foreach ($alunni as $a)
            @php($e = $esiti[$a->id] ?? null)
            <tr><td><a href="{{ route('scrutini.alunno', [$scrutinio, $a]) }}">{{ $a->nominativo }}</a>@if ($gr = $scrutinio->classe->gruppoDi($a))<br><small class="text-secondary">{{ $gr->nome }}</small>@endif @if ($estero->has($a->id))<br><small class="text-secondary">All'estero</small>@endif</td>
                @foreach ($materie as $m)
                    @php($v = $voti[$a->id][$m->id] ?? null)
                    <td title="{{ $m->nome }}" @class(['insufficiente' => $v?->definitivo !== null && $v->definitivo < 6])>@if ($aperto && ($gestisce || $u->proponeInScrutinio($scrutinio, $m->id, $a)) && $scrutinio->classe->segue($a, $m))<button type="button" class="cella-voto" data-modale="#modale-{{ $gestisce ? 'definitivo' : 'proposta' }}" data-dati="{{ json_encode(['azione' => route('scrutini.voto', [$scrutinio, $a, $m]), 'titolo' => $a->nominativo.' - '.$m->nome, 'testi' => ['nota' => $v?->proposto ? 'Voto proposto dal docente: '.\App\Support\Valutazione::finale($v->proposto, $ordine, $m->tipo).'.' : 'Nessun voto proposto dal docente.'],
                        'opzioni' => [$gestisce ? 'definitivo' : 'proposto' => \App\Support\Valutazione::scala($ordine, $m->tipo)], 'campi' => ['definitivo' => $v?->definitivo, 'proposto' => $v?->proposto, 'non_classificato' => (bool) $v?->non_classificato, 'aiuto' => (bool) $v?->aiuto, 'prova' => $v?->prova, 'ore_assenza' => $v?->ore_assenza, 'recupero' => $v?->recupero, 'carenze' => $v?->carenze]]) }}" aria-label="{{ $a->nominativo }}, {{ $m->nome }}: modifica il voto">@include('scrutini.cella')</button>@else @include('scrutini.cella')@endif</td>
                @endforeach
                <td>@if ($gestisce && $aperto)<button type="button" class="cella-voto" data-modale="#modale-comportamento" data-dati="{{ json_encode(['azione' => route('scrutini.comportamento', [$scrutinio, $a]), 'titolo' => $a->nominativo.' - Comportamento', 'campi' => ['comportamento' => $e?->comportamento, 'giudizio_comportamento' => $e?->giudizio_comportamento]]) }}" aria-label="{{ $a->nominativo }}, comportamento: modifica">{{ $e?->comportamento ? \App\Support\Valutazione::formatta($e->comportamento, $ordine) : '' }}</button>@else{{ $e?->comportamento ? \App\Support\Valutazione::formatta($e->comportamento, $ordine) : '' }}@endif</td>@if ($ordine !== 'primaria')<td>{{ \App\Support\Valutazione::numero($medie[$a->id]) }}</td>@endif
                @if ($finale)@if ($scrutinio->classe->haCredito())<td>{{ $e?->credito }}</td>@endif @if ($triennio->isNotEmpty())<td title="{{ ucfirst(\App\Services\CreditiTriennio::testo($triennio[$a->id])) }}">{{ $triennio[$a->id]['totale'] ?? '' }}</td>@endif<td>{{ $e?->esito_integrativo ? etichetta('esiti_integrativi', $e->esito_integrativo) : $scrutinio->classe->nomeEsito($e?->esito) }}</td>@endif</tr>
        @endforeach
    </x-tabella>
    @if ($aperto && ($gestisce || $u->insegnaIn($scrutinio->classe) || $rapp->isNotEmpty()))@include('scrutini.modali')@endif
    <p class="small text-secondary">@if ($aperto)Seleziona un voto per modificarlo. @endif Tra parentesi i voti proposti non ancora confermati dal Consiglio. L'asterisco indica un 6 raggiunto con lieve aiuto.</p>
    @php($senzaCrediti = $alunni->filter(fn ($a) => $triennio[$a->id]['mancano'] ?? false))
    @if ($senzaCrediti->isNotEmpty())<x-scheda titolo="Crediti degli anni passati da inserire"><p>Non risultano da uno scrutinio di questa scuola. Si scrivono nella scheda dello studente e non impediscono la chiusura.</p><ul class="mb-0">@foreach ($senzaCrediti as $a)<li><a href="{{ route('alunni.show', $a) }}#credito">{{ $a->nominativo }}</a></li>@endforeach</ul></x-scheda>@endif
    @if ($problemi)<x-scheda :titolo="'Da completare prima della chiusura ('.count($problemi).')'"><ul class="mb-0">@foreach ($problemi as $p)<li>{{ $p }}</li>@endforeach</ul></x-scheda>@endif
</x-layout>

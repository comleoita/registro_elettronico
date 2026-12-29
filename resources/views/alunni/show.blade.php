@php($u = auth()->user())
@php($gestione = $u->gestione())
@php($fascicolo = $gestione || ($alunno->classe && $u->coordina($alunno->classe)))
<x-layout :titolo="$alunno->nominativo" :percorso="$gestione ? ['Studenti' => route('alunni.index')] : ['Classi' => route('classi.index')]">
    @if ($gestione)
        <x-slot:azioni>
            <x-anagrafica :persona="$alunno" classe="btn btn-outline-primary btn-sm" />
            @can('protocollo')<a class="btn btn-outline-primary btn-sm" href="{{ route('protocollo.fascicoli.studente', $alunno) }}">Fascicolo documentale</a>@endcan
            <a class="btn btn-outline-primary btn-sm" href="{{ route('certificati.create', ['alunno' => $alunno->id]) }}">Certificato</a>
            <a class="btn btn-primary btn-sm" href="{{ route('alunni.edit', $alunno) }}">Modifica</a>
            <x-azione :url="route('alunni.destroy', $alunno)" metodo="delete" conferma="Eliminare lo studente?" classe="btn btn-outline-danger btn-sm">Elimina</x-azione>
        </x-slot:azioni>
    @endif
    <div class="row">
        <div class="col-lg-6">
            <x-scheda titolo="Anagrafica"><dl class="row mb-0">
                <dt class="col-5">Classe</dt><dd class="col-7">{{ $alunno->classe?->nome ?? 'Nessuna' }}{{ $alunno->indirizzo_frequentato ? ' - '.$alunno->indirizzo_frequentato : '' }}{{ $alunno->gruppo ? " (gruppo {$alunno->gruppo->nome})" : '' }}</dd>
                <dt class="col-5">Nascita</dt><dd class="col-7">@giorno($alunno->data_nascita) {{ $alunno->luogo_nascita }} {{ $alunno->provincia_nascita ? "({$alunno->provincia_nascita})" : '' }}</dd>
                @if ($gestione)
                    <dt class="col-5">Codice fiscale</dt><dd class="col-7 cf">{{ $alunno->codice_fiscale ?? '-' }}</dd>
                    <dt class="col-5">Matricola</dt><dd class="col-7">{{ $alunno->matricola ?? '-' }}</dd>
                    @if ($alunno->codice_sidi && auth()->user()->gestione())<dt class="col-5">Codice SIDI</dt><dd class="col-7">{{ $alunno->codice_sidi }}</dd>@endif
                    <dt class="col-5">Residenza</dt><dd class="col-7">{{ $alunno->indirizzo }} {{ $alunno->cap }} {{ $alunno->comune }} {{ $alunno->provincia }}</dd>
                    <dt class="col-5">Recapiti</dt><dd class="col-7">{{ $alunno->email }} {{ $alunno->cellulare }} {{ $alunno->telefono }}</dd>
                @endif
                <dt class="col-5">Ora di religione</dt><dd class="col-7">{{ etichetta('religione', $alunno->religione) }}</dd>
                <dt class="col-5">Uscita autonoma</dt><dd class="col-7">{{ $alunno->uscita_autonoma ? 'Autorizzata' : 'Non autorizzata' }}@if ($alunno->classe && \App\Services\RitiroAlunni::riguarda($alunno)) - <a href="{{ route('ritiro.index', ['classe' => $alunno->classe->id]) }}">chi può ritirarlo</a>@endif</dd>
                @if (auth()->user()->vedeMensa($alunno))<dt class="col-5">Mensa</dt><dd class="col-7"><a href="{{ route('mensa.alunno', $alunno) }}">Pasti e diete</a></dd>@endif
                <dt class="col-5">BES</dt><dd class="col-7">{{ $alunno->bes ? etichetta('bes', $alunno->bes) : 'Nessuna segnalazione' }}</dd>
                @if ($gestione && $alunno->note_riservate)<dt class="col-5">Note riservate</dt><dd class="col-7 testo-libero">{{ $alunno->note_riservate }}</dd>@endif
            </dl></x-scheda>
            @if ($gestione)
                <x-scheda titolo="Carriera">
                    <x-tabella :colonne="['Anno', 'Classe', 'Dal', 'Al']" vuoto="Nessuna iscrizione.">
                        @foreach ($alunno->iscrizioni->sortByDesc('dal') as $i)<tr><td>{{ $i->classe->annoScolastico->nome }}</td><td>{{ $i->classe->nome }} {{ $i->gruppo?->nome }}</td><td>@giorno($i->dal)</td><td>{{ $i->al ? $i->al->format('d/m/Y').' - '.$i->motivo_uscita : 'in corso' }}</td></tr>@endforeach
                    </x-tabella>
                    <form method="post" action="{{ route('alunni.iscrivi', $alunno) }}" class="row align-items-end">@csrf
                        <x-scelta nome="classe_id" etichetta="Iscrivi o trasferisci in" :opzioni="\App\Models\GruppoClasse::opzioni($classi, false)" col="col-md-5" />
                        <x-campo nome="dal" etichetta="Dal" tipo="date" col="col-md-4" /><div class="col-md-3 mb-4"><button class="btn btn-primary btn-sm">Salva</button></div>
                    </form>
                    @if ($alunno->iscrizioneCorrente && ! $alunno->iscrizioneCorrente->al)
                        <form method="post" action="{{ route('alunni.ritira', $alunno) }}" class="row align-items-end" data-conferma="Chiudere l'iscrizione dello studente?">@csrf
                            <x-campo nome="motivo_uscita" etichetta="Motivo (ritiro, trasferimento...)" col="col-md-5" required /><x-campo nome="al" etichetta="Ultimo giorno" tipo="date" col="col-md-4" required />
                            <div class="col-md-3 mb-4"><button class="btn btn-outline-danger btn-sm">Chiudi</button></div>
                        </form>
                    @endif
                </x-scheda>
            @endif
        </div>
        <div class="col-lg-6">
            @include('moduli.deroghe')
            @include('alunni.triennio')
            @include('alunni.estero')
            <x-scheda titolo="Genitori e tutori">
                <x-tabella :colonne="['Nominativo', 'Recapiti', '']" vuoto="Nessun genitore collegato.">
                    @foreach ($alunno->genitori as $g)
                        <tr><td>{{ $g->nominativo }}<br><small class="text-secondary">{{ etichetta('parentele', $g->pivot->parentela) }}</small></td><td>{{ $g->email }}<br>{{ $g->cellulare }} {{ $g->telefono }}</td>
                            <td>@if ($gestione)
                                @if ($g->user)<small class="text-secondary">{{ $g->user->username }}</small>@else<x-azione :url="route('utenti.crea', ['genitore', $g->id])">Crea utenza</x-azione>@endif
                                <x-azione :url="route('alunni.scollega', [$alunno, $g])" metodo="delete" conferma="Scollegare il genitore? Non vedrà più i dati dello studente." classe="btn btn-link btn-xs">Scollega</x-azione>
                            @endif</td></tr>
                    @endforeach
                </x-tabella>
                @if ($gestione)
                    <details><summary>Aggiungi un genitore</summary><form method="post" action="{{ route('alunni.genitore', $alunno) }}" class="pt-4">@csrf<div class="row">
                        <x-campo nome="cognome" etichetta="Cognome" required /><x-campo nome="nome" etichetta="Nome" required />
                        <x-campo nome="codice_fiscale" etichetta="Codice fiscale" maxlength="16" class="text-uppercase" autocomplete="off" required aiuto="Se è già in anagrafica (fratelli) viene riutilizzata la stessa scheda." /><x-scelta nome="parentela" etichetta="Parentela" :opzioni="config('registro.parentele')" />
                        <x-campo nome="cellulare" etichetta="Cellulare" tipo="tel" /><x-campo nome="telefono" etichetta="Telefono" tipo="tel" /><x-campo nome="email" etichetta="Email" tipo="email" />
                    </div><button class="btn btn-primary btn-sm">Collega</button></form></details>
                @endif
            </x-scheda>
            @if ($gestione)
                <x-scheda titolo="Utenza dello studente">
                    @if ($alunno->user) Nome utente <code>{{ $alunno->user->username }}</code> <x-azione :url="route('utenti.reimposta', $alunno->user)" :conferma="\App\Services\Credenziali::conferma($alunno->user)">Nuova password</x-azione>
                    @else <x-azione :url="route('utenti.crea', ['alunno', $alunno->id])">Crea utenza</x-azione> @endif
                </x-scheda>
            @endif
            @if (modulo('registro') && $u->vedeSostegno($alunno) && $alunno->cattedreSostegno()->exists())<p><a href="{{ route('sostegno.show', $alunno) }}">Registro di sostegno</a></p>@endif
            @include('documenti.fascicolo')
            @if ($u->vedeFsl($alunno) && ($fsl = app(\App\Services\ScuolaLavoro::class)->alunno($alunno)))
                <x-scheda titolo="Formazione scuola-lavoro (ex PCTO)">
                    <p><strong>{{ \App\Services\ScuolaLavoro::ore($fsl['minuti']) }}</strong> ore{{ $fsl['ore'] ? ' su '.$fsl['ore'] : '' }} @include('scuola-lavoro.stato', ['r' => $fsl])</p>@include('scuola-lavoro.barra', ['r' => $fsl])
                    <p class="mt-3 mb-0"><a href="{{ route('scuola-lavoro.alunno', $alunno) }}">Attività, percorsi e ore</a></p>
                </x-scheda>
            @endif
        </div>
    </div>
</x-layout>

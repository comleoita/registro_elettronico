<x-layout :titolo="$docente->nominativo" :percorso="['Docenti' => route('docenti.index')]">
    <x-slot:azioni><x-anagrafica :persona="$docente" classe="btn btn-outline-primary btn-sm" /> <a class="btn btn-outline-primary btn-sm" href="{{ route('certificati.create', ['docente' => $docente->id]) }}">Certificato</a> @if ($docente->user && modulo('protocollo'))<a class="btn btn-outline-primary btn-sm" href="{{ route('protocollo.fascicoli.personale', $docente->user) }}">Fascicolo personale</a>@endif <a class="btn btn-primary btn-sm" href="{{ route('docenti.edit', $docente) }}">Modifica</a><x-azione :url="route('docenti.destroy', $docente)" metodo="delete" conferma="Eliminare il docente?" classe="btn btn-outline-danger btn-sm">Elimina</x-azione></x-slot:azioni>
    <div class="row"><div class="col-lg-5">
        <x-scheda titolo="Scheda"><dl class="row mb-0">
            <dt class="col-5">Codice fiscale</dt><dd class="col-7 cf">{{ $docente->codice_fiscale ?? '-' }}</dd><dt class="col-5">Nascita</dt><dd class="col-7">@giorno($docente->data_nascita)</dd>
            <dt class="col-5">Recapiti</dt><dd class="col-7">{{ $docente->email }} {{ $docente->cellulare }} {{ $docente->telefono }}</dd><dt class="col-5">Classe di concorso</dt><dd class="col-7">{{ $docente->classeConcorso?->etichetta ?? '-' }}</dd>
            <dt class="col-5">Rapporto</dt><dd class="col-7">{{ $docente->tempo_determinato ? 'Tempo determinato' : 'Tempo indeterminato' }}</dd><dt class="col-5">Stato</dt><dd class="col-7">{{ $docente->inServizio() ? 'In servizio' : 'Non in servizio' }}</dd>
            @if ($docente->note)<dt class="col-5">Note</dt><dd class="col-7 testo-libero">{{ $docente->note }}</dd>@endif
        </dl></x-scheda>
        <x-scheda titolo="Utenza">
            @if ($docente->user) Nome utente <code>{{ $docente->user->username }}</code> ({{ $docente->user->ruolo->etichetta() }})
                <div class="mt-3 d-flex gap-2"><x-azione :url="route('utenti.reimposta', $docente->user)" :conferma="\App\Services\Credenziali::conferma($docente->user)">Nuova password</x-azione>
                @if (auth()->user()->dirigente())
                    @if ($docente->user->ruolo->value === 'docente')<x-azione :url="route('utenti.ruolo', $docente->user)" :dati="['ruolo' => 'vicedirigente']" conferma="Nominare vicedirigente?">Nomina vicedirigente</x-azione>
                    @else<x-azione :url="route('utenti.ruolo', $docente->user)" :dati="['ruolo' => 'docente']" conferma="Revocare l'incarico?">Revoca incarico</x-azione>@endif
                @endif</div>
            @else <x-azione :url="route('utenti.crea', ['docente', $docente->id])">Crea utenza</x-azione> @endif
        </x-scheda>
    </div><div class="col-lg-7">
        <x-scheda titolo="Cattedre">
            <x-tabella :colonne="['Classe', 'Materia', 'Cl. conc.', 'Ore', 'Supplente']" vuoto="Nessuna cattedra nell'anno in corso.">
                @foreach ($docente->cattedre as $c)<tr><td>{{ $c->classe->nome }}</td><td>{{ $c->materia->nome }}</td><td>{{ $c->classeConcorso?->codice }}</td><td>{{ $c->ore_settimanali }}</td><td>@foreach ($c->sostituzioni as $s){{ $s->supplente->nominativo }} (@giorno($s->dal) - @giorno($s->al))<br>@endforeach</td></tr>@endforeach
            </x-tabella>
            <p class="mb-0">Totale: <strong>{{ $docente->cattedre->sum('ore_settimanali') }}</strong> ore settimanali.</p>
        </x-scheda>
        <x-scheda titolo="Contratti a tempo determinato">
            <x-tabella :colonne="['Periodo', 'Tipo', 'Ore', 'Dettagli', '']" vuoto="Nessun contratto.">
                @foreach ($docente->contratti->sortByDesc('dal') as $c)
                    <tr><td>@giorno($c->dal)<br>@giorno($c->al)</td><td>{{ etichetta('tipi_contratto', $c->tipo) }}</td><td>{{ $c->ore_settimanali }}</td>
                        <td>{{ $c->classeConcorso?->codice }} {{ etichetta('graduatorie', $c->graduatoria) }} {{ $c->protocollo ? 'prot. '.$c->protocollo : '' }} {{ $c->docenteSostituito ? 'sostituisce '.$c->docenteSostituito->nominativo : '' }}</td>
                        <td><x-azione :url="route('docenti.eliminaContratto', [$docente, $c])" metodo="delete" conferma="Eliminare il contratto? Il docente potrebbe perdere l'accesso." classe="btn btn-link btn-xs">Elimina</x-azione></td></tr>
                @endforeach
            </x-tabella>
            <details @if ($errors->any()) open @endif><summary>Registra un contratto</summary><form method="post" action="{{ route('docenti.contratto', $docente) }}" class="pt-4">@csrf<div class="row">
                <x-scelta nome="tipo" etichetta="Tipo" :opzioni="config('registro.tipi_contratto')" col="col-12" />
                <x-campo nome="dal" etichetta="Dal" tipo="date" col="col-md-4" required /><x-campo nome="al" etichetta="Al" tipo="date" col="col-md-4" required /><x-campo nome="ore_settimanali" etichetta="Ore settimanali" tipo="number" min="1" max="25" valore="18" col="col-md-4" required />
                <x-scelta nome="classe_concorso_id" etichetta="Classe di concorso" :opzioni="$concorso->pluck('etichetta', 'id')" :valore="$docente->classe_concorso_id" vuoto="Non indicata" col="col-12" />
                <x-scelta nome="graduatoria" etichetta="Graduatoria di provenienza" :opzioni="config('registro.graduatorie')" vuoto="Non indicata" /><x-scelta nome="docente_sostituito_id" etichetta="Sostituisce" :opzioni="$altri->pluck('nominativo', 'id')" vuoto="Nessuno (posto vacante)" />
                <x-campo nome="protocollo" etichetta="Protocollo" /><x-campo nome="note" etichetta="Note" />
            </div><button class="btn btn-primary btn-sm">Registra</button></form></details>
        </x-scheda>
        <x-scheda titolo="Assenze"><x-tabella :colonne="['Dal', 'Al', 'Ore', 'Motivo']" vuoto="Nessuna assenza.">@foreach ($docente->assenze->sortByDesc('dal') as $a)<tr><td>@giorno($a->dal)</td><td>@giorno($a->al)</td><td>{{ $a->ore }}</td><td>{{ etichetta('motivi_assenza_docente', $a->motivo) }}</td></tr>@endforeach</x-tabella></x-scheda>
    </div></div>
</x-layout>

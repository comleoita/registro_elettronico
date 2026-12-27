<x-layout titolo="Nuovo certificato" :percorso="['Certificati' => route('certificati.index')]">
    <x-scheda titolo="Per chi è il certificato?">
        <form class="cerca-protocollo mb-3"><label class="visually-hidden" for="cerca-persona">Cognome, nome o codice fiscale</label><input type="search" class="form-control" id="cerca-persona" name="q" value="{{ $q }}" placeholder="Cognome, nome o codice fiscale" autofocus><button class="btn btn-primary btn-sm">Cerca</button></form>
        @if ($trovati)<ul class="da-fare righe-protocollo">
            @foreach ($trovati as $chi => $persone)@foreach ($persone as $p)
                <li><div><strong>{{ $p->nominativo }}</strong><small class="fiscale">{{ $chi === 'utente' ? $p->fiscale() : $p->codice_fiscale }}</small><small class="text-secondary">{{ ['alunno' => 'Studente', 'docente' => 'Docente', 'utente' => 'Segreteria'][$chi] }}@if ($chi === 'alunno'), {{ $p->classe ? "classe {$p->classe->nome}" : 'non iscritto quest\'anno' }}@endif @if ($chi !== 'utente' && $p->data_nascita), {{ $p->data_nascita->format('d/m/Y') }}@endif</small></div>
                    <span class="comandi"><a class="btn btn-primary btn-xs" href="{{ route('certificati.create', [$chi => $p->id]) }}">Scegli</a></span></li>
            @endforeach @endforeach
            @if (collect($trovati)->every->isEmpty())<li>Nessuna persona trovata.</li>@endif
        </ul>@endif
    </x-scheda>
    <p>Non è in anagrafica, per esempio un ex studente di molti anni fa? <a href="{{ route('certificati.create', ['esterno' => 1]) }}">Scrivi i dati a mano</a></p>
</x-layout>

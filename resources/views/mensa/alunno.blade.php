<x-layout :titolo="'Mensa di '.$alunno->nome.' '.$alunno->cognome" :percorso="['Mensa' => route('mensa.index')]">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('mensa.menu') }}">Menu della mensa</a> </x-slot:azioni>
    <div class="row"><div class="col-lg-6">
        <x-scheda titolo="Prossimi pasti">
            @if (! $iscrizione)<p>Non risulta iscritto alla mensa. Per iscriversi rivolgiti alla segreteria.</p>
            @elseif (! $prossimi)<p>Non ci sono altri pasti in programma.</p>
            @else
                @if ($agisce)<p class="small text-secondary">Per il giorno stesso si può disdire fino alle {{ $mensa->oraLimite() }}.</p>@endif
                <ul class="da-fare">
                    @foreach ($prossimi as $g)
                        @php($k = $g->format('Y-m-d'))
                        @php($no = in_array($k, $disdette))
                        <li class="mensa-riga"><span>{{ $g->translatedFormat('l j F') }} @if ($no)<span class="stato mensa-attesa">Disdetto</span>@endif</span>
                            @if ($agisce && ($gestisce || $mensa->aperto($g)))
                                @if ($no)<x-azione :url="route('mensa.riattiva', $alunno)" metodo="delete" :dati="['data' => $k]">Riattiva <span class="visually-hidden">il {{ $g->format('d/m') }}</span></x-azione>
                                @else<x-azione :url="route('mensa.disdici', $alunno)" :dati="['data' => $k]">Disdici <span class="visually-hidden">il {{ $g->format('d/m') }}</span></x-azione>@endif
                            @endif</li>
                    @endforeach
                </ul>
            @endif
        </x-scheda>
        <x-scheda titolo="Pasti consumati">
            <form class="row align-items-end"><x-campo nome="mese" etichetta="Mese" tipo="month" :valore="$mese->format('Y-m')" col="col-8" data-invia /><div class="col-4 mb-4"><button class="btn btn-outline-primary btn-sm">Vai</button></div></form>
            <p><strong>{{ $pasti->count() }}</strong> {{ $pasti->count() === 1 ? 'pasto' : 'pasti' }} in {{ $mese->translatedFormat('F Y') }}@if ($pasti->isNotEmpty()): {{ $pasti->map(fn ($p) => $p->data->format('j'))->join(', ') }}@endif.</p>
            <p class="small text-secondary mb-0">Qui si contano solo i pasti: nel registro non si paga nulla.</p>
        </x-scheda>
    </div><div class="col-lg-6">
        <x-scheda titolo="Diete speciali">
            <ul class="da-fare mb-3">
                @forelse ($diete as $d)
                    <li><strong>{{ $d->indicazione }}</strong> <span class="stato {{ $d->stato === 'approvata' ? 'mensa-ok' : 'mensa-attesa' }}">{{ \App\Models\Mensa\Dieta::STATI[$d->stato] }}</span>
                        @if ($leggeDiete)
                            <br><small class="text-secondary">{{ \App\Models\Mensa\Dieta::TIPI[$d->tipo] }}@if ($d->scadenza), certificato valido fino al {{ $d->scadenza->format('d/m/Y') }}@endif</small>
                            @if ($d->scaduta())<br><span class="stato mensa-no">Certificato scaduto: presentane uno nuovo</span>@endif
                            @if ($d->motivo)<br><small>{{ $d->motivo }}</small>@endif
                            @if ($d->risposta)<br><small>Risposta della scuola: {{ $d->risposta }}</small>@endif
                            @if ($d->percorso)<br><a href="{{ route('mensa.diete.certificato', $d) }}">Scarica il certificato</a>@endif
                        @endif
                        @if ($gestisce || ($agisce && $d->stato === 'richiesta'))<br><x-azione :url="route('mensa.diete.destroy', $d)" metodo="delete" conferma="Eliminare la richiesta e il certificato allegato?" classe="btn btn-link btn-xs ps-0">{{ $d->stato === 'richiesta' ? 'Ritira la richiesta' : 'Elimina' }}</x-azione>@endif
                    </li>
                @empty
                    <li>Nessuna dieta speciale.</li>
                @endforelse
            </ul>
            @if ($agisce)
                <form method="post" action="{{ route('mensa.diete.store', $alunno) }}" enctype="multipart/form-data">@csrf
                    <h3 class="h6 mt-4">Chiedi una dieta</h3>
                    <div class="row">
                        <x-scelta nome="tipo" etichetta="Motivo della richiesta" :opzioni="\App\Models\Mensa\Dieta::TIPI" vuoto="Scegli" col="col-12" required />
                        <x-campo nome="indicazione" etichetta="Che cosa serve" maxlength="200" col="col-12" aiuto="È la frase che leggono docenti e cucina, per esempio: senza glutine." required />
                        <x-area nome="motivo" etichetta="Note per chi gestisce la mensa (facoltative)" maxlength="1000" />
                        <div class="col-12"><div class="form-group"><label class="active" for="certificato">Certificato medico (PDF o immagine)</label><input type="file" name="certificato" id="certificato" class="form-control" accept=".pdf,.jpg,.jpeg,.png"><small class="form-text">Obbligatorio per i motivi di salute. Lo leggono solo chi gestisce la mensa e la famiglia.</small></div></div>
                    </div>
                    <button class="btn btn-primary btn-sm">Invia la richiesta</button>
                </form>
            @endif
        </x-scheda>
    </div></div>
</x-layout>

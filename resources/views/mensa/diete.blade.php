<x-layout titolo="Diete speciali" :percorso="['Mensa' => route('mensa.index')]">
    <form class="row align-items-end"><x-scelta nome="stato" etichetta="Mostra" :opzioni="\App\Models\Mensa\Dieta::STATI" :valore="$stato" vuoto="Da approvare e approvate" col="col-md-4" data-invia /><div class="col-md-2 mb-4"><button class="btn btn-outline-primary btn-sm">Filtra</button></div></form>
    <p class="text-secondary">Per aggiungere una dieta apri l'alunno da <a href="{{ route('mensa.iscritti') }}">Iscritti</a>.</p>
    <x-scheda>
        <x-tabella :colonne="['Alunno', 'Dieta', 'Stato', 'Azioni']" vuoto="Nessuna dieta da mostrare.">
            @foreach ($diete as $d)
                <tr><td><a href="{{ route('mensa.alunno', $d->alunno) }}">{{ $d->alunno->nominativo }}</a><br><small class="text-secondary">{{ $d->alunno->iscrizioneCorrente?->classe?->nome }}</small></td>
                    <td><strong>{{ $d->indicazione }}</strong><br><small class="text-secondary">{{ \App\Models\Mensa\Dieta::TIPI[$d->tipo] }}</small>@if ($d->motivo)<br><small>{{ $d->motivo }}</small>@endif @if ($d->percorso)<br><a href="{{ route('mensa.diete.certificato', $d) }}">Certificato<span class="visually-hidden"> di {{ $d->alunno->nominativo }}</span></a>@endif</td>
                    <td><span class="stato {{ $d->stato === 'approvata' ? 'mensa-ok' : 'mensa-attesa' }}">{{ \App\Models\Mensa\Dieta::STATI[$d->stato] }}</span>@if ($d->scadenza)<br><small>fino al {{ $d->scadenza->format('d/m/Y') }}</small>@endif @if ($d->scaduta())<br><span class="stato mensa-no">Scaduta: resta attiva, chiedi il nuovo certificato</span>@endif</td>
                    <td>
                        @if (in_array($d->stato, ['richiesta', 'approvata']))
                            <button type="button" class="btn btn-outline-primary btn-xs" data-modale="#decidi" data-dati="{{ json_encode(['azione' => route('mensa.diete.decidi', $d), 'titolo' => $d->alunno->nominativo, 'campi' => ['indicazione' => $d->indicazione, 'scadenza' => $d->scadenza?->format('Y-m-d'), 'esito' => 'approvata']]) }}">{{ $d->stato === 'richiesta' ? 'Decidi' : 'Modifica' }}</button>
                        @endif
                        @if ($d->stato === 'approvata')<x-azione :url="route('mensa.diete.chiudi', $d)" conferma="Concludere la dieta? La cucina non la riceverà più." classe="btn btn-link btn-xs">Concludi</x-azione>@endif
                    </td></tr>
            @endforeach
        </x-tabella>
        {{ $diete->links() }}
    </x-scheda>
    <x-modale id="decidi" titolo="Dieta" :azione="route('mensa.diete.index')" metodo="put">
        <x-scelta nome="esito" etichetta="Decisione" :opzioni="['approvata' => 'Approva', 'respinta' => 'Non accogliere']" valore="approvata" col="col-12" />
        <x-campo nome="indicazione" etichetta="Indicazione per docenti e cucina" maxlength="200" col="col-12" aiuto="Solo ciò che serve in pratica, senza il motivo." required />
        <x-campo nome="scadenza" etichetta="Certificato valido fino al" tipo="date" col="col-12" aiuto="Obbligatorio per le diete per motivi di salute." />
        <x-area nome="risposta" etichetta="Risposta alla famiglia" maxlength="500" />
    </x-modale>
</x-layout>

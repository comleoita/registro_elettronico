@use('App\Models\Autorizzazione')
@php
    $risposte = $a->risposte->groupBy('alunno_id');
    $conta = $esiti->only($classi->flatMap(fn ($g) => $g['alunni']->pluck('id')))->countBy();
@endphp
<x-layout :titolo="$a->titolo" :percorso="['Gite e autorizzazioni' => route('moduli.autorizzazioni.index')]">
    <x-slot:azioni>
        @if ($approva)<x-azione :url="route('moduli.autorizzazioni.decidi', $a)" :dati="['esito' => 'approva']" conferma="Approvare? Gli accompagnatori risulteranno assenti nelle altre classi e l'organizzatore potrà raccogliere le adesioni." classe="btn btn-primary btn-sm">Approva</x-azione><button type="button" class="btn btn-outline-danger btn-sm" data-modale="#modale-respingi">Non approvare</button>@endif
        @if ($gestisce && ! $a->pubblicata_il && ! $a->annullata_il)<a class="btn btn-outline-primary btn-sm" href="{{ route('moduli.autorizzazioni.edit', $a) }}">Modifica</a>
            @if ($a->approvata_il || $diretta)<x-azione :url="route('moduli.autorizzazioni.pubblica', $a)" conferma="Avviare la raccolta delle adesioni? Le famiglie potranno rispondere e il testo non si potrà più cambiare." classe="btn btn-primary btn-sm">Avvia la raccolta delle adesioni</x-azione>
            @elseif (! $a->inviata_il)<x-azione :url="route('moduli.autorizzazioni.invia', $a)" classe="btn btn-primary btn-sm">Chiedi l'approvazione</x-azione>@endif
            @if (! $a->inviata_il)<x-azione :url="route('moduli.autorizzazioni.destroy', $a)" metodo="delete" conferma="Eliminare la bozza?" classe="btn btn-outline-danger btn-sm">Elimina</x-azione>@else<x-azione :url="route('moduli.autorizzazioni.annulla', $a)" conferma="Annullare l'iniziativa?" classe="btn btn-outline-danger btn-sm">Annulla l'iniziativa</x-azione>@endif
        @endif
        @if ($a->pubblicata_il)<x-esporta rotta="moduli.autorizzazioni.esporta" :parametri="['autorizzazione' => $a->id]" />@endif
        @if ($gestisce && $modificabile)<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-organizza">Termine e accompagnatori</button>@endif
        @if ($gestisce && $a->aperta())<x-azione :url="route('moduli.autorizzazioni.promemoria', $a)" conferma="Inviare un promemoria solo a chi non ha risposto?" classe="btn btn-outline-primary btn-sm">Promemoria a chi manca</x-azione>@endif
        @if ($gestisce && $a->pubblicata_il)<x-azione :url="route('moduli.autorizzazioni.duplica', $a)" classe="btn btn-outline-primary btn-sm">Duplica</x-azione>@endif
        @if ($gestisce && $modificabile)<x-azione :url="route('moduli.autorizzazioni.annulla', $a)" conferma="Annullare l'iniziativa? Le famiglie saranno avvisate." classe="btn btn-outline-danger btn-sm">Annulla l'iniziativa</x-azione>@endif
    </x-slot:azioni>
    <p class="text-secondary">{{ Autorizzazione::TIPI[$a->tipo] }}, {{ $a->periodo }}, {{ $a->orario }}. Risposte entro il @giorno($a->scadenza). Creata da {{ $a->autore->nominativo }}. <span class="stato">{{ $a->stato }}</span></p>
    @if (! $a->annullata_il)<ol class="passi-uscita">
        <li class="fatto">Proposta</li>
        <li @class(['fatto' => $a->approvata_il, 'ora' => ! $a->approvata_il])>{{ $a->approvata_il ? 'Approvata'.($a->approvatore ? ' da '.$a->approvatore->nominativo : '') : ($livello === 'nessuna' ? 'Approvazione non richiesta' : 'Approvazione: '.mb_strtolower(\App\Services\ApprovazioneUscite::LIVELLI[$livello])) }}</li>
        <li @class(['fatto' => $a->pubblicata_il && ! $a->aperta(), 'ora' => $a->approvata_il && (! $a->pubblicata_il || $a->aperta())])>Adesioni delle famiglie</li>
        <li @class(['fatto' => $a->pubblicata_il && $a->al < today()])>Svolgimento</li></ol>@endif
    @if ($a->motivo_rifiuto && ! $a->approvata_il && ! $a->inviata_il)<div class="alert alert-warning"><strong>Non approvata{{ $a->approvatore ? ' da '.$a->approvatore->nominativo : '' }}.</strong> {{ $a->motivo_rifiuto }}<br>Correggi e chiedi di nuovo l'approvazione.</div>@endif
    @if ($a->inviata_il)<x-protocollo :di="$a" :tipi="$a->pubblicata_il ? ['autorizzazione'] : []" />@endif
    @if ($a->pubblicata_il)<div class="numeri">@foreach (Autorizzazione::ESITI as $k => $n)<div><strong @class(['insufficiente' => $k === 'contrasto' && ($conta[$k] ?? 0)])>{{ $conta[$k] ?? 0 }}</strong>{{ $n }}</div>@endforeach</div>@endif
    @if ($conta['contrasto'] ?? 0)<div class="alert alert-warning">Quando un genitore autorizza e l'altro nega, lo studente non risulta autorizzato finché i genitori non si accordano. Registra una risposta su carta solo se è firmata da entrambi: sostituisce le precedenti.</div>@endif
    <details class="scheda pannello" @if (! $a->pubblicata_il) open @endif><summary class="h5 mb-0">Testo per le famiglie</summary><div class="pt-4"><div class="testo-formattato">{!! $a->testoPer() !!}</div>
        @if ($a->allegati->isNotEmpty())<h3 class="h6 mt-4">Allegati</h3><ul class="mb-0">@foreach ($a->allegati as $f)<li><a href="{{ route('allegati.scarica', $f) }}">{{ $f->nome }}</a>@if ($gestisce && ! $a->pubblicata_il) <x-azione :url="route('moduli.autorizzazioni.allegati.elimina', [$a, $f->id])" metodo="delete" conferma="Eliminare l'allegato?" classe="btn btn-link btn-xs">Elimina</x-azione>@endif</li>@endforeach</ul>@endif</div></details>
    @if ($classi->count() > 6 && ! $scelta)
        <x-scheda titolo="Classi"><x-tabella :colonne="['Classe', 'Autorizzati', 'Non autorizzati', 'In disaccordo', 'Senza risposta']">
            @foreach ($classi as $g)
                @php($sue = $esiti->only($g['alunni']->pluck('id'))->countBy())
                <tr><td><a href="{{ route('moduli.autorizzazioni.show', [$a, 'classe' => $g['classe']->id]) }}">{{ $g['classe']->nome }}</a></td><td>{{ $sue['autorizzato'] ?? 0 }} su {{ $g['alunni']->count() }}</td><td>{{ $sue['negato'] ?? 0 }}</td><td @class(['insufficiente' => $sue['contrasto'] ?? 0])>{{ $sue['contrasto'] ?? 0 }}</td><td>{{ $sue['manca'] ?? 0 }}</td></tr>
            @endforeach
        </x-tabella></x-scheda>
    @elseif ($scelta && $classi->count() > 1)<p><a href="{{ route('moduli.autorizzazioni.show', $a) }}">Mostra tutte le classi</a></p>@endif
    @foreach ($scelta ? [$scelta] : ($classi->count() > 6 ? [] : $classi) as $g)
        @php($sue = $esiti->only($g['alunni']->pluck('id'))->countBy())
        <x-scheda :titolo="$g['classe']->nome_completo"><p class="text-secondary">{{ $sue['autorizzato'] ?? 0 }} su {{ $g['alunni']->count() }} autorizzati{{ ($sue['manca'] ?? 0) ? ', '.$sue['manca'].' senza risposta' : '' }}</p>
            <x-tabella :colonne="$tutti ? ['Studente', 'Esito', 'Risposte', ''] : ['Studente', 'Esito']">
                @foreach ($g['alunni'] as $s)<tr><td>{{ $s->nominativo }}</td><td><span class="stato esito-{{ $esiti[$s->id] }}">{{ Autorizzazione::ESITI[$esiti[$s->id]] }}</span></td>
                    @if ($tutti)<td>@foreach ($risposte[$s->id] ?? [] as $r)<small class="d-block">{{ $r->esito ? 'Sì' : 'No' }}, {{ $r->come === 'carta' ? 'su carta' : $r->user?->nominativo }}, {{ $r->created_at->format('d/m/Y H:i') }}{{ $r->nota ? '. '.$r->nota : '' }}</small>@endforeach</td>
                    <td>@if ($gestisce && $modificabile)<button type="button" class="btn btn-link btn-xs" data-modale="#modale-carta" data-dati="{{ json_encode(['titolo' => 'Modulo su carta: '.$s->nominativo, 'campi' => ['alunno_id' => $s->id, 'esito' => '1', 'nota' => '']]) }}">Su carta</button>@endif @if ($a->pubblicata_il)<a class="small" href="{{ route('moduli.autorizzazioni.pdf', [$a, $s]) }}">PDF</a>@endif</td>@endif</tr>@endforeach
            </x-tabella></x-scheda>
    @endforeach
    @if ($approva)<x-modale id="modale-respingi" titolo="Non approvare" :azione="route('moduli.autorizzazioni.decidi', $a)" salva="Non approvare"><input type="hidden" name="esito" value="respingi"><x-area nome="motivo_rifiuto" etichetta="Motivo" righe="4" required /></x-modale>@endif
    @if ($gestisce && $modificabile)
        <x-modale id="modale-organizza" titolo="Termine, accompagnatori e nuovi iscritti" :azione="route('moduli.autorizzazioni.organizza', $a)" larga>
            <x-campo nome="scadenza" etichetta="Rispondere entro" tipo="date" :valore="$a->scadenza" col="col-md-4" required /><x-campo nome="altri_accompagnatori" etichetta="Altri accompagnatori" :valore="$a->altri_accompagnatori" maxlength="300" col="col-md-8" />
            <x-scelta nome="accompagnatori[]" etichetta="Accompagnatori" :opzioni="\App\Models\Docente::where('attivo', true)->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($d) => [$d->id => $d->nominativo])" :valore="$a->accompagnatori->pluck('id')->all()" multiple size="7" />
            <x-spunta nome="nuovi_iscritti" etichetta="Aggiungi chi è entrato nelle classi dopo la pubblicazione" />
        </x-modale>
        <x-modale id="modale-carta" titolo="Modulo su carta" :azione="route('moduli.autorizzazioni.carta', $a)" salva="Registra">
            <input type="hidden" name="alunno_id" value="{{ old('alunno_id') }}">
            <x-scelta nome="esito" etichetta="Risposta firmata" :opzioni="['1' => 'Autorizza', '0' => 'Non autorizza']" col="col-12" />
            <x-campo nome="nota" etichetta="Nota per gli accompagnatori (facoltativa)" maxlength="500" col="col-12" />
        </x-modale>
    @endif
</x-layout>

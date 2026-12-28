<x-layout :titolo="$circolare->titolo" :percorso="['Circolari' => route('circolari.index')]">
    <x-slot:azioni>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('circolari.pdf', $circolare) }}">Scarica PDF</a>
        @if ($puoAlSito)<x-azione :url="route('circolari.sito', $circolare)" :conferma="$circolare->alSito() ? 'Togliere la circolare dal sito?' : 'Sul sito la leggerà chiunque, con gli allegati. Continuare?'" classe="btn btn-outline-primary btn-sm">{{ $circolare->alSito() ? 'Togli dal sito' : 'Metti sul sito' }}</x-azione>@endif
        @if ($gestibile && $firmata)<x-azione :url="route('circolari.pubblica', $circolare)" classe="btn btn-primary btn-sm">Pubblica</x-azione>
        @elseif ($gestibile && $circolare->inFirma())<x-azione :url="route('circolari.ritira', $circolare)" conferma="Togliere la circolare dalla coda? Torna una bozza e il suo protocollo viene annullato." classe="btn btn-outline-primary btn-sm">Togli dalla coda</x-azione>
        @elseif ($gestibile && ! $circolare->pubblicata_il)<a class="btn btn-outline-primary btn-sm" href="{{ route('circolari.edit', $circolare) }}">Modifica</a><x-azione :url="route('circolari.pubblica', $circolare)" :conferma="$daFirmare ? 'La circolare riceve numero e protocollo e va in coda per la firma del dirigente: si pubblica da sola appena è firmata. Continuare?' : 'Pubblicare? Il testo non sarà più modificabile.'" classe="btn btn-primary btn-sm">Pubblica</x-azione><x-azione :url="route('circolari.destroy', $circolare)" metodo="delete" conferma="Eliminare la bozza?" classe="btn btn-outline-danger btn-sm">Elimina</x-azione>@endif
        @if ($gestibile && $circolare->pubblicata_il)<button type="button" class="btn btn-outline-danger btn-sm" data-modale="#elimina-circolare">Elimina</button> @endif
    </x-slot:azioni>
    @if ($circolare->pubblicata_il && $circolare->alSito())<p><a class="chip chip-simple chip-primary" href="{{ route('sito.circolare', $circolare) }}"><span class="chip-label">Sul sito della scuola</span></a></p>@endif
    @if ($circolare->inFirma())<div class="alert alert-warning">{{ $firmata ? 'Firmata ma non ancora pubblicata: premi "Pubblica".' : 'In coda per la firma del dirigente dal '.$circolare->firma_richiesta_il->format('d/m/Y H:i').'. Si pubblica da sola appena è firmata.' }}@if (! $firmata && auth()->user()->dirigente()) <a href="{{ route('firma-tessera.elenco') }}">Vai a firmare</a>@endif</div>
    @elseif (! $circolare->pubblicata_il && $circolare->firma_rifiutata)<div class="alert alert-warning">Tornata in bozza. {{ $circolare->firma_rifiutata }}</div>@endif
    <p class="text-secondary">{{ $circolare->protocollo }}@if ($circolare->pubblicata_il) del @giorno($circolare->pubblicata_il)@endif{{ $circolare->categoria ? ' - '.$circolare->categoria : '' }}. Autore: {{ $circolare->autore->nominativo }}.</p>
    @if ($circolare->pubblicata_il || $circolare->inFirma())<x-protocollo :di="$circolare" :tipi="[$circolare->tipo === 'circolare' ? 'circolare' : 'comunicazione']" />@endif
    @if ($mia && $circolare->pubblicata_il && ($circolare->richiede_conferma || $circolare->richiede_adesione))
        <x-scheda titolo="La tua risposta">
            @if ($mia->confermata_il)<p>Risposta registrata il {{ \Illuminate\Support\Carbon::parse($mia->confermata_il)->format('d/m/Y H:i') }}@if ($circolare->richiede_adesione): <strong>{{ $mia->adesione ? 'aderisco' : 'non aderisco' }}</strong>@endif.</p>@endif
            @if ($circolare->richiede_adesione)<x-azione :url="route('circolari.rispondi', $circolare)" :dati="['adesione' => 1]" classe="btn btn-primary btn-sm">Aderisco</x-azione> <x-azione :url="route('circolari.rispondi', $circolare)" :dati="['adesione' => 0]" classe="btn btn-outline-primary btn-sm">Non aderisco</x-azione>
            @elseif (! $mia->confermata_il)<x-azione :url="route('circolari.rispondi', $circolare)" classe="btn btn-primary btn-sm">Confermo la lettura</x-azione>@endif
        </x-scheda>
    @endif
    <x-scheda><div class="testo-formattato">{!! $circolare->testo !!}</div>
        @if ($circolare->allegati->isNotEmpty())<h2 class="h6 mt-4">Allegati</h2><ul class="mb-0">@foreach ($circolare->allegati as $f)<li><a href="{{ route('allegati.scarica', $f) }}">{{ $f->nome }}</a> ({{ (int) ceil($f->dimensione / 1024) }} KB)</li>@endforeach</ul>@endif
    </x-scheda>
    @if ($gestibile)
        <x-scheda titolo="Destinatari"><p>{{ $circolare->regole->pluck('etichetta')->join('; ') }}</p>
            @if ($circolare->pubblicata_il)
                <div class="d-flex flex-wrap gap-2 align-items-center mb-3"><span><strong>{{ $lette }}</strong> letture su {{ $destinatari->total() }}</span><x-esporta rotta="circolari.esporta" :parametri="['circolare' => $circolare->id]" /><x-azione :url="route('circolari.aggiorna', $circolare)" title="Aggiunge chi è entrato nei gruppi dopo la pubblicazione">Aggiorna destinatari</x-azione></div>
                <x-tabella :colonne="['Nominativo', 'Ruolo', 'Letta il', 'Risposta']">@foreach ($destinatari as $d)<tr><td>{{ $d->nominativo }}</td><td>{{ $d->ruolo->etichetta() }}</td><td>{{ $d->pivot->letta_il ? \Illuminate\Support\Carbon::parse($d->pivot->letta_il)->format('d/m/Y H:i') : '-' }}</td><td>{{ $d->pivot->confermata_il ? ($d->pivot->adesione === null ? 'Confermata' : ($d->pivot->adesione ? 'Aderisce' : 'Non aderisce')) : '-' }}</td></tr>@endforeach</x-tabella>{{ $destinatari->links('pagine') }}
            @endif
        </x-scheda>
    @endif
    @if ($gestibile && $circolare->pubblicata_il)
        <x-modale id="elimina-circolare" :titolo="'Elimina '.$circolare->protocollo" :azione="route('circolari.destroy', $circolare)" metodo="delete" salva="Elimina">
            <p class="col-12">Nessuno potrà più leggerla, nemmeno sul sito, e il numero {{ $circolare->numero }} andrà alla prossima. Nel protocollo la registrazione resta, annullata e con questo motivo.</p>
            <x-campo nome="motivo" etichetta="Motivo" col="col-12" maxlength="250" required />
            <x-spunta nome="avvisa" etichetta="Avvisa i destinatari" :valore="true" col="col-12" />
        </x-modale>
    @endif
</x-layout>

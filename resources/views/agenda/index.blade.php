@php
    $u = auth()->user();
    $scrive = $u->insegnante() || $u->dirigenza();
    $tipi = $cattedre->isEmpty() ? ['comunicazione' => 'Comunicazione'] : config('registro.tipi_evento');
@endphp
<x-layout titolo="Agenda">
    @if ($scrive)
        <x-slot:azioni><button type="button" class="btn btn-primary btn-sm" data-modale="#modale-evento">Nuovo evento</button></x-slot:azioni>
        <x-modale id="modale-evento" titolo="Nuovo evento" :azione="route('agenda.store')" salva="Inserisci" larga>
            <x-scelta nome="tipo" etichetta="Tipo" :opzioni="$tipi" col="col-md-4" data-tipo-evento /><x-campo nome="data" etichetta="Data" tipo="date" :valore="\App\Models\Chiusura::prossimaLezione()" col="col-md-4" required /><x-campo nome="ora" etichetta="Ora di lezione" tipo="number" min="1" max="10" col="col-md-4" />
            <div class="col-md-6" data-per="cattedra"><div class="row"><x-scelta nome="cattedra_id" etichetta="Classe e materia" :opzioni="$cattedre->mapWithKeys(fn ($c) => [$c->id => $c->classe->nome.' - '.$c->materia_gruppo])" col="col-12" aiuto="Compiti e verifiche solo per le materie della tua cattedra." /></div></div>
            <div class="col-md-6" data-per="classi"><div class="row"><x-scelta nome="classi[]" etichetta="Classi" :opzioni="\App\Models\GruppoClasse::opzioni($classi)" :valore="$classe?->id" multiple size="6" col="col-12" aiuto="Puoi scegliere qualsiasi classe, anche più di una." /></div></div>
            <x-campo nome="titolo" etichetta="Titolo" required /><x-area nome="descrizione" etichetta="Descrizione" righe="5" data-editor="breve" />
        </x-modale>
        <p>Clicca su un giorno del calendario per inserire un evento.</p>
    @endif
    <form class="row mt-4"><input type="hidden" name="mese" value="{{ $mese->format('Y-m') }}"><x-scelta nome="classe" etichetta="Classe" :opzioni="$classi->mapWithKeys(fn ($c) => [$c->id => $c->nome])" :valore="request('classe')" :vuoto="$u->insegnante() ? 'Le mie classi' : 'Tutte'" col="col-md-4" data-invia /><x-scelta nome="tipo" etichetta="Tipo" :opzioni="config('registro.tipi_evento')" :valore="request('tipo')" vuoto="Tutti" col="col-md-4" data-invia /></form>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <a class="btn btn-outline-primary btn-xs" href="{{ request()->fullUrlWithQuery(['mese' => $mese->copy()->subMonth()->format('Y-m')]) }}">Mese precedente</a>
        <h2 class="h4 mb-0">{{ ucfirst($mese->translatedFormat('F Y')) }}</h2>
        <a class="btn btn-outline-primary btn-xs" href="{{ request()->fullUrlWithQuery(['mese' => $mese->copy()->addMonth()->format('Y-m')]) }}">Mese successivo</a>
    </div>
    <div class="table-responsive"><table class="table calendario"><thead><tr>@foreach (config('registro.giorni') as $n)<th scope="col">{{ $n }}</th>@endforeach</tr></thead><tbody>
        @for ($s = $da->copy(); $s <= $a; $s->addWeek())<tr>
            @for ($i = 0; $i < 6; $i++)
                @php($d = $s->copy()->addDays($i))
                @php($ch = $chiusure->first(fn ($c) => $c->dal <= $d && $c->al >= $d))
                @php($inserisce = $scrive && anno_corrente() && $d >= anno_corrente()->inizio && $d <= anno_corrente()->fine)
                <td @class(['fuori' => $d->month !== $mese->month || $ch, 'oggi' => $d->isToday(), 'inserisce' => $inserisce]) @if ($inserisce) data-giorno @endif><strong>{{ $d->day }}</strong>@if ($inserisce)<button type="button" class="aggiungi" data-modale="#modale-evento" data-dati="{{ json_encode(['campi' => ['data' => $d->format('Y-m-d')]]) }}" aria-label="Nuovo evento il {{ $d->translatedFormat('j F') }}">+</button>@endif @if ($ch) <small>{{ $ch->descrizione }}</small>@endif
                    @foreach ($eventi[$d->format('Y-m-d')] ?? [] as $e)
                        @php($puo = (! $e->elemento_id || ! modulo('corsi')) && ($e->autore_id === $u->id || $u->dirigenza()))
                        <details class="evento evento-{{ $e->colore }}"><summary><strong>{{ $e->classe->nome }}{{ $e->gruppo && ! $e->materia ? ' '.$e->gruppo->nome : '' }}</strong> {{ $e->titolo }}</summary>{{ etichetta('tipi_evento', $e->tipo) }}{{ $e->materia ? ' di '.$e->materia_gruppo : '' }}{{ $e->ora ? ", {$e->ora}ª ora" : '' }}<div class="testo-formattato">{!! $e->descrizione !!}</div>{{ $e->autore->nominativo }}@if ($puo)<br><a href="{{ route('agenda.edit', $e) }}">Modifica</a>@endif @if ($e->elemento?->vede($u))<br><a href="{{ route('corsi.elementi.show', $e->elemento) }}">Apri nella classe virtuale</a>@endif</details>
                    @endforeach</td>
            @endfor
        </tr>@endfor
    </tbody></table></div>
</x-layout>

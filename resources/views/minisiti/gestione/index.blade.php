<x-layout titolo="Minisiti" :percorso="$web ? ['Sito web' => route('gestione-sito.index')] : []">
    @if ($web)<x-slot:azioni><button class="btn btn-primary btn-sm" type="button" data-modale="#nuovo-minisito">Nuovo minisito</button></x-slot:azioni> @endif
    @if ($web)<p>Un minisito raccoglie le pagine di un'attività, per esempio Erasmus, eTwinning o la biblioteca. Si può affidare a docenti, personale e studenti. L'elenco di quelli in linea è in <a href="{{ route('sito.minisiti') }}">/minisiti</a>: puoi aggiungerlo al menu del sito.</p>@endif
    <x-tabella :colonne="['Nome', 'Indirizzo', 'Stato', '']" vuoto="Nessun minisito.">
        @foreach ($minisiti as $m)<tr>
            <td><a href="{{ route('gestione-minisiti.show', $m) }}"><strong>{{ $m->nome }}</strong></a>@if ($web)<br><span class="small text-secondary">{{ $m->persone_count === 1 ? '1 persona' : $m->persone_count.' persone' }}</span>@endif</td>
            <td>/minisiti/{{ $m->slug }}@if ($m->dominio)<br>{{ $m->dominio }}@endif</td>
            <td>{{ $m->sospeso ? 'Sospeso' : ($m->stato === 'pubblicato' ? 'In linea' : 'Bozza') }}@if ($m->attesa)<br><span class="badge bg-warning">{{ $m->attesa }} da approvare</span>@endif</td>
            <td class="text-end"><a class="btn btn-outline-primary btn-xs" href="{{ route('minisito', $m->slug) }}">Apri</a></td>
        </tr>@endforeach
    </x-tabella>
    @if ($eliminati->isNotEmpty())<details class="scheda pannello"><summary>Minisiti eliminati ({{ $eliminati->count() }})</summary><ul class="da-fare mt-3">@foreach ($eliminati as $m)<li class="d-flex justify-content-between gap-3"><span>{{ $m->nome }}</span><x-azione :url="route('gestione-minisiti.ripristina', $m)">Ripristina</x-azione></li>@endforeach</ul></details>@endif
    @if ($web)<x-modale id="nuovo-minisito" titolo="Nuovo minisito" :azione="route('gestione-minisiti.crea')" salva="Crea"><x-campo nome="nome" etichetta="Nome" col="col-12" maxlength="120" required /><x-scelta nome="tema" etichetta="Tema" :opzioni="\App\Models\Sito\Minisito::TEMI" valore="standard" col="col-12" aiuto="Giornalino: prima pagina, rubriche e articoli firmati. Si può cambiare in Aspetto." /><x-area nome="descrizione" etichetta="Descrizione breve" righe="2" maxlength="400" /></x-modale>@endif
</x-layout>

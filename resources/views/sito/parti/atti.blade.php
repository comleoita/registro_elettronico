{{-- Ricerca ed elenco degli atti: stessa disposizione per Albo online e Amministrazione trasparente. --}}
<form class="atti-cerca" role="search" method="get" action="{{ $azione }}">
    @if ($storico)<input type="hidden" name="storico" value="1">@endif
    <x-sito.icona nome="search" /><label class="visually-hidden" for="q">Cerca per oggetto o numero</label>
    <input type="search" id="q" name="q" value="{{ $q }}" placeholder="Cerca per oggetto o numero">
    @isset($tipologie)<label class="visually-hidden" for="tipologia">Tipologia</label><select id="tipologia" name="tipologia"><option value="">Tutte le tipologie</option>@foreach ($tipologie as $t)<option @selected($voce === $t)>{{ $t }}</option>@endforeach</select>@endisset
    <button class="btn btn-primary btn-sm">Cerca</button>
</form>
<h2 @class(["h4", "visually-hidden" => isset($tipologie)])>Documenti</h2>
@if ($atti->isEmpty())<p>{{ $q !== '' ? 'Nessun documento corrisponde alla ricerca.' : ($storico ? 'Nessun documento scaduto.' : 'Nessun documento in pubblicazione.') }}</p>@else
<ul class="atti">
    @foreach ($atti as $a)
        @php($file = $a->file())
        <li @class(['annullato' => $a->annullata_il])>
            <div class="atti-segno">@if ($a->numero)<strong>{{ $a->numero }}</strong><small>{{ $a->anno }}</small>@endif<x-sito.icona nome="file" /></div>
            <div class="atti-testo">
                <p class="atti-protocollo">Protocollo {{ $a->registrazione->progressivo }}/{{ $a->registrazione->anno }} del {{ $a->registrazione->registrata_il->format('d/m/Y') }}</p>
                <h3>{{ $a->titolo }}</h3>
                @if ($a->annullata_il)<p class="text-danger mb-1"><strong>Annullato</strong> il {{ $a->annullata_il->format('d/m/Y') }}: {{ $a->motivo }}</p>@endif
                <p>Pubblicato il: {{ $a->dal->format('d/m/Y') }}, fino al {{ $a->al->format('d/m/Y') }}</p><p>Tipologia: {{ $a->voce }}</p>
                @if ($file->count() > 1)<ul class="atti-file">@foreach ($file as $f)<li><span>{{ $f->nome }} <small>({{ $f->peso }})</small></span>@include('sito.parti.atto-file')</li>@endforeach</ul>@endif
            </div>
            @if ($file->count() === 1)@include('sito.parti.atto-file', ['f' => $file[0]])@endif
        </li>
    @endforeach
</ul>{{ $atti->links('pagine') }}@endif

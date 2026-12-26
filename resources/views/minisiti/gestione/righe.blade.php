{{-- Righe "nome, che cosa apre": menu, pulsanti e colonne del piè di pagina (vedi minisiti-gestione.js). --}}
@php
    $chiave = str_replace(['[', ']'], ['.', ''], $nome);
    $righe = array_values((array) old($chiave, $righe)) ?: [[]];
@endphp
<div class="righe-minisito" data-righe="{{ $massimo }}">
    <ol>
        @foreach ([...$righe, null] as $n => $r)
            @php($i = $r === null ? '__N__' : $n)
            @if ($r === null)</ol><template>@endif
            <li class="riga-minisito">
                <input class="form-control" name="{{ $nome }}[{{ $i }}][nome]" value="{{ $r['nome'] ?? '' }}" maxlength="60" placeholder="Nome" aria-label="Nome">
                <select class="form-select" name="{{ $nome }}[{{ $i }}][apre]" aria-label="Che cosa apre">@foreach ($destinazioni as $k => $d)<option value="{{ $k }}" @selected(($r['apre'] ?? 'home') === $k)>{{ $d }}</option>@endforeach</select>
                <input class="form-control" name="{{ $nome }}[{{ $i }}][url]" value="{{ $r['url'] ?? '' }}" maxlength="500" placeholder="https://" aria-label="Indirizzo">
                @if (! empty($sottovoci))<label class="sotto"><input type="checkbox" name="{{ $nome }}[{{ $i }}][sotto]" value="1" @checked(! empty($r['sotto']))> Sottovoce</label>@endif
                <span class="comandi"><button type="button" class="btn btn-outline-primary btn-xs" data-su aria-label="Sposta su">↑</button><button type="button" class="btn btn-outline-primary btn-xs" data-giu aria-label="Sposta giù">↓</button><button type="button" class="btn btn-outline-danger btn-xs" data-via>Togli</button></span>
            </li>
            @if ($r === null)</template>@endif
        @endforeach
    <button type="button" class="btn btn-outline-primary btn-xs" data-nuova>Aggiungi</button>
</div>

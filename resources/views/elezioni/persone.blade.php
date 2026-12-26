{{-- Ricerca e scelta di persone: "nome" del campo, "massimo" di scelte, "ruoli" se a ognuna va dato un ruolo. --}}
@php($ruoli ??= null)
<div class="scelta-persone" data-persone="{{ $url }}" data-nome="{{ $nome }}" data-massimo="{{ $massimo }}" @if ($ruoli) data-ruoli="{{ json_encode($ruoli) }}" @endif>
    <div class="form-group mb-2"><label class="active" for="cerca-{{ $id = \Illuminate\Support\Str::random(5) }}">Cerca per nome</label><input type="search" class="form-control" id="cerca-{{ $id }}" autocomplete="off"></div>
    <ul class="cerca-esiti list-unstyled" data-esiti aria-live="polite"></ul>
    <ol class="lista-destinatari" data-scelti data-iniziali="{{ json_encode($scelti) }}"></ol>
</div>

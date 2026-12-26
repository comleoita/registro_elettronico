@props(['id', 'titolo', 'azione', 'metodo' => 'post', 'salva' => 'Salva', 'larga' => false, 'file' => false, 'apri' => false])
{{-- Finestra con un modulo. I pulsanti con data-modale="#id" la aprono e, con data-dati, ne compilano i campi (vedi registro.js). --}}
@php
    $errata = $errors->any() && old('_modale') === $id;
    $precedente = (string) old('_azione');
    $url = $errata && str_starts_with($precedente, url('/').'/') ? $precedente : $azione;
    $nome = $errata && old('_titolo') ? old('_titolo') : $titolo;
@endphp
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-titolo" aria-hidden="true" @if ($errata || $apri) data-apri @endif>
    <div @class(['modal-dialog modal-dialog-scrollable', 'modal-lg' => $larga])><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title h5" id="{{ $id }}-titolo" data-titolo>{{ $nome }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Chiudi"><x-icona nome="close" classe="icon" /></button></div>
        <div class="modal-body">
            @if ($errata)<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
            <form method="post" action="{{ $url }}" id="{{ $id }}-modulo" @if ($file) enctype="multipart/form-data" @endif>@csrf @if ($metodo !== 'post') @method($metodo) @endif
                <input type="hidden" name="_modale" value="{{ $id }}"><input type="hidden" name="_azione" value="{{ $url }}"><input type="hidden" name="_titolo" value="{{ $nome }}">
                <div class="row">{{ $slot }}</div>
            </form>
        </div>
        <div class="modal-footer">{{ $extra ?? '' }}<button type="button" class="btn btn-outline-primary btn-sm" data-bs-dismiss="modal">Annulla</button><button class="btn btn-primary btn-sm" form="{{ $id }}-modulo">{{ $salva }}</button></div>
    </div></div>
</div>

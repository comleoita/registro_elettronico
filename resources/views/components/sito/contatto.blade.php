@props(['m'])
{{-- Campi del modulo di contatto. Gli errori si vedono nella pagina del modulo. --}}
@php
    $id = 'contatto-'.$m->id;
    $privacy = \App\Models\Sito\Contenuto::find(impostazione('sito_pagina_privacy'));
    $campi = array_filter([
        'nome' => ['Nome e cognome', 'text', 'name', true, 120], 'email' => ['Email', 'email', 'email', true, 190],
        'telefono' => $m->telefono === 'no' ? null : ['Telefono', 'tel', 'tel', $m->telefono === 'obbligatorio', 30],
    ]);
    $err = fn (string $c) => $errors->first($c);
@endphp
<form method="post" action="{{ route('sito.contatto.invia', $m->slug) }}" class="sito-contatto non-stampare">@csrf
    <p class="small">I campi con l'asterisco sono obbligatori.</p>
    @foreach ($campi as $c => [$n, $tipo, $auto, $serve, $max])
        <div class="campo"><label for="{{ $id }}-{{ $c }}">{{ $n }}{{ $serve ? ' *' : '' }}</label>
            <input type="{{ $tipo }}" name="{{ $c }}" id="{{ $id }}-{{ $c }}" value="{{ old($c) }}" autocomplete="{{ $auto }}" maxlength="{{ $max }}" @required($serve) @if ($err($c)) aria-invalid="true" aria-describedby="{{ $id }}-{{ $c }}-errore" @endif>
            @if ($err($c))<p class="errore" id="{{ $id }}-{{ $c }}-errore">{{ $err($c) }}</p>@endif</div>
    @endforeach
    @if ($m->argomenti)
        <div class="campo"><label for="{{ $id }}-argomento">Argomento *</label>
            <select name="argomento" id="{{ $id }}-argomento" required @if ($err('argomento')) aria-invalid="true" @endif><option value="">Scegli</option>@foreach ($m->argomenti as $a)<option @selected(old('argomento') === $a)>{{ $a }}</option>@endforeach</select></div>
    @endif
    <div class="campo largo"><label for="{{ $id }}-testo">Messaggio *</label>
        <textarea name="testo" id="{{ $id }}-testo" rows="6" maxlength="5000" required @if ($err('testo')) aria-invalid="true" aria-describedby="{{ $id }}-testo-errore" @endif>{{ old('testo') }}</textarea>
        @if ($err('testo'))<p class="errore" id="{{ $id }}-testo-errore">{{ $err('testo') }}</p>@endif</div>
    <div class="trappola" aria-hidden="true"><label for="{{ $id }}-sito">Lascia vuoto questo campo</label><input type="text" name="sito_web" id="{{ $id }}-sito" tabindex="-1" autocomplete="off"></div>
    <div class="consenso largo"><input type="checkbox" name="informativa" value="1" id="{{ $id }}-privacy" required><label for="{{ $id }}-privacy">Ho letto l'@if ($privacy?->inLinea())<a href="{{ $privacy->url }}">informativa sulla privacy</a>@else{{ 'informativa sulla privacy' }}@endif *</label></div>
    <div class="largo"><button class="btn btn-primary">Invia</button></div>
</form>

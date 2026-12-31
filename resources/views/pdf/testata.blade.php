{{-- Se la dirigenza ha composto una testata vale quella, uguale per tutti i documenti; altrimenti c'è quella iniziale, qui sotto. --}}
@php
    $libera = $testata ?? \App\Support\Testata::leggi();
@endphp
@if ($libera)
{!! \App\Support\Testata::html($libera, ($a3 ?? false) ? 1.41 : 1) !!}
@else
{{-- I documenti ufficiali riportano solo emblema e Ministero; con "conLogo", come nelle circolari, c'è anche il logo della scuola. --}}
@php
    $l = ($conLogo ?? false) ? impostazione('istituto_logo') : null;
    $img = $l && \Illuminate\Support\Facades\Storage::exists($l) ? 'data:'.\Illuminate\Support\Facades\Storage::mimeType($l).';base64,'.base64_encode(\Illuminate\Support\Facades\Storage::get($l)) : null;
    $cont = array_filter([impostazione('istituto_codice') ? 'Cod. mecc. '.impostazione('istituto_codice') : null, impostazione('istituto_cf') ? 'C.F. '.impostazione('istituto_cf') : null, impostazione('istituto_telefono') ? 'Tel. '.impostazione('istituto_telefono') : null, impostazione('istituto_email'), impostazione('istituto_pec')]);
@endphp
<table class="testata"><tr>
    @if ($img)<td class="lato"><img class="logo" src="{{ $img }}" alt=""></td>@endif
    <td><img class="emblema" src="{{ resource_path('stampe/emblema.png') }}" alt="Emblema della Repubblica Italiana"><br><img class="ministero" src="{{ resource_path('stampe/ministero.png') }}" alt="Ministero dell'Istruzione e del Merito"><br>
        <span class="nome">{{ nome_scuola() }}</span><br>
        <span class="cont">{{ implode(' - ', array_filter([impostazione('istituto_indirizzo'), impostazione('istituto_comune')])) }}<br>{{ implode(' - ', $cont) }}</span></td>
    @if ($img)<td class="lato"></td>@endif
</tr></table>
@endif

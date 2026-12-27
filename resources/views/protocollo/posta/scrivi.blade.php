<x-layout titolo="Nuova email" :percorso="['Protocollo' => route('protocollo.index'), 'Posta' => route('protocollo.posta')]">
    @if (! $caselle)<div class="alert alert-info">L'invio non è ancora configurato: si imposta da Impostazioni, Posta elettronica.</div>
    @else<form method="post" action="{{ route('protocollo.posta.invia') }}" enctype="multipart/form-data">@csrf
        <x-scheda><div class="row pt-3">@include('protocollo.posta.campi')</div></x-scheda>
        <datalist id="indirizzi">@foreach ($rubrica as $x => $n)<option value="{{ $x }}">{{ $n }}</option>@endforeach</datalist>
        <button class="btn btn-primary">Protocolla e invia</button> <span class="small text-secondary ms-2">Prende subito un numero in uscita.</span>
    </form>@endif
</x-layout>

<x-layout titolo="Accesso non consentito">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-6"><x-scheda>
        <p>{{ $motivo }}</p>
        @if (auth()->user()?->altriProfili()->isNotEmpty())<p>Sei entrato come {{ mb_strtolower(auth()->user()->ruolo->etichetta()) }}: puoi <a href="{{ route('accesso.profili') }}">cambiare profilo</a> e riprovare.</p>@endif
        <a class="btn btn-primary" href="{{ route('home') }}">Vai al registro</a>
    </x-scheda></div></div>
</x-layout>

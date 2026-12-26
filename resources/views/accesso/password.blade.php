<x-layout titolo="Cambia password">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-6"><x-scheda>
        @if (auth()->user()->cambio_password)<p>Stai usando una password temporanea: scegline una personale per continuare.</p>@endif
        <form method="post" action="{{ route('password.aggiorna') }}">
            @csrf @method('put')
            <div class="row">
                <x-campo nome="attuale" etichetta="Password attuale" tipo="password" col="col-12" required autocomplete="current-password" />
                <x-campo nome="password" etichetta="Nuova password" tipo="password" col="col-12" required autocomplete="new-password" aiuto="Almeno 10 caratteri, con maiuscole, minuscole e numeri." />
                <x-campo nome="password_confirmation" etichetta="Ripeti la nuova password" tipo="password" col="col-12" required autocomplete="new-password" />
            </div>
            <button class="btn btn-primary">Salva la password</button>
        </form>
    </x-scheda></div></div>
</x-layout>

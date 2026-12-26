<x-layout titolo="Nuova password">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-5"><x-scheda>
        <form method="post" action="{{ route('recupero.salva') }}">
            @csrf <input type="hidden" name="codice" value="{{ $codice }}">
            <div class="row">
                <x-campo nome="password" etichetta="Nuova password" tipo="password" col="col-12" required autofocus autocomplete="new-password" aiuto="Almeno 10 caratteri, con maiuscole, minuscole e numeri." />
                <x-campo nome="password_confirmation" etichetta="Ripeti la nuova password" tipo="password" col="col-12" required autocomplete="new-password" />
            </div>
            <button class="btn btn-primary w-100">Salva la password</button>
        </form>
        <p class="small mt-3 mb-0">Le sessioni aperte su altri dispositivi saranno chiuse.</p>
    </x-scheda></div></div>
</x-layout>

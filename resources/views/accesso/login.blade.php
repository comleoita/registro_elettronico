<x-layout titolo="Accedi al registro">
    @if (request('cns') === 'errore')<div class="alert alert-danger" role="alert">La carta non è stata letta. Controlla che sia attiva e inserita nel lettore, poi riprova oppure scegli un altro accesso.</div>@endif
    @if (request('cns') === 'revocata')<div class="alert alert-danger" role="alert">Questa carta è stata revocata e non si può usare. Scegli un altro accesso o rivolgiti all'ente che l'ha rilasciata.</div>@endif
    @if (request('cns') === 'controllo')<div class="alert alert-danger" role="alert">Non è stato possibile controllare se la carta è ancora valida. Riprova fra qualche minuto oppure scegli un altro accesso.</div>@endif
    <div class="row justify-content-center"><div class="col-lg-9 col-xl-8">
        <x-scheda><x-accesso /></x-scheda>
        @if (modulo('orario') && impostazione('orario_pubblico', '1') === '1')<p><a class="link-orario" href="{{ route('orari') }}">Consulta l'orario delle lezioni</a></p>@endif
        @if (modulo('aule') && app(\App\Services\Aule\DoveSiTrova::class)->pubblico())<p><a class="link-orario" href="{{ route('aule.dove') }}">Cerca un'aula</a></p>@endif
    </div></div>
</x-layout>

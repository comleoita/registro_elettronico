<x-layout titolo="Firma con la tessera" :percorso="['Firma digitale' => route('firma-tessera.elenco')]">
    <div data-attendi-firme="{{ $stato }}" data-poi="{{ route('firma-tessera.elenco') }}">
        <x-scheda :titolo="$quanti === 1 ? '1 documento da firmare' : $quanti.' documenti da firmare'">
            <p>Inserisci la tessera nel lettore e apri il programma di firma. Il PIN si scrive solo sul tuo computer: il registro non lo riceve mai.</p>
            <a class="btn btn-primary" href="{{ $collegamento }}">Apri il programma di firma</a>
            <p class="mt-3 mb-0" role="status">Quando avrai firmato, questa pagina si aggiorna da sola.</p>
        </x-scheda>
        <x-scheda titolo="Non succede nulla?">
            <p>La prima volta, e quando esce una versione nuova, serve il programma per Windows: scaricalo, aprilo e premi OK. Poi torna qui.</p>
            <a class="btn btn-outline-primary btn-sm" href="{{ route('firma-tessera.scarica') }}">Scarica il programma</a>
        </x-scheda>
    </div>
</x-layout>

@extends(config('firma-tessera.layout'))

@section('titolo', $quanti === 1 ? '1 documento da firmare' : $quanti.' documenti da firmare')

@section('contenuto')
    <p>Inserisci la tessera nel lettore e apri il programma di firma. Il PIN si scrive solo sul tuo computer: questo sito non lo riceve mai.</p>
    <p><a class="bottone" href="{{ $collegamento }}">Apri il programma di firma</a></p>
    <p role="status">Quando avrai firmato, questa pagina si aggiorna da sola. <a href="{{ route('firma-tessera.elenco') }}">Torna all'elenco</a></p>
    <h2>Non succede nulla?</h2>
    <p>La prima volta serve il programma per Windows: scaricalo, aprilo e premi OK. Poi torna qui. Windows può avvisare che l'autore è sconosciuto.</p>
    <p><a href="{{ route('firma-tessera.scarica') }}">Scarica il programma</a></p>
    <script>
        setInterval(async () => {
            try {
                const r = await fetch(@json($stato), { headers: { Accept: 'application/json' } });
                if (r.ok && (await r.json()).mancano === 0) location = @json(route('firma-tessera.elenco'));
            } catch { /* si riprova al giro dopo */ }
        }, 3000);
    </script>
@endsection

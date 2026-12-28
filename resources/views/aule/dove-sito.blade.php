<x-sito.pagina titolo="Dove si trova" sezione="scuola" descrizione="Cerca un'aula della scuola: piano, posizione e prossimi eventi."><x-slot:testa><link rel="stylesheet" href="{{ risorsa('css/aule.css') }}"></x-slot:testa>
    <x-sito.testata titolo="Dove si trova" testo="Cerca un'aula e guarda come raggiungerla." /><div class="container py-4">@include('aule.parti.dove')</div></x-sito.pagina>

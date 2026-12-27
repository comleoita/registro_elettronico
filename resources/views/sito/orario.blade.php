<x-sito.pagina titolo="Orario delle lezioni" sezione="didattica"><x-slot:testa><link rel="stylesheet" href="{{ risorsa('css/registro.css') }}"></x-slot:testa>
    <x-sito.testata titolo="Orario delle lezioni"><div class="mt-3">@include('orario.scarica')</div></x-sito.testata><div class="container py-4">@include('orario.consulta')</div>
    <x-slot:script><script src="{{ risorsa('js/registro.js') }}"></script></x-slot:script></x-sito.pagina>

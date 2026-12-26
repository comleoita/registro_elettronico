@props(['titolo', 'aperto' => false])
{{-- Modulo richiudibile: tiene in vista i dati e apre l'inserimento solo quando serve. --}}
<details class="scheda pannello" @if ($aperto || $errors->any()) open @endif>
    <summary class="h5 mb-0">{{ $titolo }}</summary>
    <div class="pt-4">{{ $slot }}</div>
</details>

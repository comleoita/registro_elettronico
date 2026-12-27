<x-layout :titolo="$m['oggetto'] ?: 'Messaggio senza oggetto'" :percorso="['Protocollo' => route('protocollo.index'), 'Posta' => route('protocollo.posta')]">
    <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ $scarica }}">Scarica</a></x-slot:azioni>
    <x-scheda>
        <dl class="dati-eml">
            <dt>Da</dt><dd>{{ $m['mittente'] }}@if ($m['email'] && $m['email'] !== $m['mittente']) ({{ $m['email'] }})@endif</dd>
            @if ($m['a'])<dt>A</dt><dd>{{ $m['a'] }}</dd>@endif
            @if ($m['data'])<dt>Data</dt><dd>{{ \Illuminate\Support\Carbon::parse($m['data'])->format('d/m/Y H:i') }}{{ $m['pec'] ? ', PEC' : '' }}</dd>@endif
            @if ($m['allegati'])<dt>Allegati</dt><dd>{{ implode(', ', array_column($m['allegati'], 'nome')) }}</dd>@endif
        </dl>
        <p class="testo-libero mb-0">{{ $m['testo'] ?: 'Il messaggio non contiene testo.' }}</p>
    </x-scheda>
    <p class="impronta small text-secondary">SHA-256 {{ $sha256 }}</p>
</x-layout>

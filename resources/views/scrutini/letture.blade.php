<x-layout :titolo="'Chi ha letto - '.$s->classe->nome.', '.$s->periodo->nome" :percorso="['Scrutini' => route('scrutini.index'), $s->classe->nome => route('scrutini.show', $s)]">
    <x-slot:azioni>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('scrutini.letture.esporta', [$s, 'pdf']) }}">PDF</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('scrutini.letture.esporta', [$s, 'xlsx']) }}">Excel</a>
        <x-azione :url="route('scrutini.sollecita', $s)" conferma="Mandare un avviso a chi non ha ancora confermato?" classe="btn btn-primary btn-sm">Sollecita chi manca</x-azione>
    </x-slot:azioni>
    @foreach ($documenti as $tipo => $righe)<x-scheda :titolo="\App\Services\LettureScrutinio::TIPI[$tipo]">@include('scrutini.chi-ha-letto')</x-scheda>@endforeach
</x-layout>

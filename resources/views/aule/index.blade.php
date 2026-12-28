<x-layout titolo="Aule e spazi">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('aule.dove') }}">Dove si trova</a></x-slot:azioni>
    <div class="numeri">@foreach ($numeri as $n => $v)<div><strong>{{ $v }}</strong>{{ $n }}</div>@endforeach</div>
    <div class="griglia-schede">@foreach ($passi as [$nome, $url, $testo])<a href="{{ $url }}"><strong>{{ $nome }}</strong><br><small class="text-secondary">{{ $testo }}</small></a>@endforeach</div>
</x-layout>

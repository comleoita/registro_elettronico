<x-layout titolo="Aule e spazi">
    <div class="numeri">@foreach ($numeri as $n => $v)<div><strong>{{ $v }}</strong>{{ $n }}</div>@endforeach</div>
</x-layout>

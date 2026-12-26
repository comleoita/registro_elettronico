<x-layout titolo="Orario delle lezioni">
    <x-slot:azioni>
        @include('orario.scarica')
        @can('gestione')<x-esporta rotta="orario.esporta" /><a class="btn btn-primary btn-sm" href="{{ route('orario.generatore') }}">Gestisci</a>@endcan
    </x-slot:azioni>
    @include('orario.consulta')
</x-layout>

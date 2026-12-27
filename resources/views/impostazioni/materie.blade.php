<x-layout titolo="Materie">
    <x-pannello titolo="Nuova materia"><form method="post" action="{{ route('impostazioni.materie.store') }}">@csrf @include('impostazioni.materia', ['m' => null])</form></x-pannello>
    @foreach ($materie as $m)<details class="scheda riga-apribile"><summary>{{ $m->nome }} ({{ $m->sigla }}) <small class="text-secondary">{{ $m->classiConcorso->pluck('codice')->join(', ') }}{{ $m->fa_media ? '' : ' - fuori media' }}</small></summary>
        <form method="post" action="{{ route('impostazioni.materie.update', $m) }}" class="pt-4">@csrf @method('put') @include('impostazioni.materia')</form><x-azione :url="route('impostazioni.materie.destroy', $m)" metodo="delete" conferma="Eliminare la materia?" classe="btn btn-link btn-xs">Elimina</x-azione></details>@endforeach
</x-layout>

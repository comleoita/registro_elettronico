<x-layout titolo="Certificazione delle competenze">
    <p>Si compila nello scrutinio finale: al termine della primaria, del primo ciclo e del secondo anno della secondaria di II grado; al primo anno solo a richiesta (D.M. 14/2024).</p>
    <x-tabella :colonne="['Classe', 'Modello', 'Scrutinio finale', 'Complete', '']" vuoto="Nessuna classe per cui sia prevista.">
        @foreach ($classi as $c)@php($s = $scrutini[$c->id] ?? null)<tr><td>{{ $c->nome_completo }}</td><td>{{ config('competenze.modelli.'.\App\Services\Competenze::modello($c).'.nome') }}{{ \App\Services\Competenze::aRichiesta($c) ? ' (a richiesta)' : '' }}</td><td>{{ $s ? ($s->pubblicato_il ? 'pubblicato' : ($s->chiuso() ? 'chiuso' : 'aperto')) : 'non aperto' }}</td><td>{{ $s ? $salvate[$s->id] ?? 0 : 0 }}</td><td><a href="{{ route('competenze.apri', $c) }}" aria-label="Apri le certificazioni della {{ $c->nome }}">Apri</a></td></tr>@endforeach
    </x-tabella>
</x-layout>

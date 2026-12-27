<x-layout titolo="Formazione scuola-lavoro (ex PCTO)">
    @forelse ($figli as $a)<p><a class="btn btn-outline-primary" href="{{ route('scuola-lavoro.alunno', $a) }}">{{ $a->nominativo }}</a></p>@empty<p>La formazione scuola-lavoro riguarda gli ultimi tre anni della scuola superiore.</p>@endforelse
</x-layout>

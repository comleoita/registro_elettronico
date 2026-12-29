<x-layout :titolo="'Mensa '.$classe->nome" :percorso="['Mensa' => route('mensa.index', ['data' => $data->format('Y-m-d')])]">
    <p class="h5">{{ $data->translatedFormat('l j F Y') }}</p>
    @if ($righe->isEmpty())
        <p>In questo giorno nessun alunno della classe è iscritto alla mensa.</p>
    @else
        @if ($correzione)<p class="small text-secondary">Corretta dopo l'ora limite il {{ $correzione->corretto_il->format('d/m/Y H:i') }} da {{ $correzione->correttore?->nominativo }}.</p>@endif
        @if (! $scrive)<div class="alert alert-info" role="status">@if ($data->isAfter(today()->endOfDay())) Le presenze si confermano il giorno stesso. @else È passata l'ora limite ({{ $limite }}): per cambiare serve chi gestisce la mensa. @endif</div>@endif
        <form method="post" action="{{ route('mensa.classe.conferma', [$classe, 'data' => $data->format('Y-m-d')]) }}">@csrf
            <x-scheda titolo="Chi mangia oggi">
                <ul class="mensa-lista">
                    @foreach ($righe as $r)
                        @php($spuntato = $pasti->has($r->alunno->id) ? $pasti[$r->alunno->id]->presente : $r->motivo === null)
                        <li><label><input type="checkbox" name="presenti[]" value="{{ $r->alunno->id }}" @checked($spuntato) @disabled(! $scrive)>
                            <span>{{ $r->alunno->nominativo }}
                                @if ($r->motivo)<small class="mensa-nota">{{ $r->motivo }}</small>@endif
                                @if ($r->iscrizione->da_casa)<small class="mensa-nota">pasto da casa</small>@endif
                                @if ($d = $diete[$r->alunno->id] ?? null)<strong class="mensa-dieta">Dieta: {{ $d }}</strong>@endif</span></label></li>
                    @endforeach
                </ul>
            </x-scheda>
            @if ($adulti->isNotEmpty())
                <x-scheda titolo="Adulti in servizio a mensa">
                    <ul class="mensa-lista">@foreach ($adulti as $a)<li><label><input type="checkbox" name="adulti[]" value="{{ $a->id }}" @checked(in_array($a->id, $adultiPresenti)) @disabled(! $scrive)><span>{{ $a->nominativo }}</span></label></li>@endforeach</ul>
                </x-scheda>
            @endif
            @if ($scrive)<button class="btn btn-primary">Conferma le presenze</button>@endif
        </form>
    @endif
</x-layout>

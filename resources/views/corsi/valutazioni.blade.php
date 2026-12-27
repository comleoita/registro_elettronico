<x-corso :corso="$corso" scheda="valutazioni" :gestisce="$gestisce">
    @if ($elementi->isEmpty() || $alunni->isEmpty())<div class="corso-vuoto"><x-icona nome="voti" classe="icon-primary" /><p>Le valutazioni compaiono qui dopo il primo compito o quiz.</p></div>
    @else
        <div class="table-responsive corso-valutazioni"><table class="table"><thead><tr><th scope="col">Studente</th>@foreach ($elementi as $e)<th scope="col"><a href="{{ route('corsi.elementi.show', $e) }}">{{ \Illuminate\Support\Str::limit($e->titolo, 28) }}</a>@if ($e->scadenza)<small>{{ $e->scadenza->format('d/m') }}</small>@endif</th>@endforeach</tr></thead><tbody>
            @foreach ($alunni as $a)<tr><th scope="row">{{ $a->nominativo }}</th>
                @foreach ($elementi as $e)
                    @php($c = $e->consegne->firstWhere('alunno_id', $a->id))
                    @php($s = \App\Models\Corsi\Consegna::situazione($e, $c))
                    <td>@if (! $e->per_tutti && ! $e->alunni()->contains('id', $a->id))<span class="text-secondary">-</span>@else<a href="{{ route('corsi.correggi', [$e, $a]) }}">@if ($c?->voto !== null)<span class="voto voto-{{ $c->colore }}" title="{{ $c->votoRegistro ? 'Nel registro' : 'Non ancora nel registro' }}">{{ $c->voto_testo }}</span>@elseif (in_array($s, ['bozza', 'da_fare'], true))<span class="text-secondary">Da fare</span>@else @include('corsi.stato', ['stato' => $s]) @endif</a>@endif</td>
                @endforeach</tr>@endforeach
        </tbody></table></div>
        <p class="small text-secondary">Questi voti fanno media solo dopo averli riportati nel registro, dalla pagina di ogni compito.</p>
    @endif
</x-corso>

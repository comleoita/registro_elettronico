{{-- Griglia settimanale. $scambia = [versione, classe] rende le celle scambiabili (vedi registro.js). --}}
@php($perCella = $lezioni->groupBy(fn ($l) => $l->giorno.'-'.$l->ora))
<div class="table-responsive"><table class="table orario" @isset($scambia) data-scambio @endisset>
    <thead><tr><th scope="col">Ora</th>@foreach ($giorni as $g)<th scope="col">{{ $g }}</th>@endforeach</tr></thead>
    <tbody>@foreach ($ore as $o)<tr><th scope="row">{{ $o->numero }}ª<small>{{ $o->inizio }}<br>{{ $o->fine }}</small></th>
        @foreach ($giorni as $g => $_)
            @php($qui = $perCella["$g-{$o->numero}"] ?? collect())
            <td @class(['adesso' => ($oraAdesso ?? null)?->numero === $o->numero && $g === today()->dayOfWeekIso])>
                @foreach ($qui->groupBy(fn ($l) => $l->cattedra->materia_id.'-'.$l->cattedra->gruppo_id.'-'.($tipo === 'classe' ? $l->aula_id : $l->cattedra->classe_id)) as $gruppo)
                    @php($l = $gruppo[0])
                    <div class="lezione" style="--tinta: {{ ($l->cattedra->materia_id * 47) % 360 }}">
                        <strong>{{ $tipo === 'classe' ? $l->cattedra->materia_gruppo : $l->cattedra->classe_gruppo }}</strong>
                        <span>{{ $tipo === 'classe' ? $gruppo->map(fn ($x) => $x->cattedra->docente->nominativo.($x->cattedra->relationLoaded('sostituzioni') && $x->cattedra->sostituzioni->isNotEmpty() ? ' (supplente '.$x->cattedra->sostituzioni[0]->supplente->nominativo.')' : ''))->unique()->join(', ') : $l->cattedra->materia->nome.($tipo === 'aula' ? ', '.$gruppo->pluck('cattedra.docente.cognome')->unique()->join(', ') : '') }}</span>
                        @if ($tipo !== 'aula' && $l->locale)<small>{{ $l->locale }}</small>@endif
                    </div>
                @endforeach
                @if (isset($disposizioni["$g-{$o->numero}"]))<div class="lezione disposizione"><strong>{{ \App\Models\Disposizione::NOME }}</strong><span>{{ \App\Models\Disposizione::SIGLA }}</span></div>@endif
                @isset($scambia)<button type="button" class="btn btn-link btn-xs p-0" data-cella="{{ $g }}-{{ $o->numero }}" aria-pressed="false"><span>Sposta</span><span class="visually-hidden"> {{ $giorni[$g] }} {{ $o->numero }}ª ora</span></button>@endisset
            </td>
        @endforeach</tr>@endforeach</tbody>
</table></div>

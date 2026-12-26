<x-layout titolo="Ore a disposizione" :percorso="['Orario' => route('orari')]">
    @include('orario.passi')
    <p>Sono ore già pagate senza classe: nell'orario del docente compaiono come <strong>DISPOSIZIONE</strong> (D) e servono a coprire i colleghi assenti.</p>
    <x-scheda titolo="Quante ore per docente">
        <x-slot:azioni><x-azione :url="route('orario.disposizioni.proponi')" conferma="Assegnare a tutti le ore proposte e collocarle nell'orario? I valori attuali vengono sostituiti." classe="btn btn-outline-primary btn-sm">Usa le ore proposte</x-azione></x-slot:azioni>
        <form method="post" action="{{ route('orario.disposizioni.salva') }}">@csrf @method('put')
            <div class="row"><x-campo nome="ore_cattedra" etichetta="Ore settimanali di servizio" tipo="number" min="1" max="36" :valore="\App\Services\Disposizioni::orario()" col="col-md-4" aiuto="Per chi è a tempo determinato valgono quelle del contratto." /></div>
            <div class="elenco-alto"><x-tabella :colonne="['Docente', 'Lezioni', 'Proposte', 'A disposizione', 'In orario', '']">
                @foreach ($docenti as $d)<tr><td>{{ $d->nominativo }}</td><td>{{ $lezioni[$d->id] ?? 0 }}</td><td>{{ $proposte[$d->id] }}</td>
                    <td><input class="form-control campo-ore" type="number" min="0" max="30" name="ore[{{ $d->id }}]" value="{{ old('ore.'.$d->id, $d->ore_disposizione) }}" aria-label="Ore a disposizione di {{ $d->nominativo }}"></td>
                    <td>{{ $d->disposizioni_count }}</td><td><a href="{{ route('orario.disposizioni', ['docente' => $d->id]) }}#settimana">Settimana</a></td></tr>@endforeach
            </x-tabella></div>
            <button class="btn btn-primary btn-sm mt-3">Salva e colloca nell'orario</button>
        </form>
    </x-scheda>
    <div id="settimana"></div>
    @if ($docente)
        <x-scheda :titolo="'Settimana di '.$docente->nominativo"><form method="post" action="{{ route('orario.disposizioni.docente', $docente) }}">@csrf @method('put')
            <div class="table-responsive"><table class="table orario"><thead><tr><th scope="col">Ora</th>@foreach ($giorni as $n)<th scope="col">{{ $n }}</th>@endforeach</tr></thead><tbody>
                @foreach ($ore as $o)<tr><th scope="row">{{ $o->numero }}ª</th>@foreach ($giorni as $g => $n)@php($k = "$g-{$o->numero}")<td>@if (isset($impegni[$k])){{ $impegni[$k] }}@else<label class="cella-d"><input type="checkbox" name="celle[]" value="{{ $k }}" @checked(($celle[$k] ?? collect())->contains('docente_id', $docente->id))> D <span class="visually-hidden">{{ $n }} {{ $o->numero }}ª ora</span></label>@endif</td>@endforeach</tr>@endforeach
            </tbody></table></div><button class="btn btn-primary btn-sm">Salva</button> <a class="btn btn-link btn-sm" href="{{ route('orario.disposizioni') }}">Mostra tutti</a></form></x-scheda>
    @else
        <x-scheda titolo="Chi è a disposizione nella settimana"><div class="table-responsive"><table class="table orario"><thead><tr><th scope="col">Ora</th>@foreach ($giorni as $n)<th scope="col">{{ $n }}</th>@endforeach</tr></thead><tbody>
            @foreach ($ore as $o)<tr><th scope="row">{{ $o->numero }}ª</th>@foreach ($giorni as $g => $_)@php($qui = $celle["$g-{$o->numero}"] ?? collect())<td>@if ($qui->isEmpty())<span class="text-danger">Nessuno</span>@else<small>{{ $qui->pluck('docente.nominativo')->join(', ') }}</small>@endif</td>@endforeach</tr>@endforeach
        </tbody></table></div></x-scheda>
    @endif
</x-layout>

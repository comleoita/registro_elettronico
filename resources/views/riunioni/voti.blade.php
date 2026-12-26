{{-- Voti registrati da chi presiede. Sta fuori dal riquadro che si aggiorna da solo, per non perdere quanto si sta scrivendo. --}}
@php($aventi = $r->partecipanti->filter(fn ($p) => $p->vota && $p->presente()))
@foreach ($r->votazioni->filter(fn ($v) => $v->dalPresidente() || ! $v->aperta_il || ($v->inCorso() && ! $v->segreta)) as $v)
    @php($online = $v->aperta_il && ! $v->dalPresidente())
    @php($scelte = $v->segreta ? collect() : \Illuminate\Support\Facades\DB::table('votazione_votanti')->where('votazione_id', $v->id)->pluck('opzione_id', 'partecipante_id'))
    <x-modale :id="'voti-'.$v->id" :titolo="$v->domanda" :azione="route('riunioni.votazioni.registra', $v)" salva="Registra" larga>
        <p class="col-12">Presenti con diritto di voto: <strong>{{ $aventi->count() }}</strong>.@if ($v->segreta) Il voto è segreto: si registrano solo i totali.@endif</p>
        @if (! $online)
            <div class="col-12"><h3 class="h6">Totali</h3></div>
            @foreach ($v->opzioni as $o)<x-campo :nome="'totali['.$o->id.']'" :etichetta="$o->nome" tipo="number" min="0" :max="$aventi->count()" :valore="$v->dalPresidente() && $v->aperta_il ? $o->voti : null" col="col-6 col-md-4" />@endforeach
        @endif
        @if (! $v->segreta && $aventi->isNotEmpty())
            <details class="col-12" @if ($online || $scelte->isNotEmpty()) open @endif><summary>{{ $online ? 'Voti di chi non può votare dal registro' : 'Oppure nome per nome' }}</summary>
                @if (! $online)<p class="small text-secondary mt-2">Se indichi almeno un nome, i totali si calcolano da qui.</p>@endif
                <x-tabella :colonne="['Partecipante', 'Voto']">@foreach ($aventi as $p)<tr><td>{{ $p->nome }}</td><td>@if ($online && $scelte->has($p->id))Ha già votato @else<select name="nomi[{{ $p->id }}]" aria-label="Voto di {{ $p->nome }}"><option value="">Non vota</option>@foreach ($v->opzioni as $o)<option value="{{ $o->id }}" @selected(($scelte[$p->id] ?? null) === $o->id)>{{ $o->nome }}</option>@endforeach</select>@endif</td></tr>@endforeach</x-tabella></details>
        @endif
    </x-modale>
@endforeach

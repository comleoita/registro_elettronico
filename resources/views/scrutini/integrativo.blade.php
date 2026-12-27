<x-layout :titolo="'Scrutinio differito '.$scrutinio->classe->nome" :percorso="['Scrutini' => route('scrutini.index'), 'Tabellone '.$scrutinio->classe->nome => route('scrutini.show', $scrutinio)]">
    @if ($riunione && $riunione->vede(auth()->user()))<p>Consiglio convocato per il @giorno($riunione->data): <a href="{{ route('riunioni.show', $riunione) }}">vai alla riunione</a>.</p>@endif
    @if ($esiti->isEmpty())<p>Nessuno studente con giudizio sospeso.</p>@else
    <form method="post" action="{{ route('scrutini.integrativo', $scrutinio) }}">@csrf @method('put')<fieldset @disabled(! $gestisce)>
        <div class="row"><x-campo nome="data_integrativo" etichetta="Data della seduta" tipo="date" :valore="$scrutinio->data_integrativo ?? today()" col="col-md-4" required /></div>
        @foreach ($esiti as $e)<x-scheda :titolo="$e->alunno->nominativo">
            @if (isset($voti[$e->alunno_id]))<x-tabella :colonne="['Materia', 'Voto di giugno', 'Prova di recupero', 'Voto dopo il recupero']">@foreach ($voti[$e->alunno_id] as $v)<tr><td>{{ $v->materia->nome }}</td><td class="insufficiente">{{ $v->definitivo }}</td><td>{{ $proposte[$v->id]['testo'] ?? '' }}</td><td><select class="campo-corto" name="voti[{{ $v->id }}]" aria-label="Voto dopo il recupero in {{ $v->materia->nome }}"><option value=""></option>@foreach (range(10, 1) as $n)<option value="{{ $n }}" @selected(($v->voto_recupero ?? $proposte[$v->id]['voto'] ?? null) === $n)>{{ $n }}</option>@endforeach</select></td></tr>@endforeach</x-tabella>@endif
            <div class="row mt-3">
                @if ($e->comportamento === 6)<x-scelta :nome="'esiti['.$e->id.'][elaborato_superato]'" etichetta="Elaborato di cittadinanza" :opzioni="['1' => 'Superato', '0' => 'Non superato o non consegnato']" :valore="$e->elaborato_superato === null ? null : (int) $e->elaborato_superato" vuoto="Da valutare" col="col-md-4" />@endif
                <x-scelta :nome="'esiti['.$e->id.'][esito_integrativo]'" etichetta="Esito" :opzioni="config('registro.esiti_integrativi')" :valore="$e->esito_integrativo" vuoto="Da deliberare" col="col-md-5" />
                @if ($criteri)<x-scelta :nome="'esiti['.$e->id.'][credito]'" etichetta="Credito" :opzioni="['minimo' => 'Minimo della fascia', 'massimo' => 'Massimo della fascia']" :valore="$e->criteri_credito ? 'massimo' : 'minimo'" col="col-md-3" />
                    <details class="col-12 mb-3"><summary>Criteri per il massimo del credito</summary>@foreach ($criteri as $i => $c)<div class="form-check"><input type="checkbox" id="cr-{{ $e->id }}-{{ $i }}" name="esiti[{{ $e->id }}][criteri][]" value="{{ $c }}" @checked(in_array($c, $e->criteri_credito ?? [], true))><label for="cr-{{ $e->id }}-{{ $i }}">{{ $c }}</label></div>@endforeach</details>@endif
                @if ($e->credito)<p class="col-12">Credito attribuito: <strong>{{ $e->credito }}</strong>.</p>@endif
            </div></x-scheda>@endforeach
        @if ($gestisce)<div class="d-flex gap-2"><button class="btn btn-primary" name="azione" value="salva">Salva</button><button class="btn btn-outline-primary" name="azione" value="chiudi">Salva e chiudi lo scrutinio integrativo</button></div>@else<p>Scrutinio integrativo chiuso o in sola lettura.</p>@endif
    </fieldset></form>@endif
</x-layout>

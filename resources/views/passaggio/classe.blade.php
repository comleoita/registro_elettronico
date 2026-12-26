<x-layout titolo="{{ $classe->nome }}: dove vanno gli studenti" :percorso="['Nuovo anno scolastico' => route('passaggio.index')]">
    <x-scheda>
        <p>{{ $prossima ? "I promossi vanno in {$prossima->nome}." : 'Ultimo anno: chi supera l\'anno lascia la scuola.' }} Scegli gli studenti e la destinazione: vale più dello scrutinio.</p>
        <form method="post" action="{{ route('passaggio.sposta', $classe) }}" data-gruppo-caselle>@csrf
            <div class="row align-items-end">
                <x-scelta nome="destinazione" etichetta="Sposta gli studenti scelti in" :opzioni="$nuove->mapWithKeys(fn ($c) => [(string) $c->id => $c->nome_completo])->all() + ['esce' => 'Lascia la scuola']" :valore="$prossima?->id" vuoto="Scegli" col="col-md-6" required />
                <div class="col-md-6"><div class="form-group"><button class="btn btn-primary btn-sm">Salva la destinazione</button> <button type="button" class="btn btn-outline-primary btn-sm" data-tutti>Scegli tutti</button></div></div>
            </div>
            <x-tabella :colonne="['', 'Studente', 'Esito dello scrutinio', 'Nel nuovo anno', '']" vuoto="Nessuno studente.">
                @foreach ($passaggi as $p)
                    @php
                        $e = $esiti[$p->alunno_id] ?? null;
                    @endphp
                    <tr><td><input type="checkbox" name="passaggi[]" value="{{ $p->id }}" aria-label="Scegli {{ $p->alunno->nominativo }}"></td><td>{{ $p->alunno->nominativo }}</td>
                        <td>{{ $e?->esito ? config('registro.esiti')[$e->esito] : 'Non ancora' }}@if ($e?->esito_integrativo), poi {{ mb_strtolower(config('registro.esiti_integrativi')[$e->esito_integrativo]) }}@endif</td>
                        <td>@if ($p->incompleto())<span class="insufficiente">{{ \App\Models\Passaggio::ESITI[$p->esito] }}</span>@else{{ \App\Models\Passaggio::ESITI[$p->esito] }}{{ $p->classe ? ': '.$p->classe->nome : '' }}@endif</td><td>{{ $p->manuale ? 'Scelto a mano' : '' }}</td></tr>
                @endforeach
            </x-tabella>
        </form>
    </x-scheda>
</x-layout>

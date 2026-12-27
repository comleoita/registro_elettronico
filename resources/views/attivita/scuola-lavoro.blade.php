{{-- Ore di scuola-lavoro (ex PCTO) date da un'attività extrascolastica --}}
@php($ricevono = $attivita->oreFsl->keyBy('alunno_id'))
<x-scheda titolo="Ore di scuola-lavoro (ex PCTO)">
    @if ($attivita->fsl_modo === 'presenza')
        <p>Ogni studente del triennio riceve le ore degli incontri a cui è stato presente: si aggiornano da sole con le presenze.</p>
    @elseif ($attivita->fsl_confermata_il)
        <p>{{ $attivita->fsl_ore }} ore a chi ha completato l'attività, riconosciute il {{ $attivita->fsl_confermata_il->format('d/m/Y') }}.</p>
    @else
        <p>{{ $attivita->fsl_ore }} ore a chi completa l'attività. Le ore arrivano quando il docente referente conferma.</p>
    @endif
    @if ($ricevono->isNotEmpty())<x-tabella :colonne="['Studente', 'Classe', 'Ore riconosciute']">@foreach ($attivita->alunni->whereIn('id', $ricevono->keys()) as $x)<tr><td>{{ $x->nominativo }}</td><td>{{ $x->classe?->nome }}</td><td>{{ \App\Services\ScuolaLavoro::ore($ricevono[$x->id]->minuti) }}</td></tr>@endforeach</x-tabella>@endif
    @if ($attivita->fsl_modo === 'forfait' && $attivita->confermaFsl(auth()->user()) && $attivita->alunni->isNotEmpty())
        <button type="button" class="btn btn-primary btn-sm" data-modale="#conferma-fsl">{{ $attivita->fsl_confermata_il ? 'Cambia gli studenti' : 'Riconosci le ore' }}</button>
        @if ($attivita->fsl_confermata_il)<x-azione :url="route('attivita.fsl', $attivita)" :dati="['annulla' => 1]" conferma="Togliere queste ore a tutti gli studenti?" classe="btn btn-link btn-sm">Annulla la conferma</x-azione>@endif
        <x-modale id="conferma-fsl" titolo="Chi riceve le ore di scuola-lavoro" :azione="route('attivita.fsl', $attivita)" salva="Riconosci">
            <p class="col-12">{{ $attivita->fsl_ore }} ore per ciascuno. Sono già scelti gli studenti con almeno il {{ $attivita->soglia }}% di frequenza.</p>
            <div class="col-12"><fieldset class="scelta-alunni" data-gruppo-caselle><legend class="h6">Studenti <button type="button" class="btn btn-link btn-xs p-0" data-tutti>Tutti</button></legend>
                @foreach ($attivita->alunni->filter(fn ($x) => ! $x->pivot->ritirato_il) as $x)<label><input type="checkbox" name="alunni[]" value="{{ $x->id }}" @checked($attivita->fsl_confermata_il ? $ricevono->has($x->id) : ($frequenze[$x->id]['percentuale'] === null || $frequenze[$x->id]['percentuale'] >= $attivita->soglia))> {{ $x->nominativo }} <small class="text-secondary">{{ $x->classe?->nome }}{{ $frequenze[$x->id]['percentuale'] === null ? '' : ', '.str_replace('.', ',', $frequenze[$x->id]['percentuale']).'%' }}</small></label>@endforeach</fieldset></div>
        </x-modale>
    @endif
</x-scheda>

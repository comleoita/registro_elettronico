@use('App\Models\Scioperi\Risposta')
@use('App\Models\Scioperi\Sciopero')
<x-layout :titolo="$s->nome" :percorso="['Scioperi' => route('scioperi.index')]">
    @if ($s->stato === 'revocato')<div class="alert alert-info">Lo sciopero è stato revocato: le attività si svolgono regolarmente.</div>@endif
    <x-scheda><dl class="mb-0"><dt>Sindacati</dt><dd>{!! nl2br(e($s->sigle)) !!}</dd><dt>Durata</dt><dd>{{ Sciopero::DURATE[$s->durata] }}</dd>@if ($s->motivazioni)<dt>Motivazioni</dt><dd>{!! nl2br(e($s->motivazioni)) !!}</dd>@endif</dl></x-scheda>
    @if ($s->invitati_il && $s->stato !== 'revocato')<x-scheda titolo="La tua scelta">
        @if ($scelta === 'aderisce')<p class="mb-0"><strong>Hai dichiarato di aderire.</strong> Questa scelta non si può cambiare e vale per la trattenuta sullo stipendio.</p>
        @elseif (! $s->siRisponde())<p class="mb-0">{{ $scelta ? 'Hai risposto: '.mb_strtolower(Risposta::SCELTE[$scelta]).'.' : 'Non hai risposto.' }} Il tempo per rispondere è finito.</p>
        @else
            <p>Rispondere <strong>non è obbligatorio</strong> e chi non risponde non deve spiegare nulla. La risposta la vedono solo il dirigente e chi ha da lui l'incarico per gli scioperi. Puoi rispondere fino al @giorno($s->risposte_entro).</p>
            @if ($scelta)<p>Hai risposto: <strong>{{ mb_strtolower(Risposta::SCELTE[$scelta]) }}</strong>. Puoi ancora cambiare.</p>@endif
            <x-azione :url="route('scioperi.risposta.store', $s)" :dati="['scelta' => 'aderisce']" conferma="Dichiari di aderire allo sciopero? Dopo la conferma non potrai più cambiare e la dichiarazione varrà per la trattenuta sullo stipendio." classe="btn btn-outline-primary">Aderisco</x-azione>
            <x-azione :url="route('scioperi.risposta.store', $s)" :dati="['scelta' => 'non_aderisce']" classe="btn btn-outline-primary">Non aderisco</x-azione>
            <x-azione :url="route('scioperi.risposta.store', $s)" :dati="['scelta' => 'indeciso']" classe="btn btn-outline-primary">Non ho ancora deciso</x-azione>
        @endif
    </x-scheda>@endif
    @if ($servizio && $s->stato !== 'revocato')<x-scheda titolo="Servizio da garantire">
        <p>Sei fra le persone scelte per: <strong>{{ $servizio->servizio }}</strong>.</p>
        @if ($servizio->esito)<p class="mb-0">{{ $servizio->esito === 'accolta' ? 'La sostituzione è stata trovata: puoi scioperare.' : 'La sostituzione non è possibile: devi garantire il servizio.' }}</p>
        @elseif ($servizio->sostituzione_chiesta_il)<p class="mb-0">Hai chiesto di essere sostituito il {{ $servizio->sostituzione_chiesta_il->format('d/m/Y') }}. La risposta arriva entro 24 ore.</p>
        @elseif ($chiede)<x-azione :url="route('scioperi.risposta.sostituzione', $s)" conferma="Chiedere di essere sostituito per poter scioperare?" classe="btn btn-outline-primary btn-sm">Voglio scioperare: chiedo la sostituzione</x-azione>
        @else<p class="mb-0">Se vuoi scioperare, dichiara di aderire e chiedi la sostituzione entro il giorno dopo questo avviso.</p>@endif
    </x-scheda>@endif
</x-layout>

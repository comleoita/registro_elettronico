<x-layout :titolo="$elemento->titolo">
    <form method="post" action="{{ route('corsi.tentativi.consegna', $tentativo) }}" class="quiz" data-quiz="{{ route('corsi.tentativi.salva', $tentativo) }}" @if ($tentativo->scade_il) data-secondi="{{ max(0, (int) now()->diffInSeconds($tentativo->scade_il, false)) }}" @endif data-conferma="Consegnare il quiz? Non potrai più cambiare le risposte.">@csrf
        <div class="quiz-barra"><span>@if ($tentativo->scade_il)Tempo <strong data-tempo role="timer">fino alle {{ $tentativo->scade_il->format('H:i') }}</strong>@else Senza limite di tempo @endif</span><span data-salvataggio role="status"></span><span><strong data-fatte>0</strong> di {{ $domande->count() }}</span></div>
        @foreach ($domande as $n => $d)
            @php
                $v = $quiz->perStudente($d, $tentativo);
                $r = $tentativo->risposte[$d->id] ?? null;
                $nome = "risposte[$d->id]";
            @endphp
            <fieldset class="scheda quiz-domanda" data-domanda><legend>Domanda {{ $n + 1 }} <small>{{ \App\Services\CorrezioneQuiz::cifre($d->punti) }} {{ $d->punti == 1 ? 'punto' : 'punti' }}</small></legend>
                <div class="testo-formattato">{!! $d->testo !!}</div>
                @switch ($d->tipo)
                    @case('scelta')@case('multipla')
                        @if ($d->tipo === 'multipla')<p class="form-text">Puoi scegliere più risposte.</p>@endif
                        @foreach ($v['opzioni'] as $o)<label class="quiz-voce"><input type="{{ $d->tipo === 'scelta' ? 'radio' : 'checkbox' }}" name="{{ $nome }}{{ $d->tipo === 'multipla' ? '[]' : '' }}" value="{{ $o['id'] }}" @checked(in_array($o['id'], (array) $r, true))><span>{{ $o['testo'] }}</span></label>@endforeach
                        @break
                    @case('vf')
                        @foreach (['v' => 'Vero', 'f' => 'Falso'] as $k => $t)<label class="quiz-voce"><input type="radio" name="{{ $nome }}" value="{{ $k }}" @checked($r === $k)><span>{{ $t }}</span></label>@endforeach
                        @break
                    @case('abbina')
                        @foreach ($v['sinistra'] as $s)<label class="quiz-coppia"><span>{{ $s['testo'] }}</span><select name="{{ $nome }}[{{ $s['id'] }}]"><option value="">Scegli</option>@foreach ($v['destra'] as $o)<option value="{{ $o['id'] }}" @selected(($r[$s['id']] ?? null) === $o['id'])>{{ $o['testo'] }}</option>@endforeach</select></label>@endforeach
                        @break
                    @case('aperta')
                        <textarea class="form-control" name="{{ $nome }}" rows="6" maxlength="10000" aria-label="Risposta alla domanda {{ $n + 1 }}">{{ $r }}</textarea>
                        @break
                    @default
                        <input class="form-control" name="{{ $nome }}" value="{{ $r }}" maxlength="200" autocomplete="off" @if ($d->tipo === 'numerica') inputmode="decimal" @endif aria-label="Risposta alla domanda {{ $n + 1 }}">
                @endswitch
            </fieldset>
        @endforeach
        <button class="btn btn-primary">Consegna il quiz</button>
    </form>
</x-layout>

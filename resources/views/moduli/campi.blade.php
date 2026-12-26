{{-- Domande da compilare. --}}
@foreach (\App\Support\Campi::normalizza($campi) as $c)
    @php
        $k = 'risposte['.$c['id'].']';
        $dato = old('risposte.'.$c['id']);
        $scala = str_starts_with($c['tipo'], 'scala');
        $errore = $errors->first('risposte.'.$c['id']) ?: $errors->first('risposte.'.$c['id'].'.*');
    @endphp
    @if (in_array($c['tipo'], ['scelta', 'multipla', 'sino'], true) || $scala)
        @php($valori = $c['tipo'] === 'sino' ? ['si' => 'Sì', 'no' => 'No'] : ($scala ? \App\Support\Campi::valori($c) : array_combine($c['opzioni'], $c['opzioni'])))
        <fieldset class="col-12 domanda" @if ($errore) aria-describedby="err-{{ $c['id'] }}" @endif><legend>{{ $c['etichetta'] }}{{ $c['obbligatorio'] ? ' *' : '' }}</legend>
            <div @class(['scala' => $scala])>@foreach ($valori as $v => $n)<label><input type="{{ $c['tipo'] === 'multipla' ? 'checkbox' : 'radio' }}" name="{{ $k }}{{ $c['tipo'] === 'multipla' ? '[]' : '' }}" value="{{ $v }}" @checked(in_array((string) $v, array_map('strval', (array) $dato), true)) @required($c['obbligatorio'] && $c['tipo'] !== 'multipla')> <span>{{ $n }}</span></label>@endforeach</div>
            @if ($c['tipo'] === 'multipla')<small class="text-secondary">Puoi scegliere più risposte.</small>@endif
            @if ($errore)<p class="insufficiente mb-0" id="err-{{ $c['id'] }}">{{ $errore }}</p>@endif</fieldset>
    @elseif ($c['tipo'] === 'dichiarazione')
        <div class="col-12 domanda"><label><input type="checkbox" name="{{ $k }}" value="1" @checked($dato) @required($c['obbligatorio'])> <span>{{ $c['etichetta'] }}{{ $c['obbligatorio'] ? ' *' : '' }}</span></label></div>
    @elseif ($c['tipo'] === 'area')
        <x-area :nome="$k" :etichetta="$c['etichetta']" maxlength="5000" :required="$c['obbligatorio']" />
    @else
        <x-campo :nome="$k" :etichetta="$c['etichetta']" :tipo="['numero' => 'number', 'data' => 'date', 'ora' => 'time'][$c['tipo']] ?? 'text'" :min="$c['tipo'] === 'numero' ? 0 : null" :step="$c['tipo'] === 'numero' ? 'any' : null" :maxlength="$c['tipo'] === 'testo' ? 255 : null" :required="$c['obbligatorio']" :col="in_array($c['tipo'], ['numero', 'data', 'ora'], true) ? 'col-md-4' : 'col-12'" />
    @endif
@endforeach

@php
    $k = "{$nome}[{$n}]";
    $i = "{$nome}-{$n}";
    $tipo = $c['tipo'] ?? array_key_first($tipi);
@endphp
<li data-riga>
    <input type="hidden" name="{{ $k }}[id]" value="{{ $c['id'] ?? '' }}">
    @if ($fisso)
        <input type="hidden" name="{{ $k }}[tipo]" value="{{ $tipo }}">
        <p class="mb-0"><strong>{{ $c['etichetta'] ?? '' }}</strong> <small class="text-secondary">{{ $tipi[$tipo] ?? '' }}, serve al riepilogo e non si modifica</small></p>
    @else
        <div class="domanda-campi">
            <div class="domanda-testo"><label for="{{ $i }}-etichetta">Domanda</label><input class="form-control" id="{{ $i }}-etichetta" name="{{ $k }}[etichetta]" value="{{ $c['etichetta'] ?? '' }}" maxlength="500"></div>
            <div><label for="{{ $i }}-tipo">Tipo di risposta</label><select id="{{ $i }}-tipo" name="{{ $k }}[tipo]" data-tipo-campo>@foreach ($tipi as $t => $etichetta)<option value="{{ $t }}" @selected($t === $tipo)>{{ $etichetta }}</option>@endforeach</select></div>
            <div class="domanda-opzioni" data-opzioni><label for="{{ $i }}-opzioni"><span data-per="scelta">Risposte possibili, una per riga</span><span data-per="scala">Significato del valore più basso e del più alto, uno per riga (facoltativo)</span></label><textarea class="form-control" id="{{ $i }}-opzioni" name="{{ $k }}[opzioni]" rows="3" maxlength="3000">{{ $c['opzioni'] ?? '' }}</textarea></div>
        </div>
    @endif
    <div class="domanda-comandi">
        @unless ($fisso)
            <label><input type="checkbox" name="{{ $k }}[obbligatorio]" value="1" @checked($c['obbligatorio'] ?? false)> Obbligatoria</label>
            @if ($registro ?? false)<label><input type="checkbox" name="{{ $k }}[registro]" value="1" @checked($c['registro'] ?? false)> Visibile nel registro di classe</label>@endif
        @endunless
        <span><button type="button" class="btn btn-link btn-xs" data-sposta="su">Sposta su</button><button type="button" class="btn btn-link btn-xs" data-sposta="giu">Sposta giù</button>@unless ($fisso)<button type="button" class="btn btn-link btn-xs" data-togli-riga>Rimuovi</button>@endunless</span>
    </div>
</li>

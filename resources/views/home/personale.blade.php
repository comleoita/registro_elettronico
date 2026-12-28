<x-layout :titolo="'Buongiorno, '.auth()->user()->nome">
    @include('moduli.home')
    @includeWhen(modulo('corsi') && ! auth()->user()->ata(), 'corsi.home')
    @isset($numeri)
        <div class="numeri">@foreach ($numeri as $n => $v)<div><strong>{{ $v }}</strong>{{ $n }}</div>@endforeach</div>
    @endisset
    <div class="row">
        <div class="col-lg-7">
            @isset($cattedre)
                @if (modulo('sostituzioni') && $supplenze->isNotEmpty())
                    <x-scheda titolo="Supplenze assegnate">
                        <x-tabella :colonne="['Data', 'Ora', 'Classe', 'In sostituzione di', '']">
                            @foreach ($supplenze as $s)
                                <tr><td>@giorno($s->data)</td><td>{{ $s->ora }}ª</td><td>{{ $s->classe->nome }}</td><td>{{ $s->docenteAssente?->nominativo ?? '-' }}</td>
                                    <td>@if (modulo('registro') && $s->data->isToday())<a href="{{ route('registro.show', [$s->classe, 'data' => $s->data->format('Y-m-d')]) }}">Apri il registro</a>@endif</td></tr>
                            @endforeach
                        </x-tabella>
                    </x-scheda>
                @endif
                @if (modulo('orario'))<x-scheda titolo="Le tue lezioni di oggi">
                    <x-tabella :colonne="['Ora', 'Classe', 'Materia', 'Aula', '']" vuoto="Nessuna lezione in orario oggi.">
                        @foreach ($orario as $o)
                            <tr><td>{{ $o->ora }}ª</td><td>{{ $o->cattedra->classe->nome }}</td><td>{{ $o->cattedra->materia_gruppo }}</td><td>{{ $o->locale }}</td><td>@if (modulo('registro'))<a href="{{ route('registro.show', $o->cattedra->classe) }}">Apri il registro</a>@endif</td></tr>
                        @endforeach
                    </x-tabella>
                    @if (modulo('sostituzioni') && $disposizioni->isNotEmpty())<p class="mb-0">A disposizione: {{ $disposizioni->map(fn ($n) => $n.'ª ora')->join(', ') }}.</p>@endif
                </x-scheda>@endif
                <x-scheda titolo="Le tue cattedre">
                    <x-tabella :colonne="['Classe', 'Materia', '']" vuoto="Nessuna cattedra assegnata.">
                        @foreach ($cattedre->reject(fn ($c) => $c->civica() && ! $c->ore_settimanali) as $c)
                            <tr><td>{{ $c->classe->nome }}</td><td>{{ $c->materia_gruppo }}@if ($c->docente_id !== auth()->user()->docente->id) <span class="badge bg-secondary">supplenza</span>@endif</td>
                                <td>@if (modulo('registro'))<a href="{{ route('registro.show', $c->classe) }}">Registro</a> @if (modulo('corsi')) · <a href="{{ route('corsi.cattedra', $c) }}">Classe virtuale</a>@endif @if ($c->materia->conVoto()) · <a href="{{ route('voti.show', $c) }}">Voti</a>@endif @endif</td></tr>
                        @endforeach
                    </x-tabella>
                    @if (modulo('registro') && ($civiche = $cattedre->filter->civica())->isNotEmpty())<p>Educazione civica: @foreach ($civiche as $c)<a class="me-2" href="{{ route('voti.show', $c) }}">{{ $c->classe->nome }}</a>@endforeach</p>@endif
                    @if ($coordinate->isNotEmpty())<p class="mb-0">Coordini: @foreach ($coordinate as $c)<a class="me-2" href="{{ route('classi.show', $c) }}">{{ $c->nome }}</a>@endforeach</p>@endif
                </x-scheda>
            @endisset
            @isset($scadenze)
                <x-scheda titolo="Contratti in scadenza nei prossimi 30 giorni">
                    <x-tabella :colonne="['Docente', 'Tipo', 'Scade il']" vuoto="Nessun contratto in scadenza.">
                        @foreach ($scadenze as $c)<tr><td><a href="{{ route('docenti.show', $c->docente) }}">{{ $c->docente->nominativo }}</a></td><td>{{ etichetta('tipi_contratto', $c->tipo) }}</td><td>@giorno($c->al)</td></tr>@endforeach
                    </x-tabella>
                </x-scheda>
            @endisset
        </div>
        <div class="col-lg-5">@include('home.circolari')</div>
    </div>
</x-layout>

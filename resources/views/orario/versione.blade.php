@php($mancanti = $versione->esito['mancanti'] ?? [])
<x-layout :titolo="$versione->nome" :percorso="['Orario' => route('orari'), 'Genera' => route('orario.generatore')]">
    <x-slot:azioni>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('orari.stampa', [$tipo, $id, 'versione' => $versione->id]) }}">Stampa {{ $nome }}</a>
        @if (! $versione->pubblicata_il)<x-azione :url="route('orario.pubblica', $versione)" :conferma="$mancanti ? 'Mancano ancora alcune ore. Pubblicare comunque e sostituire l\'orario in uso?' : 'Pubblicare e sostituire l\'orario in uso?'" classe="btn btn-primary btn-sm">Pubblica</x-azione>@endif
    </x-slot:azioni>
    @if ($mancanti)<x-scheda :titolo="'Da collocare ('.count($mancanti).')'"><ul>@foreach ($mancanti as $m)<li>{{ $m }}</li>@endforeach</ul>
        @if (! $versione->pubblicata_il && isset($versione->esito['impronta']))<form method="post" action="{{ route('orario.genera') }}" data-attesa="Calcolo in corso">@csrf<input type="hidden" name="versione" value="{{ $versione->id }}"><input type="hidden" name="secondi" value="60"><button class="btn btn-primary btn-sm">Continua per 1 minuto</button></form>@endif</x-scheda>
    @elseif (isset($versione->esito['buche']))<p>Orario completo, {{ $versione->esito['buche'] }} ore buche in tutto.</p>@endif
    @if ($dada = $versione->esito['dada'] ?? null)<p>Aule per materia: @if ($dada['metri'] !== null)ogni classe cammina in media circa {{ $dada['metri'] }} metri al giorno.@endif {{ $dada['ripiego'] ? ($dada['ripiego'] === 1 ? 'Un\'ora si fa' : $dada['ripiego'].' ore si fanno').' nell\'aula della classe, perché quelle della materia erano piene.' : 'Tutte le ore sono nell\'aula della materia.' }}</p>@endif
    <div class="scelta-orario">@foreach (['classe' => 'Classe', 'docente' => 'Docente', 'aula' => 'Aula'] as $t => $n)@if ($soggetti[$t]->isNotEmpty())<form><input type="hidden" name="tipo" value="{{ $t }}"><label for="v-{{ $t }}">{{ $n }}</label><select id="v-{{ $t }}" name="id" data-invia><option value="">Scegli</option>@foreach ($soggetti[$t] as $k => $v)<option value="{{ $k }}" @selected($tipo === $t && $id === $k)>{{ $v }}</option>@endforeach</select></form>@endif @endforeach</div>
    <h2 class="h4">{{ $nome }}</h2>
    @if ($tipo === 'classe' && ! $versione->pubblicata_il)
        <p class="small text-secondary">Per scambiare due ore scegli Sposta sulla prima e poi sulla seconda. I conflitti vengono controllati.</p>
        <form method="post" action="{{ route('orario.scambia', $versione) }}" id="scambio">@csrf<input type="hidden" name="classe" value="{{ $id }}"><input type="hidden" name="da"><input type="hidden" name="a"></form>
        @include('orario.griglia', ['scambia' => true])
    @else @include('orario.griglia')@endif
</x-layout>

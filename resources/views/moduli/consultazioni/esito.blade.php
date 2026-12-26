@if ($e['nascosta'])<p class="mb-0">Troppo poche risposte per mostrarle senza rischi per l'anonimato.</p>
@else
    <p class="small text-secondary">{{ $e['risposte'] === 1 ? 'Una risposta' : $e['risposte'].' risposte' }}{{ $e['domanda']['tipo'] === 'multipla' ? ', ciascuna con una o più scelte' : '' }}{{ $e['media'] !== null ? '. Media: '.number_format($e['media'], 2, ',', '') : '' }}</p>
    @if ($e['valori'])<table class="esiti-domanda"><caption class="visually-hidden">{{ $e['domanda']['etichetta'] }}</caption>@foreach ($e['valori'] as [$nome, $q, $p])<tr><th scope="row">{{ $nome }}</th><td class="grafico"><span class="barra" style="width: {{ $p }}%"></span></td><td class="quanti">{{ $q }} ({{ str_replace('.', ',', $p) }}%)</td></tr>@endforeach</table>@endif
    @if ($e['testi'])<ul class="risposte-scritte">@foreach ($e['testi'] as $t)<li class="testo-libero">{{ $t }}</li>@endforeach</ul>@endif
    @if (count($e['classi']) > 1)<details class="mt-3"><summary>Esiti per classe</summary><x-tabella :colonne="['Classe', 'Risposte', ...array_column($e['valori'], 0)]">@foreach ($e['classi'] as [$nome, $m, $percentuali])<tr><td>{{ $nome }}</td><td>{{ $m }}</td>@foreach ($percentuali as $p)<td>{{ str_replace('.', ',', $p) }}%</td>@endforeach</tr>@endforeach</x-tabella></details>@endif
@endif

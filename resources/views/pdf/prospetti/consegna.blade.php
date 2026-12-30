<x-pdf :titolo="$p->titolo.' '.$p->classe->nome">
<style>
.testata .emblema { height: 34pt; } .testata .ministero { height: 13pt; }
h1 { margin: 4pt 0 2pt; } .chi { text-align: center; margin: 0 0 6pt; }
.avviso { border: 1pt solid #333; padding: 4pt 6pt; text-align: center; font-weight: bold; margin-bottom: 8pt; }
table.dati td { vertical-align: top; font-size: 8pt; } .materia { width: 27%; } .media { width: 15%; }
</style>
@foreach ($schede as $s)
    <div @class(['salto' => ! $loop->last])>
    @include('pdf.testata')
    <h1>{{ $p->titolo }}</h1>
    <p class="chi"><strong>{{ $s['alunno']->nominativo }}</strong>, classe {{ $p->classe->nome_completo }}<br>{{ $p->periodo->nome }}, anno scolastico {{ $p->classe->annoScolastico->nome }}. Voti fino al {{ $p->al->format('d/m/Y') }}</p>
    <div class="avviso">Comunicazione intermedia: non è la pagella. Voti e medie possono cambiare fino allo scrutinio.</div>
    @if ($p->testo)<p class="pre">{{ $p->testo }}</p>@endif
    <table class="dati">
        <thead><tr><th class="materia">Materia</th><th>Voti (data, tipo, voto)</th><th class="media">Media</th></tr></thead>
        <tbody>@foreach ($s['dati']['materie'] as $m)<tr><td class="materia">{{ $m['nome'] }}</td><td>{{ implode('; ', $m['voti']) ?: 'Nessun voto.' }}</td><td @class(['media', 'no' => $m['insufficiente']])>{{ $m['media'] }}</td></tr>@endforeach</tbody>
    </table>
    <h2>Presenze</h2>
    <p>@foreach ($s['dati']['presenze'] as $n => $v){{ $n }}: <strong>{{ $v }}</strong>. @endforeach</p>
    @if ($s['nota'])<h2>Nota del Consiglio di classe</h2><p class="pre">{{ $s['nota'] }}</p>@endif
    <p class="nota">{{ $p->pubblicata_il ? 'Pubblicata il '.$p->pubblicata_il->format('d/m/Y').'.' : 'Bozza non ancora pubblicata.' }} La lettura si conferma nel registro, nella sezione Scrutini.</p>
    </div>
@endforeach
</x-pdf>

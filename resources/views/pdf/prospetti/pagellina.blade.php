<x-pdf :titolo="'Pagellina '.$classe->nome">
<style>
.testata .emblema { height: 34pt; } .testata .ministero { height: 13pt; }
h1 { margin: 4pt 0 2pt; } .chi { text-align: center; margin: 0 0 6pt; }
.avviso { border: 1pt solid #333; padding: 4pt 6pt; text-align: center; font-weight: bold; margin-bottom: 8pt; }
table.dati td { vertical-align: top; font-size: 8pt; } .materia { width: 27%; } .media { width: 15%; }
</style>
@foreach ($schede as $s)
    <div @class(['salto' => ! $loop->last])>
    @include('pdf.testata')
    <h1>Situazione dei voti al {{ $al->format('d/m/Y') }}</h1>
    <p class="chi"><strong>{{ $s['alunno']->nominativo }}</strong>, classe {{ $classe->nome_completo }}<br>{{ $periodo->nome }}, anno scolastico {{ $classe->annoScolastico->nome }}</p>
    <div class="avviso">Non è un documento ufficiale di valutazione. Voti e medie possono cambiare fino allo scrutinio.</div>
    <table class="dati">
        <thead><tr><th class="materia">Materia</th><th>Voti (data, tipo, voto)</th><th class="media">Media</th></tr></thead>
        <tbody>
        @foreach ($s['materie'] as $m)
            <tr><td class="materia">{{ $m['materia']->nome }}</td>
                <td>@forelse ($m['voti'] as $v){{ $v->data->format('d/m') }} {{ etichetta('tipi_voto', $v->tipo) }}: <strong>{{ $v->testo }}</strong>{{ $v->peso !== 100 ? " (peso {$v->peso}%)" : '' }}{{ $v->recuperato ? ' (recuperato, non fa media)' : '' }}{{ $v->descrizione ? ' - '.$v->descrizione : '' }}<br>@empty Nessun voto. @endforelse</td>
                <td @class(['media', 'no' => $m['insufficiente']])>{{ $m['media'] }}</td></tr>
        @endforeach
        </tbody>
    </table>
    @php($f = $s['frequenza'])
    <h2>Presenze dal {{ $periodo->inizio->format('d/m/Y') }} al {{ $al->format('d/m/Y') }}</h2>
    <p>@foreach (\App\Services\ProspettiClasse::conteggi() as $k => $n){{ $k === 'uscite' ? 'Uscite anticipate' : $n }}: <strong>{{ $f[$k] ?? 0 }}</strong>. @endforeach Ore di lezione perse: <strong>{{ $f['ore'] }}</strong>. Eventi da giustificare: <strong>{{ $f['da_giustificare'] }}</strong>.</p>
    <p class="nota">Stampato il {{ now()->format('d/m/Y') }}.</p>
    </div>
@endforeach
</x-pdf>

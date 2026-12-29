@use('App\Services\Magazzino')
@use('App\Http\Controllers\Magazzino\InventarioController')
<x-pdf :titolo="$titolo">@include('pdf.testata')<h1>{{ $titolo }}</h1><p class="c">Dal 1° gennaio al 31 dicembre {{ $anno }}</p>
@foreach (['Beni della scuola' => [$scuola, $totale], 'Beni di altri enti, fuori dal totale' => [$altrui, $totaleAltrui]] as $nome => [$elenco, $somma])
    @if ($loop->first || $elenco->isNotEmpty())
        <h2>{{ $nome }}</h2>
        <table class="dati"><thead><tr><th style="width:34%">Inventario</th><th>Consistenza iniziale</th><th>Aumenti</th><th>Diminuzioni</th><th>Consistenza finale</th><th style="width:7%">Beni</th></tr></thead><tbody>
        @foreach ($elenco as $s)<tr><td>{{ InventarioController::nomeRegistro($s['registro']) }}</td>@foreach (['inizio', 'aumenti', 'diminuzioni', 'fine'] as $k)<td>{{ Magazzino::euro($s[$k]) }}</td>@endforeach<td>{{ $s['beni'] }}</td></tr>@endforeach
        <tr><td><strong>Totale</strong></td>@foreach (['inizio', 'aumenti', 'diminuzioni', 'fine'] as $k)<td><strong>{{ Magazzino::euro($somma[$k]) }}</strong></td>@endforeach<td><strong>{{ $somma['beni'] }}</strong></td></tr>
        </tbody></table>
    @endif
@endforeach
<table class="firme"><tr><td>Il DSGA<br>{{ \App\Services\Inventario::dsga() }}<br><br>______________________________</td><td>Il dirigente scolastico<br>{{ impostazione('istituto_dirigente') }}<br><br>______________________________</td></tr></table></x-pdf>

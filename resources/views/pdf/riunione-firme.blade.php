@php($documenti = $r->documentiDaFirmare())
<x-pdf :titolo="'Firme '.$r->titolo">@include('pdf.testata')<h1>Elenco delle firme</h1><p class="c">{{ $r->titolo }}, {{ $r->data->format('d/m/Y') }}</p>
@foreach ($documenti as $k => [$nome, $url])<h2>{{ $nome }}</h2><table class="dati"><tr><th style="width:35%">Partecipante</th><th style="width:20%">Ruolo</th><th style="width:25%">Tipo di firma</th><th>Data e ora</th></tr>
@foreach ($r->partecipanti->where('deve_firmare', true) as $p)@php($f = $p->firme->firstWhere('documento', $k))@php($quando = $f?->firmata_il ?? ($k === 'verbale' ? $p->firmata_il : null))<tr><td>{{ $p->nome }}</td><td>{{ \App\Models\Riunione::RUOLI[$p->ruolo] }}</td><td>{{ $quando ? \App\Models\Riunione::FIRME[$f?->tipo ?? $p->firma_tipo] ?? '' : '' }}</td><td>{{ $quando?->format('d/m/Y H:i') ?? 'Firma mancante' }}</td></tr>@endforeach</table>
@if ($f = $r->partecipanti->flatMap->firme->firstWhere('documento', $k))<p class="nota">Impronta SHA-256: {{ $f->impronta }}</p>@endif @endforeach
<p class="nota">Firme elettroniche raccolte dal registro: non sostituiscono la firma digitale qualificata.</p></x-pdf>

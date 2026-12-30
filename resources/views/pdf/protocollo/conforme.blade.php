<x-pdf titolo="Attestazione di conformità">@include('pdf.testata')<h1>Attestazione di conformità</h1>
@if ($originale === 'carta')<p>Si attesta che il file indicato sotto è la copia informatica conforme all'originale su carta conservato da questa scuola{{ $dove ? ", $dove" : '' }}, con cui è stato confrontato.</p>
@else<p>Si attesta che la presente copia è conforme all'originale informatico indicato sotto, conservato nel protocollo di questa scuola. L'impronta è stata ricalcolata al momento del rilascio e corrisponde.</p>@endif
<table class="dati"><tr><th style="width:32%">Protocollo</th><td>{{ $r->numero_completo }} del {{ $r->registrata_il->format('d/m/Y') }}</td></tr>
<tr><th>Oggetto</th><td>{{ $r->oggetto }}</td></tr><tr><th>File</th><td>{{ $d->nome }}</td></tr>
<tr><th>Impronta SHA-256</th><td style="font-size:7pt">{{ $d->sha256 }}</td></tr>
@foreach ($d->firme()->where('stato', 'firmata') as $f)<tr><th>Firmato digitalmente da</th><td>{{ $f->nome }}, il {{ $f->firmata_il->format('d/m/Y H:i') }}</td></tr>@endforeach
@foreach ($d->verifica?->firme ?? [] as $f)<tr><th>Firmato digitalmente da</th><td>{{ $f['nome'] }}, certificato {{ $f['certificatore'] }}</td></tr>@endforeach
@if ($uso)<tr><th>Rilasciata per</th><td>{{ $uso }}</td></tr>@endif</table>
<p>{{ implode(', ', array_filter([comune_scuola(), now()->format('d/m/Y')])) }}</p>
<table class="firme"><tr><td></td><td>Il pubblico ufficiale incaricato<br>{{ $chi->nominativo }}</td></tr></table>
<p class="nota">La copia vale come l'originale solo con la firma di chi la rilascia: a mano sulla carta, digitale sul file. L'imposta di bollo si applica quando la legge la prevede.</p></x-pdf>

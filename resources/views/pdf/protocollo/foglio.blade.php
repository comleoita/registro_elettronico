<x-pdf :titolo="$r->estremi">@include('pdf.testata')<h1>{{ $ricevuta ? 'Ricevuta di protocollo' : 'Foglio di segnatura' }}</h1>
@if ($r->annullata_il)<p class="c no">ANNULLATO il {{ $r->annullata_il->format('d/m/Y H:i') }}: {{ $r->annullamento_motivo }} ({{ $r->annullamento_provvedimento }})</p>@endif
<table class="dati">
<tr><th style="width:32%">Amministrazione</th><td>{{ impostazione('istituto_nome', 'Istituto scolastico') }}{{ impostazione('istituto_codice') ? ' - '.impostazione('istituto_codice') : '' }}{{ impostazione('protocollo_aoo') ? ' - AOO '.impostazione('protocollo_aoo') : '' }}</td></tr>
<tr><th>Numero di protocollo</th><td><strong>{{ $r->numero_completo }}</strong></td></tr>
<tr><th>Data e ora</th><td>{{ $r->registrata_il->format('d/m/Y H:i:s') }}</td></tr>
<tr><th>Registro</th><td>{{ config('protocollo.versi')[$r->verso] }}</td></tr>
@foreach (\App\Models\Protocollo\Soggetto::RUOLI as $k => $n)@if ($r->soggetti->contains('ruolo', $k))<tr><th>{{ $n }}</th><td>{{ $r->soggetti->where('ruolo', $k)->pluck('nome')->join('; ') }}</td></tr>@endif @endforeach
<tr><th>Oggetto</th><td>{{ $r->oggetto }}</td></tr>
@if ($r->mittente_protocollo || $r->mittente_data)<tr><th>Protocollo del mittente</th><td>{{ $r->mittente_protocollo }}{{ $r->mittente_data ? ' del '.$r->mittente_data->format('d/m/Y') : '' }}</td></tr>@endif
@if ($r->voce && ! $ricevuta)<tr><th>Classificazione</th><td>{{ $r->voce->etichetta }}</td></tr>@endif
</table>
@if ($r->documenti->isNotEmpty())<h2>Documenti</h2><table class="dati"><tr><th>File</th><th>Impronta SHA-256</th></tr>@foreach ($r->documenti as $d)<tr><td>{{ $d->nome }}</td><td style="font-size:6.5pt">{{ $d->sha256 }}</td></tr>@endforeach</table>@endif
<p class="nota">{{ $ricevuta ? 'La ricevuta attesta il numero, la data e l\'ora con cui il documento è stato registrato dalla scuola.' : 'Il foglio accompagna un documento che non si può timbrare senza alterarlo. L\'impronta permette di verificare che il file sia lo stesso.' }}</p></x-pdf>

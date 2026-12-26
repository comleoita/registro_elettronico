@php($righe = max(18, $materie->count()))
<table class="m"><tr><th rowspan="3" class="c">DISCIPLINE</th><th colspan="{{ $intermedi->count() * 3 }}" class="c">VALUTAZIONE PERIODICA</th></tr>
<tr>@foreach ($intermedi as $s)<th colspan="3" class="c">{{ mb_strtoupper($s->periodo->nome) }}</th>@endforeach</tr>
<tr>@foreach ($intermedi as $s)<td colspan="2" class="c">VOTO UNICO<br><span class="e">in cifre e in lettere</span></td><td class="c e">Ore<br>assenza</td>@endforeach</tr>
@for ($i = 0; $i < $righe; $i++)@php($m = $materie[$i] ?? null)<tr class="voci"><td class="d">{{ $m?->nome ?? ' ' }}</td>@foreach ($intermedi as $s)@php($v = $m ? $pagella->voto($s, $a, $m->id) : null)@php([$cifre, $lettere] = $pagella->testo($v, $ordine))<td class="c">{{ $cifre }}</td><td class="c">{{ $lettere }}</td><td class="c">{{ $v?->ore_assenza }}</td>@endforeach</tr>@endfor
<tr class="voci"><td class="d">Comportamento</td>@foreach ($intermedi as $s)@php([$cifre, $lettere] = $pagella->numero($pagella->esito($s, $a)?->comportamento, $ordine))<td class="c">{{ $cifre }}</td><td class="c">{{ $lettere }}</td><td></td>@endforeach</tr></table>
<table class="m"><tr><td class="c g">ANNOTAZIONI (4)</td></tr><tr><td style="height:42pt;vertical-align:top">{{ $intermedi->map(fn ($s) => $pagella->esito($s, $a)?->giudizio)->filter()->join(' ') }}</td></tr></table>
@include('pdf.pagella.firme')
@unless ($finale)<table class="note"><tr><td>(1)</td><td>La firma può essere omessa ai sensi dell'art. 3, c. 2, D.Lgs. 12/02/1993, n. 39.</td></tr><tr><td>(2)</td><td>Promozione; idoneità; qualifica.</td></tr><tr><td>(3)</td><td>Prima; seconda; terza.</td></tr><tr><td>(4)</td><td>Eventuali annotazioni del Consiglio di classe.</td></tr></table>@endunless

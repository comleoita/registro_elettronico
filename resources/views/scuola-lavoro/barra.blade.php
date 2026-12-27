{{-- Percentuale del monte ore: numero e parola, la barra è solo un aiuto. $r: dati di ScuolaLavoro::situazione(). --}}
@if ($r['percentuale'] === null)<span class="stato stato-fsl-da_definire">Monte ore da definire</span>
@else<span class="fsl-barra stato-fsl-{{ $r['stato'] }}"><span class="grafico" aria-hidden="true"><svg viewBox="0 0 100 4" preserveAspectRatio="none"><rect width="{{ min(100, $r['percentuale']) }}" height="4" /></svg></span><strong>{{ $r['percentuale'] }}%</strong></span>@endif

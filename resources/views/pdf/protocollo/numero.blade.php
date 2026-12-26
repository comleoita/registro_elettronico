{{-- Numero di protocollo di questa versione del documento: manca finché non è assegnato. --}}
@php($protocolli = isset($senzaNumero) ? collect() : collect((array) $tipi)->map(fn ($t) => app(\App\Services\Protocollo::class)->trova($t, $di, $fase ?? ''))->filter())
@if ($protocolli->isNotEmpty())<p style="text-align:right;font-size:8pt;margin:0 0 6pt">{{ $protocolli->map(fn ($p) => $p->estremi)->join(' - ') }}</p>@endif

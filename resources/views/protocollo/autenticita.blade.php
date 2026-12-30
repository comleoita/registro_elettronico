{{-- Firme, marche e copie di un file protocollato: $d, $r, $apre, $attiva, $gestisce --}}
@php($firmabile = $d->pdf() || \App\Services\FirmeRicevute::p7m($d))
@if ($v = $d->verifica)
    @if ($v->esito !== 'nessuna')<div class="small mt-1"><strong @class(['text-danger' => $v->esito === 'non_valida'])>{{ \App\Models\Protocollo\Verifica::ESITI[$v->esito] }}</strong>{{ $v->errore ? ': '.$v->errore : '' }}, controllo del {{ $v->verificata_il->format('d/m/Y H:i') }}
        @foreach ($v->firme ?? [] as $f)<br>{{ $f['nome'] }}, {{ $f['certificatore'] }}@if ($dubbi = \App\Models\Protocollo\Verifica::dubbi($f, $v->verificata_il)): {{ implode('; ', $dubbi) }}@endif @endforeach</div>@endif
@endif
@foreach ($d->marche as $m)<div class="small mt-1">Marca temporale del {{ $m->ora->format('d/m/Y H:i:s') }}, {{ $m->autorita }}@if ($apre) <a href="{{ route('protocollo.marche', $m) }}">scarica</a>@endif</div>@endforeach
@if ($apre && \App\Services\FirmeRicevute::p7m($d))<div><a class="small" href="{{ route('protocollo.documento.contenuto', $d) }}">Apri il documento dentro la busta firmata</a></div>@endif
@if ($gestisce && $apre && ! $r->annullata_il && $d->mime !== 'message/rfc822')
    <details class="mt-1"><summary class="small">Altro</summary><div class="d-flex flex-wrap gap-2 pt-2">
        @if ($firmabile)<x-azione :url="route('protocollo.documento.verifica', $d)">Controlla le firme</x-azione>@endif
        <button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-conforme" data-dati="{{ json_encode(['azione' => route('protocollo.documento.conforme', $d)]) }}">Copia conforme</button>
        @if (\App\Services\MarcaTemporale::attiva())<x-azione :url="route('protocollo.documento.marca', $d)">Marca temporale</x-azione>@endif
        @if ($d->pdf() && auth()->user()->dirigenza() && \App\Services\SigilloElettronico::attivo())<x-azione :url="route('protocollo.documento.sigilla', $d)">Sigillo della scuola</x-azione>@endif
    </div></details>
@endif

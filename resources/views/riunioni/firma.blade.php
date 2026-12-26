<x-layout titolo="Documenti da firmare" :percorso="['Riunioni' => route('riunioni.index')]">
    @if ($gruppi->isEmpty())<p>Non hai documenti da firmare.</p>@endif
    @foreach ($gruppi as $firma => $riunioni)<x-scheda :titolo="\App\Models\Riunione::FIRME[$firma]"><form method="post" action="{{ route('riunioni.firma.salva') }}" @if ($firma === 'grafica') data-firma @endif>@csrf<input type="hidden" name="firma" value="{{ $firma }}">
        @foreach ($riunioni as $r)
            @php($firmati = $r->partecipazione($u)->firme->pluck('documento')->all())
            <fieldset class="mb-4"><legend class="h6">{{ $r->titolo }}, {{ $r->data->format('d/m/Y') }} <a class="small ms-2" href="{{ route('riunioni.show', $r) }}">Apri la riunione</a></legend>
                <ul class="list-unstyled mb-0">@foreach ($r->documentiDaFirmare() as $k => [$nome, $url])<li>@if (in_array($k, $firmati, true))<span class="stato stato-terminata">Firmato</span> {{ $nome }}@else<label><input type="checkbox" name="documenti[{{ $r->id }}][]" value="{{ $k }}" checked> {{ $nome }}</label>@endif · <a href="{{ $url }}">Leggi<span class="visually-hidden"> {{ $nome }}</span></a></li>@endforeach</ul></fieldset>
        @endforeach
        <div class="row">@if ($firma === 'codice')<x-campo nome="password" etichetta="La tua password" tipo="password" autocomplete="current-password" required />@elseif ($firma === 'grafica')<div class="col-12 mb-3"><p class="mb-1">Disegna la firma nel riquadro con il mouse o con il dito.</p><canvas class="riquadro-firma" width="600" height="200" aria-label="Riquadro per la firma"></canvas><br><button type="button" class="btn btn-link btn-xs" data-pulisci>Cancella e rifai</button><input type="hidden" name="immagine"></div>@endif<x-spunta nome="confermo" etichetta="Ho letto i documenti scelti e ne confermo il contenuto" col="col-12" required /></div><button class="btn btn-primary mt-3">Firma i documenti scelti</button></form></x-scheda>@endforeach
    <p class="small text-secondary">Sono firme elettroniche interne al registro: attestano chi ha confermato il documento e quando, ma non sostituiscono la firma digitale qualificata.</p>
</x-layout>

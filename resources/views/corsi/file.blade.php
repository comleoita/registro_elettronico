{{-- File allegati, con apertura diretta di PDF e immagini. $togli: aggiunge la casella per toglierli. --}}
@if ($file->isNotEmpty())<ul class="corso-file">@foreach ($file as $f)
    @php($apribile = ! isset($materiale) && preg_match('/\.(pdf|jpe?g|png)$/i', $f->percorso))
    <li><x-icona nome="documenti" /><a href="{{ isset($materiale) ? route('corsi.elementi.materiale', [$materiale, $f]) : ($apribile ? route('corsi.apri', $f) : route('allegati.scarica', $f)) }}" @if ($apribile) target="_blank" rel="noopener" @endif>{{ $f->nome }}</a>
        <small>{{ \Illuminate\Support\Number::fileSize($f->dimensione ?? 0) }}</small>
        @if ($apribile)<a class="small" href="{{ route('allegati.scarica', $f) }}">Scarica</a>@endif
        @if ($togli ?? false)<label class="small"><input type="checkbox" name="togli[]" value="{{ $f->id }}"> Togli</label>@endif</li>
@endforeach</ul>@endif

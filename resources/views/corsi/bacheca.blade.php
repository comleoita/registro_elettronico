@php($u = auth()->user())
<x-corso :corso="$corso" scheda="show" :gestisce="$gestisce">
    @if ($commenta)<datalist id="nominabili">@foreach ($corso->nominabili($u) as $p)<option value="{{ $p->nome }}"></option>@endforeach</datalist>@endif
    <div class="row">
        <div class="col-lg-8">
            @if ($gestisce)
                <details class="scheda corso-nuovo" id="nuovo-annuncio" @if ($errors->any() && old('testo') !== null && ! old('_commento')) open @endif><summary>Scrivi un annuncio al corso</summary>
                    <form method="post" action="{{ route('corsi.annunci.pubblica', $corso) }}" enctype="multipart/form-data">@csrf<div class="row">
                        <x-area nome="testo" etichetta="Testo" righe="5" data-editor="breve" />
                        <div class="col-12 mb-4"><label for="file-annuncio">File (massimo 10 MB ciascuno)</label><input class="form-control" type="file" id="file-annuncio" name="allegati[]" multiple></div>
                        <x-spunta nome="commenti" etichetta="Si può commentare" :valore="true" /><x-spunta nome="in_alto" etichetta="Tieni in alto" />
                    </div><button class="btn btn-primary btn-sm">Pubblica</button></form></details>
            @endif
            @forelse ($annunci as $a)
                @php($messaggi = $a->commentiPer($u, $gestisce))
                <article class="scheda annuncio" id="annuncio-{{ $a->id }}">
                    <header><strong>{{ $a->autore?->nominativo ?? 'Docente' }}</strong> <small>{{ $a->created_at->translatedFormat('j F Y, H:i') }}</small>@if ($a->in_alto) <span class="stato">In alto</span>@endif
                        @if ($gestisce)<span class="annuncio-comandi"><a href="{{ route('corsi.annunci.modifica', $a) }}">Modifica</a> <x-azione :url="route('corsi.annunci.elimina', $a)" metodo="delete" conferma="Eliminare l'annuncio con i suoi commenti?" classe="btn btn-link btn-xs">Elimina</x-azione></span>@endif</header>
                    <div class="testo-formattato">{!! $a->testo !!}</div>
                    @include('corsi.file', ['file' => $a->allegati])
                    @if ($messaggi->isNotEmpty() || ($a->commenti && $commenta))
                        <div class="commenti">
                            @foreach ($messaggi as $m)@include('corsi.commento', ['scrive' => $a->commenti && $commenta])@endforeach
                            @if ($a->commenti && $commenta)@include('corsi.scrivi-commento', ['id' => "commenta-$a->id", 'risposta' => null])@endif
                        </div>
                    @endif
                </article>
            @empty
                <div class="corso-vuoto"><x-icona nome="circolari" classe="icon-primary" /><p>{{ $gestisce ? 'La bacheca è vuota. Scrivi il primo annuncio, oppure aggiungi una lezione o un compito.' : 'Non ci sono ancora annunci.' }}</p></div>
            @endforelse
            {{ $annunci->links('pagine') }}
        </div>
        <div class="col-lg-4">
            <x-scheda titolo="Prossime scadenze">
                @forelse ($prossimi as $e)<p class="mb-2"><a href="{{ route('corsi.elementi.show', $e) }}">{{ $e->titolo }}</a><br><small>{{ ucfirst($e->scadenza->translatedFormat('l j F, H:i')) }}{{ $e->pubblicato() ? '' : ' · non pubblicato' }}</small></p>@empty<p class="mb-0 text-secondary">Nessuna scadenza in arrivo.</p>@endforelse
            </x-scheda>
            @if ($gestisce && $corso->cattedraVoti($u))<p><a href="{{ route('voti.show', $corso->cattedraVoti($u)) }}">Voti nel registro</a> · <a href="{{ route('registro.show', $corso->classe) }}">Registro di classe</a></p>@endif
        </div>
    </div>
</x-corso>

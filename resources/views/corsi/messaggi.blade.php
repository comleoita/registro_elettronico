{{-- Messaggi privati fra lo studente e i docenti del corso. --}}
<x-scheda titolo="Messaggi privati">
    @forelse ($messaggi as $m)<div @class(['messaggio', 'mio' => $m->autore_id === auth()->id()])><strong>{{ $m->autore?->nominativo }}</strong> <small>{{ $m->created_at->translatedFormat('j M, H:i') }}</small><div class="testo-libero">{{ $m->testo }}</div></div>@empty<p class="text-secondary">{{ $vuoto }}</p>@endforelse
    @if ($scrive)<form method="post" action="{{ route('corsi.messaggio', [$elemento, $alunno]) }}" class="scrivi-commento">@csrf<label class="visually-hidden" for="messaggio">Scrivi un messaggio</label><textarea class="form-control" id="messaggio" name="testo" rows="2" maxlength="2000" required placeholder="Scrivi un messaggio"></textarea><button class="btn btn-outline-primary btn-sm">Invia</button></form>@endif
</x-scheda>

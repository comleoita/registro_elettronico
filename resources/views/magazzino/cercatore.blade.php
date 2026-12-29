{{-- Ricerca unica: la pistola per codici scrive nel campo e preme Invio da sola. --}}
<form action="{{ route('magazzino.cerca') }}" class="mb-4" role="search"><label class="active" for="magazzino-cerca">Cerca o leggi un codice</label>
    <div class="d-flex gap-2"><input type="search" class="form-control" id="magazzino-cerca" name="q" value="{{ $q ?? '' }}" maxlength="200" autocomplete="off" placeholder="Nome, codice a barre, etichetta o persona" @if ($fuoco ?? false) autofocus @endif><button class="btn btn-primary btn-sm">Cerca</button></div></form>

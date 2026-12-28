@php
    $foto = $p->foto ? route('anagrafica.foto', [$tipo, $p->id]).'?v='.substr(md5($p->foto), 0, 8) : null;
    $utenza = $p instanceof \App\Models\User ? $p : $p->user;
    $ruolo = match ($tipo) { 'studente' => 'Studente', 'genitore' => 'Genitore o tutore', 'docente' => $p->classeConcorso ? 'Docente, '.$p->classeConcorso->codice : 'Docente', default => $p->ruolo->etichetta() };
    $tel = fn ($n) => $n ? new \Illuminate\Support\HtmlString('<a href="tel:'.preg_replace('/[^+\d]/', '', $n).'">'.e($n).'</a>') : '-';
    $mail = fn ($m) => $m ? new \Illuminate\Support\HtmlString('<a href="mailto:'.e($m).'">'.e($m).'</a>') : '-';
    $completa = match ($tipo) { 'studente' => route('alunni.show', $p), 'docente' => route('docenti.show', $p), default => null };
@endphp
<div class="modal-header"><h2 class="modal-title h5" id="anagrafica-titolo">Anagrafica</h2>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Chiudi"><x-icona nome="close" classe="icon" /></button></div>
<div class="modal-body anagrafica">
    <div class="anagrafica-testa">
        <div class="avatar size-xxl anagrafica-foto">@if ($foto)<img src="{{ $foto }}" alt="Foto di {{ $p->nominativo }}" data-foto>@else<x-icona nome="user" classe="icon-lg" />@endif</div>
        <div><p class="h4 mb-1">{{ $p->nominativo }}</p>
            <p class="mb-1">{{ $ruolo }}@if ($tipo === 'studente' && $p->classe), classe {{ $p->classe->nome }}@endif</p>
            <p class="small text-secondary mb-0">{{ $utenza ? 'Nome utente '.$utenza->username : 'Senza utenza' }}@if ($tipo === 'studente' && $p->matricola) · Matricola {{ $p->matricola }}@endif</p></div>
    </div>
    @if (! $p->codice_fiscale)<div class="alert alert-warning mt-3 mb-0" role="alert">Manca il codice fiscale, che è obbligatorio.</div>@endif
    <div data-vista>
        <h3 class="h6">Dati personali</h3>
        <dl class="anagrafica-voci">
            <div><dt>Codice fiscale</dt><dd class="cf">{{ $p->codice_fiscale ?? '-' }}</dd></div>
            <div><dt>Data di nascita</dt><dd>@if ($p->data_nascita)@giorno($p->data_nascita) <span class="text-secondary">({{ $p->data_nascita->age }} anni)</span>@else-@endif</dd></div>
            <div><dt>Luogo di nascita</dt><dd>{{ $p->luogo_nascita ? $p->luogo_nascita.($p->provincia_nascita ? " ({$p->provincia_nascita})" : '') : '-' }}</dd></div>
            <div><dt>Sesso</dt><dd>{{ ['M' => 'Maschio', 'F' => 'Femmina'][$p->sesso] ?? '-' }}</dd></div>
            @if ($tipo === 'studente')<div><dt>Cittadinanza</dt><dd>{{ $p->cittadinanza ?? '-' }}</dd></div>@endif
        </dl>
        <h3 class="h6">Residenza</h3>
        <p class="mb-0">{{ trim(implode(', ', array_filter([$p->indirizzo, trim("$p->cap $p->comune".($p->provincia ? " ($p->provincia)" : ''))]))) ?: '-' }}</p>
        <h3 class="h6">Contatti</h3>
        <dl class="anagrafica-voci">
            <div><dt>Cellulare</dt><dd>{{ $tel($p->cellulare) }}</dd></div><div><dt>Telefono</dt><dd>{{ $tel($p->telefono) }}</dd></div><div><dt>Email</dt><dd>{{ $mail($p->email) }}</dd></div>
        </dl>
        @if ($tipo === 'studente')
            <h3 class="h6">Genitori e tutori</h3>
            @forelse ($p->genitori as $g)
                <div class="anagrafica-genitore"><p class="mb-1"><strong>{{ $g->nominativo }}</strong> <span class="text-secondary">{{ etichetta('parentele', $g->pivot->parentela) }}</span> <a class="ms-2" href="{{ route('anagrafica.show', ['genitore', $g->id]) }}" data-anagrafica aria-label="Anagrafica di {{ $g->nominativo }}">Anagrafica</a></p>
                    <dl class="anagrafica-voci"><div><dt>Cellulare</dt><dd>{{ $tel($g->cellulare) }}</dd></div><div><dt>Telefono</dt><dd>{{ $tel($g->telefono) }}</dd></div><div><dt>Email</dt><dd>{{ $mail($g->email) }}</dd></div></dl></div>
            @empty<p class="mb-0">Nessun genitore collegato.</p>@endforelse
        @elseif ($tipo === 'genitore')
            <h3 class="h6">Figli</h3>
            <p class="mb-0">@forelse ($p->alunni as $a)<a href="{{ route('anagrafica.show', ['studente', $a->id]) }}" data-anagrafica>{{ $a->nominativo }}</a>{{ $a->classe ? " ({$a->classe->nome})" : '' }}@if (! $loop->last), @endif @empty Nessuno.@endforelse</p>
        @endif
    </div>
    @if ($modifica)
    <form method="post" action="{{ route('anagrafica.update', [$tipo, $p->id]) }}" enctype="multipart/form-data" id="anagrafica-modulo" data-anagrafica-modulo @if (request()->ajax()) hidden @endif>@csrf @method('put')
        <div class="alert alert-danger mt-3" role="alert" data-errori hidden></div>
        <h3 class="h6">Dati personali</h3>
        <div class="row">
            <x-campo nome="cognome" etichetta="Cognome" :valore="$p->cognome" maxlength="80" required /><x-campo nome="nome" etichetta="Nome" :valore="$p->nome" maxlength="80" required />
            <x-codice-fiscale :persona="$p" />
        </div>
        <h3 class="h6">Residenza</h3>
        <div class="row">
            <x-campo nome="indirizzo" etichetta="Via e numero" :valore="$p->indirizzo" maxlength="160" col="col-md-8" /><x-campo nome="cap" etichetta="CAP" :valore="$p->cap" maxlength="5" inputmode="numeric" col="col-md-4" />
            <x-campo nome="comune" etichetta="Comune" :valore="$p->comune" maxlength="80" col="col-md-8" /><x-campo nome="provincia" etichetta="Provincia" :valore="$p->provincia" maxlength="2" col="col-md-4" />
        </div>
        <h3 class="h6">Contatti</h3>
        <div class="row">
            <x-campo nome="cellulare" etichetta="Cellulare" tipo="tel" :valore="$p->cellulare" maxlength="30" /><x-campo nome="telefono" etichetta="Telefono" tipo="tel" :valore="$p->telefono" maxlength="30" />
            <x-campo nome="email" etichetta="Email" tipo="email" :valore="$p->email" col="col-12" />
        </div>
        @if ($tipo === 'studente')
            @foreach ($p->genitori as $g)
                <h3 class="h6">{{ $g->nominativo }} <span class="fw-normal text-secondary">{{ etichetta('parentele', $g->pivot->parentela) }}</span></h3>
                <div class="row"><x-campo nome="genitori[{{ $g->id }}][cellulare]" etichetta="Cellulare" tipo="tel" :valore="$g->cellulare" maxlength="30" /><x-campo nome="genitori[{{ $g->id }}][telefono]" etichetta="Telefono" tipo="tel" :valore="$g->telefono" maxlength="30" /><x-campo nome="genitori[{{ $g->id }}][email]" etichetta="Email" tipo="email" :valore="$g->email" col="col-12" /></div>
            @endforeach
        @endif
        <h3 class="h6">Foto</h3>
        <label class="visually-hidden" for="anagrafica-file">Foto</label>
        <input type="file" class="form-control" name="foto" id="anagrafica-file" accept="image/jpeg,image/png,image/webp,image/gif">
        <small class="form-text">JPG, PNG o WebP. La vedono solo dirigenza e segreteria.</small>
        @if ($foto)<div class="row mt-3"><x-spunta nome="togli_foto" etichetta="Togli la foto" col="col-12" /></div>@endif
    </form>
    @endif
</div>
<div class="modal-footer">
    @if ($completa)<a class="btn btn-link btn-sm me-auto" href="{{ $completa }}">Scheda completa</a>@endif
    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-dismiss="modal">Chiudi</button>
    @if ($modifica)<button type="button" class="btn btn-primary btn-sm" data-anagrafica-modifica @if (! request()->ajax()) hidden @endif>Modifica</button>
    <button class="btn btn-primary btn-sm" form="anagrafica-modulo" data-anagrafica-salva @if (request()->ajax()) hidden @endif>Salva</button>@endif
</div>

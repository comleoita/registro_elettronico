<dl class="row mb-0 scheda-studente">
    <dt class="col-5">Cognome e nome</dt><dd class="col-7">{{ $a->nominativo }}</dd>
    <dt class="col-5">Data di nascita</dt><dd class="col-7">{{ $a->data_nascita?->format('d/m/Y') ?? '-' }}</dd>
    <dt class="col-5">Luogo di nascita</dt><dd class="col-7">{{ $a->luogo_nascita ? $a->luogo_nascita.($a->provincia_nascita ? " ({$a->provincia_nascita})" : '') : '-' }}</dd>
</dl>
<h3 class="h6 mt-3">Telefoni</h3>
<ul class="list-unstyled mb-0">
    @if ($a->telefono)<li>Studente: <a href="tel:{{ preg_replace('/[^+\d]/', '', $a->telefono) }}">{{ $a->telefono }}</a></li>@endif
    @foreach ($a->genitori->filter(fn ($x) => $x->telefono) as $x)<li>{{ $x->cognome }} {{ $x->nome }} ({{ $x->pivot->parentela }}): <a href="tel:{{ preg_replace('/[^+\d]/', '', $x->telefono) }}">{{ $x->telefono }}</a></li>@endforeach
    @if (! $a->telefono && ! $a->genitori->contains(fn ($x) => filled($x->telefono)))<li>Nessun numero registrato.</li>@endif
</ul>
<h3 class="h6 mt-3">Entrate e uscite permanenti</h3>
@if ($deroghe->isEmpty())<p class="mb-0">Nessuna approvata.</p>@else<ul class="mb-0">@foreach ($deroghe as $d)<li><strong>{{ $d->permesso }}</strong><br><small>{{ ucfirst($d->periodo) }}</small></li>@endforeach</ul>@endif

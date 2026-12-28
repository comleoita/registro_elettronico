<dl class="row mb-0 scheda-studente">
    <dt class="col-5">Cognome e nome</dt><dd class="col-7">{{ $a->nominativo }}</dd>
    <dt class="col-5">Data di nascita</dt><dd class="col-7">{{ $a->data_nascita?->format('d/m/Y') ?? '-' }}</dd>
    <dt class="col-5">Luogo di nascita</dt><dd class="col-7">{{ $a->luogo_nascita ? $a->luogo_nascita.($a->provincia_nascita ? " ({$a->provincia_nascita})" : '') : '-' }}</dd>
</dl>
<h3 class="h6 mt-3">Telefoni</h3>
<ul class="list-unstyled mb-0">
    @php($numeri = collect([['Studente', $a]])->concat($a->genitori->map(fn ($x) => ["{$x->cognome} {$x->nome} ({$x->pivot->parentela})", $x]))->flatMap(fn ($r) => collect([$r[1]->cellulare, $r[1]->telefono])->filter()->unique()->map(fn ($n) => [$r[0], $n])))
    @forelse ($numeri as [$chi, $n])<li>{{ $chi }}: <a href="tel:{{ preg_replace('/[^+\d]/', '', $n) }}">{{ $n }}</a></li>@empty<li>Nessun numero registrato.</li>@endforelse
</ul>
<h3 class="h6 mt-3">Entrate e uscite permanenti</h3>
@if ($deroghe->isEmpty())<p class="mb-0">Nessuna approvata.</p>@else<ul class="mb-0">@foreach ($deroghe as $d)<li><strong>{{ $d->permesso }}</strong><br><small>{{ ucfirst($d->periodo) }}</small></li>@endforeach</ul>@endif

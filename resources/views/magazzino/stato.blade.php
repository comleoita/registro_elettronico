<span class="stato stato-mag-{{ $r->stato }}">{{ \App\Models\Magazzino\RichiestaMateriale::STATI[$r->stato] }}</span>@if ($r->inParte()) <small class="text-secondary">in parte</small>@endif

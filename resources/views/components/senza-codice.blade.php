@php($n = array_sum(array_map(fn ($t) => \App\Services\SchedePersone::senzaCodice($t)->count(), array_keys(\App\Services\SchedePersone::TIPI))))
@if ($n)<div class="alert alert-warning" role="alert">{{ $n === 1 ? 'Una persona non ha' : "$n persone non hanno" }} ancora il codice fiscale, che è obbligatorio. <a href="{{ route('anagrafica.mancanti') }}">Completa le anagrafiche</a></div>@endif

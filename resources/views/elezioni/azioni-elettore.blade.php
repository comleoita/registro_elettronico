@if ($x->ha_votato)<button type="button" class="btn btn-secondary btn-xs" disabled>Ha già votato</button>
@elseif ($fase === 'voto' && ! $x->escluso && $e->conSeggio())<x-azione :url="route('elezioni.elettori.codice', $x)" conferma="Preparare un codice per far votare {{ $x->nome }} a scuola?" classe="btn btn-outline-primary btn-xs">Codice</x-azione>
@elseif ($fase === 'candidature' && $x->escluso)<x-azione :url="route('elezioni.elettori.escludi', $x)" :dati="['riammetti' => 1]" classe="btn btn-outline-primary btn-xs">Riammetti</x-azione>
@elseif ($fase === 'candidature')<button type="button" class="btn btn-link btn-xs" data-modale="#modale-escludi" data-dati="{{ json_encode(['azione' => route('elezioni.elettori.escludi', $x), 'titolo' => $x->nome]) }}">Togli</button>@endif

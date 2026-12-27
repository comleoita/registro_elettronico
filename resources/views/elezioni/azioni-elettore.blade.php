@if ($x->ha_votato)<button type="button" class="btn btn-secondary btn-xs" disabled>Ha già votato</button>
@elseif ($fase === 'voto' && ! $x->escluso && $e->conSeggio() && $e->chiede_documento)
    {{-- Se la stessa persona lo ha già mostrato, per esempio per un altro figlio, non si riscrive. --}}
    @php($mostrato = $x->documento_tipo ? $x : (isset($p) ? $p['righe']->firstWhere('documento_tipo', '!=', null) : null))
    <button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-documento" data-dati="{{ json_encode(['azione' => route('elezioni.elettori.codice', $x), 'titolo' => $x->nome, 'testi' => ['elenco' => $x->collegio->nome], 'campi' => ['documento_tipo' => $mostrato?->documento_tipo ?? '', 'documento_altro' => $mostrato?->documento_altro, 'documento_numero' => $mostrato?->documento_numero]]) }}">Codice</button>
@elseif ($fase === 'voto' && ! $x->escluso && $e->conSeggio())<x-azione :url="route('elezioni.elettori.codice', $x)" conferma="Preparare un codice per far votare {{ $x->nome }} a scuola?" classe="btn btn-outline-primary btn-xs">Codice</x-azione>
@elseif ($fase === 'candidature' && $x->escluso)<x-azione :url="route('elezioni.elettori.escludi', $x)" :dati="['riammetti' => 1]" classe="btn btn-outline-primary btn-xs">Riammetti</x-azione>
@elseif ($fase === 'candidature')<button type="button" class="btn btn-link btn-xs" data-modale="#modale-escludi" data-dati="{{ json_encode(['azione' => route('elezioni.elettori.escludi', $x), 'titolo' => $x->nome]) }}">Togli</button>@endif

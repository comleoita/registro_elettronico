<div class="riga-domanda" data-riga>
    @if ($tipo === 'abbina')
        <input class="form-control" name="coppie[{{ $i }}][sinistra]" value="{{ $r['sinistra'] ?? '' }}" maxlength="300" aria-label="Voce" placeholder="Voce"><input class="form-control" name="coppie[{{ $i }}][destra]" value="{{ $r['destra'] ?? '' }}" maxlength="300" aria-label="Corrisponde a" placeholder="Corrisponde a">
    @else
        <label class="giusta" title="Risposta giusta"><input type="checkbox" name="opzioni[{{ $i }}][giusta]" value="1" @checked($r['giusta'] ?? false) @if ($tipo === 'scelta') data-unica @endif><span class="visually-hidden">Risposta giusta</span></label><input class="form-control" name="opzioni[{{ $i }}][testo]" value="{{ $r['testo'] ?? '' }}" maxlength="500" aria-label="Testo della risposta" placeholder="Risposta">
    @endif
    <button type="button" class="btn btn-link btn-xs" data-togli-riga>Togli</button>
</div>

{{-- Ricerca di fascicoli, studenti e personale: registro.js compone l'elenco dei prescelti. --}}
<div class="col-12"><div class="form-group" data-fascicoli="{{ route('protocollo.fascicoli.cerca') }}">
    <label class="active" for="cerca-fascicolo">Fascicolo</label>
    <input type="search" class="form-control" id="cerca-fascicolo" autocomplete="off" placeholder="Scrivi il nome di uno studente, di un docente o di un fascicolo" aria-describedby="fascicoli-aiuto">
    <ul class="cerca-esiti" data-esiti aria-live="polite"></ul><ul class="da-fare" data-scelti></ul>
    <small class="form-text" id="fascicoli-aiuto">Il fascicolo di uno studente o di un docente si apre da solo la prima volta.</small>
</div></div>

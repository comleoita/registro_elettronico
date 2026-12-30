@props(['id', 'titolo', 'azione', 'dal', 'al'])
{{-- Finestra che apre una stampa in PDF per il periodo scelto. --}}
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-titolo" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title h5" id="{{ $id }}-titolo">{{ $titolo }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Chiudi"><x-icona nome="close" classe="icon" /></button></div>
    <div class="modal-body"><form method="get" action="{{ $azione }}" target="_blank" id="{{ $id }}-modulo"><div class="row">
        <x-campo nome="dal" etichetta="Dal" tipo="date" :valore="$dal->format('Y-m-d')" col="col-6" required /><x-campo nome="al" etichetta="Al" tipo="date" :valore="$al->format('Y-m-d')" col="col-6" required />{{ $slot }}
    </div></form></div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-primary btn-sm" data-bs-dismiss="modal">Annulla</button><button class="btn btn-primary btn-sm" form="{{ $id }}-modulo">Apri il PDF</button></div>
</div></div></div>

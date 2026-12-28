@props(['persona', 'classe' => 'btn btn-link btn-xs'])
{{-- Pulsante che apre la finestra con l'anagrafica completa. --}}
<a class="{{ $classe }}" href="{{ \App\Services\SchedePersone::indirizzo($persona) }}" data-anagrafica>Anagrafica<span class="visually-hidden"> di {{ $persona->nominativo }}</span></a>
@once
    @push('finestre')<div class="modal fade" id="anagrafica" tabindex="-1" aria-labelledby="anagrafica-titolo" aria-hidden="true"><div class="modal-dialog modal-dialog-scrollable modal-lg"><div class="modal-content" aria-live="polite"></div></div></div>@endpush
@endonce

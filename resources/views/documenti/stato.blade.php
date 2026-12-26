{{-- Stato di un documento: parola e non solo colore. --}}
@php($inRitardo = ($scadenza ?? null) && $scadenza->lt(today()) && ! in_array($d?->stato, ['consegnato', 'approvato'], true))
<span class="stato stato-doc-{{ $d?->stato ?? 'assente' }}">{{ $d ? \App\Models\DocumentoDidattico::STATI[$d->stato] : 'Da iniziare' }}</span>@if ($d?->pubblicato_il) <small>pubblicato</small>@endif @if ($inRitardo) <small class="insufficiente">in ritardo</small>@endif

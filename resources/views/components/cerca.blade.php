@props(['utente'])
@use('App\Support\VociMenu')
@use('App\Support\Icone')
{{-- Ricerca veloce (Ctrl+K): filtra le pagine del menu e, per il personale, cerca studenti, classi e docenti. --}}
<div class="modal fade" id="cerca" tabindex="-1" aria-labelledby="cerca-titolo" aria-hidden="true" @can('personale') data-cerca="{{ route('cerca') }}" @else data-cerca="" @endcan>
    <div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title h5" id="cerca-titolo">Cerca</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Chiudi"><x-icona nome="close" classe="icon" /></button></div>
        <div class="modal-body">
            <label class="visually-hidden" for="cerca-testo">Testo da cercare</label>
            <input type="search" id="cerca-testo" class="form-control" autocomplete="off" placeholder="{{ $utente->personale() ? 'Studente, classe, docente o pagina' : 'Pagina del registro' }}">
            <ul class="cerca-esiti" data-persone aria-live="polite"></ul>
            <ul class="cerca-esiti" data-pagine>
                @foreach (VociMenu::per($utente) as $v)
                    @foreach ($v['voci'] ?: [$v['nome'] => $v['url']] as $n => $url)<li><a href="{{ $url }}"><x-icona :nome="Icone::per($n, $v['icona'])" classe="icon-primary icona-voce" />{{ $n }}@if ($v['voci'])<small>{{ $v['nome'] }}</small>@endif</a></li>@endforeach
                @endforeach
            </ul>
            <p class="text-secondary mb-0" data-niente hidden>Nessun risultato.</p>
        </div>
    </div></div>
</div>

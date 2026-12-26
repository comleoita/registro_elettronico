{{-- Avvisi non letti nella testata; l'icona è disegnata qui per valere in ogni tema. --}}
@php($nuovi = \App\Models\Avviso::where('user_id', auth()->id())->whereNull('letto_il')->count())
<a class="campanella" href="{{ route('avvisi.index') }}" title="Avvisi" aria-label="Avvisi: {{ $nuovi === 0 ? 'nessuno da leggere' : $nuovi.' da leggere' }}">
    <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 10a6 6 0 0 1 12 0c0 5 2 6.500 2 6.500H4S6 15 6 10zM10 20a2.200 2.200 0 0 0 4 0"/></svg>
    @if ($nuovi)<span aria-hidden="true">{{ $nuovi > 99 ? '99+' : $nuovi }}</span>@endif
</a>

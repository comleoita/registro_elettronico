@props(['tipo'])
{{-- Disegno di un tipo di gioco: fa da copertina quando non ce n'è una. --}}
<svg viewBox="0 0 120 80" class="disegno-gioco" aria-hidden="true" {{ $attributes }}>
@switch($tipo)
    @case('cruciverba')<path class="p" d="M22 24h16v16H22zM54 24h16v16H54zM86 24h16v16H86zM54 40h16v16H54z"/><path d="M22 24h80v16H22zM38 24v16M54 8v64h16V8zM54 24h16M54 40h16M54 56h16M86 24v16"/>@break
    @case('quiz')<path class="p" d="M34 34h52v13H34z"/><path d="M34 34h52v13H34zM34 53h52v13H34zM34 15h40M34 22h26"/><circle cx="42" cy="40.5" r="2.5"/><circle cx="42" cy="59.5" r="2.5"/>@break
    @case('nascosta')<path class="p" d="M20 32h16v16H20zM68 32h16v16H68z"/><path d="M20 32h16v16H20zM36 32h16v16H36zM52 32h16v16H52zM68 32h16v16H68zM84 32h16v16H84zM20 14h80M20 66h80"/>@break
    @case('parole')<rect class="p" x="14" y="33" width="76" height="13" rx="6.5" transform="rotate(26 52 40)"/><path d="M28 14h.01M44 14h.01M60 14h.01M76 14h.01M92 14h.01M28 31h.01M44 31h.01M60 31h.01M76 31h.01M92 31h.01M28 48h.01M44 48h.01M60 48h.01M76 48h.01M92 48h.01M28 65h.01M44 65h.01M60 65h.01M76 65h.01M92 65h.01" class="punti"/>@break
    @case('sudoku')<path class="p" d="M29 9h20v20H29zM49 29h20v20H49zM69 49h20v20H69z"/><path d="M29 9h60v60H29zM49 9v60M69 9v60M29 29h60M29 49h60"/>@break
    @case('coppie')<rect class="p" x="26" y="14" width="30" height="50" rx="4"/><path d="M41 32l3 5.5 6 1-4.3 4.3 1 6.2-5.7-3-5.7 3 1-6.2-4.3-4.3 6-1z"/><rect x="26" y="14" width="30" height="50" rx="4"/><rect x="64" y="14" width="30" height="50" rx="4"/><path d="M79 32l3 5.5 6 1-4.3 4.3 1 6.2-5.7-3-5.7 3 1-6.2-4.3-4.3 6-1z"/>@break
    @case('differenze')<path class="p" d="M66 54l12-16 9 10 5-5 10 11z"/><path d="M14 18h42v42H14zM64 18h42v42H64zM14 54l14-16 9 10 5-5 14 13M64 54l14-16 9 10 5-5 14 13"/><circle cx="46" cy="28" r="4"/><circle cx="96" cy="28" r="9" stroke-dasharray="3 3"/>@break
    @case('alveare')<path class="p" d="M60 28l10.4 6v12L60 52l-10.4-6V34z"/><path d="M60 28l10.4 6v12L60 52l-10.4-6V34zM49.6 10L60 16v12l-10.4 6-10.4-6V16zM70.4 10l10.4 6v12l-10.4 6L60 28V16zM39.2 28l10.4 6v12l-10.4 6-10.4-6V34zM80.8 28l10.4 6v12l-10.4 6-10.4-6V34zM49.6 46L60 52v12l-10.4 6-10.4-6V52zM70.4 46l10.4 6v12l-10.4 6L60 64V52z"/>@break
    @default<path class="p" d="M26 12h16v16H26zM54 40h16v16H54z"/><path d="M26 12h16v16H26zM54 12h16v16H54zM26 40h16v16H26zM54 40h16v16H54zM45 20h6M48 17v6M31 34h6M59 34h6M62 31v6M45 48h6M76 17h6M76 22h6M76 46h6M76 51h6M88 20h10M88 48h10M34 62v8M62 62v8"/>
@endswitch
</svg>

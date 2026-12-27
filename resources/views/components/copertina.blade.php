@props(['libro'])
{{-- Copertina di un libro; se manca, una disegnata con titolo ed editore. --}}
<div class="libro-copertina">@if ($libro->copertina)<img src="{{ route('libri.copertina', ['libro' => $libro, 'v' => substr(md5($libro->copertina), 0, 8)]) }}" alt="" loading="lazy">@else<div class="libro-finta" style="--tinta:{{ crc32((string) ($libro->isbn ?: $libro->titolo)) % 360 }}" aria-hidden="true"><span>{{ $libro->titolo }}</span><small>{{ $libro->editore }}</small></div>@endif</div>

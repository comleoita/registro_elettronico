{{-- Unico collegamento nella pagina dello scrutinio. --}}
@if (\App\Services\Competenze::prevista($scrutinio))<a class="btn btn-outline-primary btn-sm" href="{{ route('competenze.index', $scrutinio) }}">Certificazione delle competenze</a>@endif
@if (\App\Models\Osservazione::accede(auth()->user(), $scrutinio->classe))<a class="btn btn-outline-primary btn-sm" href="{{ route('osservazioni.riepilogo', [$scrutinio->classe, 'periodo' => $scrutinio->periodo_id]) }}">Osservazioni</a>@endif

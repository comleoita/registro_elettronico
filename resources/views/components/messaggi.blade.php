@if (session('ok'))
    <div class="alert alert-success" role="status">{{ session('ok') }}</div>
@endif
@if (session('credenziali'))
    <div class="alert alert-warning" role="status">
        <p class="mb-1"><strong>Credenziali da consegnare all'interessato</strong> (non saranno più mostrate):</p>
        <p class="mb-0">Nome utente <code>{{ session('credenziali')[0] }}</code> - Password temporanea <code>{{ session('credenziali')[1] }}</code></p>
        @if (session('credenziali')[2] ?? null)<p class="mb-0 mt-1">La stessa password vale per l'account Google <code>{{ session('credenziali')[2] }}</code>.</p>@endif
    </div>
@endif
{{-- Le pagine inesistenti si mostrano senza sessione e quindi senza $errors. --}}
@if (($errors ?? null)?->any())
    <div class="alert alert-danger" role="alert">
        @if ($errors->count() === 1) {{ $errors->first() }} @else
            <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        @endif
    </div>
@endif

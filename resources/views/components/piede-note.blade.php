{{-- Collegamenti in fondo al registro: il sito della scuola e, come chiede la licenza AGPL, il codice sorgente. --}}
@if (app(\App\Services\Sito::class)->attivo()) - <a class="text-reset" href="{{ route('sito.home') }}">Sito della scuola</a>@endif
@if (config('sito.sorgente')) - <a class="text-reset" href="{{ config('sito.sorgente') }}">Codice sorgente (AGPL v3)</a>@endif

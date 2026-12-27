{{-- Votazioni aperte per l'utente; compare anche nella pagina iniziale. --}}
@if ($daVotare->isNotEmpty())<x-scheda titolo="Si vota" class="da-votare"><ul class="lista-destinatari mb-0">
    @foreach ($daVotare as $x)<li class="gap-3"><span><strong>{{ $x->collegio->elezione->titolo }}</strong><br><small>{{ $x->collegio->nome }}, fino alle {{ $x->collegio->elezione->chiude->format('H:i') }} del {{ $x->collegio->elezione->chiude->format('d/m/Y') }}</small></span>@if ($x->collegio->elezione->online())<a class="btn btn-primary" href="{{ route('elezioni.vota', $x) }}">Vota</a>@else<span>Si vota a scuola, al seggio</span>@endif</li>@endforeach
</ul></x-scheda>@endif

<ul class="corsi">
    @foreach ($corsi as $c)
        <li><a @class(['corso', 'corso-chiuso' => $c->archiviato_il]) href="{{ route('corsi.show', $c) }}" style="--tinta: {{ $c->tinta }}">
            <span class="corso-nome">{{ $c->nome }}</span>
            <span class="corso-sotto">{{ $c->sottotitolo }}</span>
            @if ($c->archiviato_il)<span class="corso-nota">Archiviato</span>@elseif ($n = $attese[$c->id] ?? 0)<span class="corso-nota"><strong>{{ $n }}</strong> da correggere</span>@elseif ($n = $scadenze[$c->id] ?? 0)<span class="corso-nota"><strong>{{ $n }}</strong> da fare</span>@endif
        </a></li>
    @endforeach
</ul>

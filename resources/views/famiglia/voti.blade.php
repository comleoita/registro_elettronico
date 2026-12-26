<x-famiglia :alunno="$alunno" :classe="$classe" :sezione="$sezione" :sezioni="$sezioni">
    @foreach ($periodi as $r)<x-scheda :titolo="$r['periodo']->nome">
        @forelse ($r['materie'] as $m)<div class="mb-4"><div class="d-flex justify-content-between border-bottom pb-1 mb-2"><strong>{{ $m['materia']->nome }}</strong><span>Media <strong @class(['insufficiente' => \App\Support\Valutazione::insufficiente($m['media'], $classe->ordine, $m['materia']->tipo)])>{{ \App\Support\Valutazione::mediaTesto($m['media'], $classe->ordine, $m['materia']->tipo) }}</strong></span></div>
            @foreach ($m['voti'] as $v)<div class="mb-1"><x-voto :voto="$v" /> @giorno($v->data) {{ etichetta('tipi_voto', $v->tipo) }}{{ $v->descrizione ? ' - '.$v->descrizione : '' }}{{ $v->peso !== 100 ? " (peso {$v->peso}%)" : '' }}@if ($v->commento)<br><small class="testo-libero">{{ $v->commento }}</small>@endif</div>@endforeach</div>
        @empty<p class="text-secondary mb-0">Nessun voto nel periodo.</p>@endforelse
    </x-scheda>@endforeach
</x-famiglia>

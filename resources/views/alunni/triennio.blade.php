@php
    $classeCredito = $alunno->classe;
    $crediti = $classeCredito ? app(\App\Services\CreditiTriennio::class)->riepilogo($classeCredito, collect([$alunno]), collect())->get($alunno->id) : null;
    $scrive = $crediti && ($gestione || $u->coordina($classeCredito));
@endphp
@if ($scrive)
    <div id="credito"><x-scheda titolo="Credito scolastico degli anni passati">
        <form method="post" action="{{ route('alunni.crediti', $alunno) }}">@csrf @method('put')<div class="row">
            @foreach (range(3, $classeCredito->anno - 1) as $n)
                @php($c = $crediti['anni'][$n] ?? null)
                @if ($c['scrutinio'] ?? false)<div class="col-md-6 mb-4"><strong>{{ \App\Services\CreditiTriennio::ANNI[$n] }}: {{ $c['credito'] }}</strong><br><small class="text-secondary">dallo scrutinio finale</small></div>
                @else<x-campo :nome="'credito['.$n.']'" :etichetta="\App\Services\CreditiTriennio::ANNI[$n]" tipo="number" :min="\App\Services\CreditiTriennio::LIMITI[$n][0]" :max="\App\Services\CreditiTriennio::LIMITI[$n][1]" :valore="$c['credito'] ?? null" :aiuto="'Da '.implode(' a ', \App\Services\CreditiTriennio::LIMITI[$n])" />@endif
            @endforeach
        </div>
        @if (collect($crediti['anni'])->where('scrutinio', true)->count() < $classeCredito->anno - 3)<button class="btn btn-primary btn-sm">Salva i crediti</button>@endif</form>
    </x-scheda></div>
@endif

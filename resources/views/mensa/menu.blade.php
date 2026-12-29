<x-layout titolo="Menu della mensa">
    @if ($settimane > 1)
        <nav aria-label="Settimane del menu" class="mensa-settimane">@for ($s = 1; $s <= $settimane; $s++)<a class="btn btn-sm {{ $s === $settimana ? 'btn-primary' : 'btn-outline-primary' }}" @if ($s === $settimana) aria-current="page" @endif href="{{ route('mensa.menu', ['settimana' => $s]) }}">Settimana {{ $s }}@if ($s === $corrente) (questa)@endif</a>@endfor</nav>
    @endif
    <div class="mensa-menu">
        @foreach ($giorni as $n => $g)
            @php($p = $piatti[$n] ?? null)
            <section class="scheda"><h2 class="h5">{{ ucfirst($g) }}</h2>
                @if ($p)<p class="mb-2">{!! nl2br(e($p->piatti)) !!}</p>@if ($p->allergeni)<p class="small text-secondary mb-0">Allergeni: {{ $p->nomi_allergeni }}</p>@endif
                @else<p class="text-secondary mb-0">Non indicato.</p>@endif
            </section>
        @endforeach
    </div>
    @if ($gestisce)
        <x-pannello titolo="Scrivi il menu di questa settimana">
            <form method="post" action="{{ route('mensa.menu.salva') }}">@csrf @method('put') <input type="hidden" name="settimana" value="{{ $settimana }}">
                @foreach ($giorni as $n => $g)
                    <fieldset class="mb-4"><legend class="h6">{{ ucfirst($g) }}</legend>
                        <div class="row"><x-area :nome="'piatti['.$n.']'" :etichetta="'Piatti di '.$g" :valore="$piatti[$n]->piatti ?? null" maxlength="500" /></div>
                        <div class="scelta-classi" role="group" aria-label="Allergeni di {{ $g }}">@foreach (\App\Models\Mensa\Piatto::ALLERGENI as $k => $nome)<label><input type="checkbox" name="allergeni[{{ $n }}][]" value="{{ $k }}" @checked(in_array($k, $piatti[$n]->allergeni ?? []))> {{ $nome }}</label>@endforeach</div>
                    </fieldset>
                @endforeach
                <button class="btn btn-primary btn-sm">Salva il menu</button>
            </form>
        </x-pannello>
    @endif
</x-layout>

@php
    $titolo = $voce ?: 'Amministrazione trasparente';
    $url = fn ($v) => route('sito.trasparenza', [\Illuminate\Support\Str::slug($v)] + ($storico ? ['storico' => 1] : []));
@endphp
{{-- La legge vuole che i motori di ricerca trovino questa sezione (art. 9 D.Lgs. 33/2013); i documenti scaduti no. --}}
<x-sito.pagina :titolo="$titolo" :privata="(bool) $storico" :percorso="$voce ? array_filter(['Amministrazione trasparente' => route('sito.trasparenza'), $sezione => $sezione !== $voce ? $url($sezione) : null]) : []">
    <x-sito.testata :titolo="$titolo" :testo="$voce ? null : 'Le informazioni che la scuola pubblica ai sensi del D.Lgs. 33/2013.'">@if (auth()->user()?->personale())<a href="{{ url()->current().($storico ? '' : '?storico=1') }}">{{ $storico ? 'Torna ai documenti in pubblicazione' : 'Documenti scaduti' }}</a>@endif</x-sito.testata>
    <div class="container py-4"><div class="row">
        <nav class="col-lg-4 atti-categorie" aria-labelledby="categorie"><h2 id="categorie">Categorie</h2>
            @foreach (config('sito.trasparenza') as $s => [$voci, $scuole])
                @php($n = ($conteggi[$s] ?? 0) + collect($voci)->sum(fn ($v) => $conteggi[$v] ?? 0))
                @if (! $voci)<a href="{{ $url($s) }}" class="atti-sola" @if ($voce === $s) aria-current="page" @endif><span>{{ $s }}</span><span class="conto">{{ $n }}</span></a>
                @else<details @if ($sezione === $s) open @endif><summary><span>{{ $s }}</span><span class="conto">{{ $n }}</span><x-sito.icona nome="expand" /></summary><ul>
                    <li><a href="{{ $url($s) }}" @if ($voce === $s) aria-current="page" @endif><span>Tutta la sezione</span></a></li>
                    @foreach ($voci as $v)<li><a href="{{ $url($v) }}" @if ($voce === $v) aria-current="page" @endif><span>{{ $v }}</span><span class="conto">{{ $conteggi[$v] ?? 0 }}</span></a></li>@endforeach
                </ul></details>@endif
            @endforeach
        </nav>
        <div class="col-lg-8">
            <div class="atti-riuso"><x-sito.icona nome="info-circle" /><p>I dati personali pubblicati si possono riutilizzare solo alle condizioni previste dalla normativa sul riuso dei dati pubblici (direttiva 2003/98/CE e D.Lgs. 36/2006), in termini compatibili con gli scopi per cui sono stati raccolti e registrati (art. 5, par. 1, lett. b, del Regolamento UE 2016/679).</p></div>
            @if ($sezione && ! config('sito.trasparenza')[$sezione][1])<p>Questa sezione non riguarda le istituzioni scolastiche.</p>@endif
            @if ($voce === 'Accesso civico' && impostazione('accessi_pubblicato') === '1')<p><a class="btn btn-outline-primary btn-sm" href="{{ route('accesso-atti.pubblico') }}">Registro degli accessi</a></p>@endif
            @include('sito.parti.atti', ['azione' => url()->current()])
        </div>
    </div></div></x-sito.pagina>

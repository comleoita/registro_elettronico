<x-layout :titolo="$da.' '.$i->nome_anno" :percorso="['Importa da un altro registro' => route('importa.index')]">
    @if ($i->messaggio)<div class="alert alert-warning" role="status">{{ $i->messaggio }}</div>@endif
    @if ($i->stato === 'copia')
        <x-scheda titolo="Copia in corso"><div data-importazione="{{ route('importa.avanza', $i) }}" data-token="{{ csrf_token() }}"><progress class="w-100" aria-label="Copia in corso"></progress><p class="mb-1 mt-2" data-stato role="status">Copia in corso</p>
            <p class="small text-secondary mb-0">Può durare qualche minuto e intanto il registro può essere lento. Se qualcosa non riesce, tutto resta com'era prima.</p></div></x-scheda>
    @elseif ($i->stato === 'finita')
        <div class="alert alert-success" role="status">Importazione finita: i dati fino al {{ $i->fino->format('d/m/Y') }} sono nel registro.</div>
        <div class="row"><div class="col-lg-6"><x-scheda titolo="Copiati"><x-tabella :colonne="['Che cosa', 'Quanti']">@foreach (array_filter($i->risultato['fatti']) as $k => $n)<tr><td>{{ $k }}</td><td>{{ $n }}</td></tr>@endforeach</x-tabella></x-scheda></div>
        <div class="col-lg-6">@if ($i->risultato['saltati'])<x-scheda titolo="Da controllare"><x-tabella :colonne="['Che cosa', 'Quanti']">@foreach ($i->risultato['saltati'] as $k => $n)<tr><td>{{ $k }}</td><td>{{ $n }}</td></tr>@endforeach</x-tabella></x-scheda>@endif
            @if ($i->risultato['tolti'])<x-scheda titolo="Tolti dal registro"><x-tabella :colonne="['Che cosa', 'Quanti']">@foreach ($i->risultato['tolti'] as $k => $n)<tr><td>{{ $k }}</td><td>{{ $n }}</td></tr>@endforeach</x-tabella></x-scheda>@endif</div></div>
        <x-scheda titolo="Che cosa fare adesso"><ul class="mb-0">
            <li>Le password di {{ $da }} non valgono qui: per genitori e studenti prepara le <a href="{{ route('utenti.lettere') }}">lettere con le credenziali</a>, per i docenti crea la password dalla loro scheda.</li>
            <li>Controlla le ore settimanali delle cattedre: {{ $i->provenienza === 'giua' ? 'si contano dall\'orario di giua@school e, se manca, valgono 1.' : 'LAMPSchool non le ha e qui sono tutte a 1.' }}</li>
            <li>Controlla i <a href="{{ route('anagrafica.mancanti') }}">codici fiscali mancanti</a>: sono obbligatori.</li>
            @include('importa.non-copiati')
            @if ($i->copia)<li>La copia del registro com'era prima è sul server: <code class="text-break">{{ $i->copia }}</code></li>@endif
        </ul></x-scheda>
    @else
        <x-scheda :titolo="'Trovati in '.$da">@if ($a['scuola'])<p>{{ $a['scuola'] }}</p>@endif<ul class="row list-unstyled mb-0">@foreach ($a['conteggi'] as $k => $n)<li class="col-6 col-md-4 col-lg-3 mb-2"><strong>{{ $n }}</strong> {{ mb_strtolower($k) }}</li>@endforeach</ul>
            @if (! $a['scrutini'])<div class="alert alert-warning mt-3 mb-0">Nel registro il {{ $i->nome_anno }} ha un numero di periodi diverso da {{ $da }} ({{ $a['periodi'] }}): gli scrutini non si potranno copiare.</div>@endif</x-scheda>
        <form method="post" action="{{ route('importa.scelte', $i) }}">@csrf @method('put')
            <x-scheda titolo="Fino a quale data"><div class="row"><x-campo nome="fino" :etichetta="'Copia da '.$da.' fino al'" tipo="date" :valore="$i->fino" min="{{ $a['anno'] }}-09-01" :max="min(($a['anno'] + 1).'-08-31', today()->format('Y-m-d'))" required /></div>
                <p class="mb-0">Fino a questo giorno compreso valgono i dati di {{ $da }}: quelli già scritti nel registro per l'anno {{ $i->nome_anno }} si cancellano. Dal giorno dopo resta tutto com'è.</p></x-scheda>
            @if ($nuove)<x-scheda titolo="Materie da abbinare"><p>Le altre corrispondono già a quelle del registro.</p><div class="row">@foreach ($nuove as $id => $m)<x-scelta :nome="'materie['.$id.']'" :etichetta="$m['nome']" :opzioni="$materie" :valore="$i->scelte !== null ? ($i->scelte['materie'][$id] ?? null) : $m['proposta']" vuoto="Aggiungi come materia nuova" />@endforeach</div></x-scheda>@endif
            @if ($a['indirizzi'])<x-scheda titolo="Indirizzi di studio"><p>Servono per le materie previste in ogni classe nuova.</p><div class="row">@foreach (array_values($a['indirizzi']) as $n => $x)<x-scelta :nome="'indirizzi['.$n.']'" :etichetta="($x['nome'] ?: etichetta('ordini', $x['ordine'])).' ('.$x['classi'].($x['classi'] === 1 ? ' classe)' : ' classi)')" :opzioni="($indirizzi[$x['ordine']] ?? collect())->pluck('nome', 'id')" :valore="$i->scelte !== null ? ($i->scelte['indirizzi'][$x['ordine'].'|'.$x['nome']] ?? null) : $x['proposta']" vuoto="Nessuno: lo indico dopo" />@endforeach</div></x-scheda>@endif
            @foreach (['docenti' => 'Docenti con lo stesso nome', 'alunni' => 'Studenti con lo stesso nome'] as $t => $titolo)@if ($persone[$t])<x-scheda :titolo="$titolo"><p>Nel registro c'è già qualcuno con questo nome. È la stessa persona?</p><div class="row">@foreach ($persone[$t] as $id => $p)<x-scelta :nome="$t.'['.$id.']'" :etichetta="$p['nome'].($p['nascita'] ? ', '.\Illuminate\Support\Carbon::parse($p['nascita'])->format('d/m/Y') : ', data di nascita non indicata')" :opzioni="array_map(fn ($n) => 'Sì: '.$n, $p['possibili'])" :valore="$i->scelte !== null ? ($i->scelte[$t][$id] ?? null) : (count($p['possibili']) === 1 && ! $p['nascita'] ? array_key_first($p['possibili']) : null)" vuoto="No, è un'altra persona" />@endforeach</div></x-scheda>@endif @endforeach
            @if ($a['esiti'] && $a['scrutini'])<x-scheda titolo="Esiti degli scrutini"><div class="row">@foreach ($a['esiti'] as $id => $e)<x-scelta :nome="'esiti['.$id.']'" :etichetta="$e['nome']" :opzioni="config('registro.esiti')" :valore="$i->scelte !== null ? ($i->scelte['esiti'][$id] ?? null) : $e['proposta']" vuoto="Non copiare questo esito" />@endforeach</div></x-scheda>@endif
            @if ($i->provenienza === 'giua')<x-scheda titolo="Che cosa non si copia"><ul class="mb-0">@include('importa.non-copiati')</ul></x-scheda>@endif
            <button class="btn btn-primary">Continua</button>
        </form>
    @endif
</x-layout>

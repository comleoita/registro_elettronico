@use('App\Services\Sidi\Codici')
@php
    $sezioni = [
        'prenotazione' => ['Codice di prenotazione', 'Cinque caratteri, uno per ogni codice meccanografico. Lo dà il portale quando scegli la trasmissione da un pacchetto locale.'],
        'sede' => ['Sedi', 'Codice della sede sul portale.'],
        'indirizzo' => ['Indirizzi di studio', 'Codice ministeriale di quattro caratteri, per esempio quello del liceo scientifico.'],
        'piano' => ['Piani di studi', 'Codice del quadro orario assegnato alla classe sul portale. Nella primaria non serve.'],
        'materia' => ['Materie', 'Codice ministeriale della disciplina. Se due materie hanno lo stesso codice il file non passa, tranne che per la Disciplina dell\'autonomia.'],
        'stato' => ['Stati e cittadinanze', 'Il portale ha una sua tabella degli Stati, diversa da quella del codice fiscale. Qui ci sono solo quelli dei tuoi studenti.'],
        'scuola' => ['Codice meccanografico delle classi', 'Da scrivere solo se è diverso da quello del plesso o dell\'istituto, per esempio per un indirizzo con un codice suo.'],
    ];
@endphp
<x-layout titolo="Codici del SIDI" :percorso="['Scambio con il SIDI' => route('sidi.index')]">
    <p>Copiali dal portale: li assegna il Ministero e il registro non li può indovinare. Servono solo per i file, non per i prospetti.</p>
    <x-scheda titolo="Dati del pacchetto" id="pacchetto">
        <p class="small text-secondary">Il Ministero li dà al fornitore quando riconosce il programma. Lascia vuoto quello che non hai: il nome del file degli scrutini non è pubblicato e va chiesto insieme alla certificazione.</p>
        <form method="post" action="{{ route('sidi.pacchetto.salva') }}">@csrf @method('put')<div class="row">
            @foreach (Codici::PACCHETTO as $k => $c)<x-campo :nome="$k" :etichetta="$c[0]" :valore="impostazione($k)" col="col-md-6 col-lg-4" :aiuto="['sidi_fornitore' => 'Quattro caratteri', 'sidi_file_scrutini' => 'Numero, TB_ e nome, con .TXT alla fine', 'sidi_autonomia' => 'Può ripetersi nella stessa classe'][$k] ?? 'Otto cifre: anno, mese e giorno'" />@endforeach
        </div><button class="btn btn-primary btn-sm">Salva</button></form>
    </x-scheda>
    @foreach ($sezioni as $tipo => [$nome, $testo])
        @continue(! $voci[$tipo])
        @php($fatti = collect($voci[$tipo])->keys()->filter(fn ($r) => $codici->di($tipo, $r) !== null)->count())
        <x-scheda :titolo="$nome" :id="$tipo">
            <p class="small text-secondary">{{ $testo }} @if ($tipo !== 'scuola')<strong>{{ $fatti }} su {{ count($voci[$tipo]) }}.</strong>@endif</p>
            <form method="post" action="{{ route('sidi.codici.salva') }}">@csrf @method('put')
                <div class="codici-sidi">@foreach ($voci[$tipo] as $rif => $etichetta)@php($k = md5((string) $rif))<div>
                    <label for="{{ $tipo.'-'.$k }}">{{ $etichetta }}</label>
                    <input type="text" id="{{ $tipo.'-'.$k }}" name="codici[{{ $tipo }}][{{ $k }}]" value="{{ old("codici.$tipo.$k", $codici->di($tipo, $rif)) }}" maxlength="{{ Codici::TIPI[$tipo] }}" autocomplete="off" @class(['form-control', 'is-invalid' => $errors->has("codici.$tipo.$k")])>
                </div>@endforeach</div>
                <button class="btn btn-primary btn-sm mt-3">Salva</button></form>
        </x-scheda>
    @endforeach
</x-layout>

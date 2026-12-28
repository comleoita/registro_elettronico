<x-layout :titolo="$edificio->nome.', '.$piano->nome" :percorso="['Disegno della scuola' => route('aule.disegno')]">
    <x-slot:azioni>@foreach ($edificio->piani as $p)<a @class(['btn btn-xs', $p->is($piano) ? 'btn-primary' : 'btn-outline-primary']) @if ($p->is($piano)) aria-current="page" @endif href="{{ route('aule.disegno.piano', $p) }}">{{ $p->nome }}</a>@endforeach</x-slot:azioni>
    <link rel="stylesheet" href="{{ risorsa('css/aule.css') }}">
    <script type="application/json" id="dati-piano">@json($dati)</script>
    <div data-disegno="{{ route('aule.disegno.salva', $piano) }}" data-token="{{ csrf_token() }}">
        <div class="alert alert-danger" role="alert" data-errore hidden></div>
        <div class="cad-barra" role="toolbar" aria-label="Strumenti di disegno">
            @foreach (['scegli' => 'Seleziona', 'rettangolo' => 'Rettangolo', 'poligono' => 'Altra forma', 'porta' => 'Porta'] as $k => $n)<button type="button" class="btn btn-outline-primary btn-xs" data-strumento="{{ $k }}" aria-pressed="false">{{ $n }}</button>@endforeach
            <label for="nuovo-tipo" class="ms-lg-2 mb-0">Disegna</label><select id="nuovo-tipo" data-nuovo-tipo>@foreach (\App\Models\Aule\Spazio::TIPI as $k => $t)<option value="{{ $k }}" @selected($k === ($dati['spazi'] ? 'aula' : 'perimetro'))>{{ $t[0] }}</option>@endforeach</select>
            <button type="button" class="btn btn-outline-primary btn-xs ms-lg-2" data-annulla disabled>Annulla</button><button type="button" class="btn btn-outline-primary btn-xs" data-ripeti disabled>Ripeti</button>
            <button type="button" class="btn btn-primary btn-xs ms-auto" data-salva disabled>Salva</button><small data-stato aria-live="polite">Tutto salvato</small>
        </div>
        <p class="small mb-2" data-aiuto></p>
        <div class="cad"><div>
            <div class="cad-foglio"><svg role="group" aria-label="Disegno di {{ $piano->nome }}. Con Tab passi da uno spazio all'altro, con le frecce lo sposti, con Maiuscole e le frecce lo ridimensioni, con Canc lo elimini."></svg>
                <div class="cad-zoom"><button type="button" class="btn btn-outline-primary btn-xs" data-piu aria-label="Ingrandisci">+</button><button type="button" class="btn btn-outline-primary btn-xs" data-meno aria-label="Riduci">&minus;</button><button type="button" class="btn btn-outline-primary btn-xs" data-adatta aria-label="Mostra tutto il piano" title="Mostra tutto">&#x26F6;</button></div>
                <p class="cad-fonte" data-fonte hidden>{{ \App\Services\Aule\Catasto::FONTE }}</p></div>
            <div class="cad-barra mt-2"><label for="passo" class="mb-0">Griglia</label><select id="passo" data-passo>@foreach (['0.05' => '5 cm', '0.1' => '10 cm', '0.25' => '25 cm', '0.5' => '50 cm', '1' => '1 m'] as $k => $n)<option value="{{ $k }}" @selected($k === '0.1')>{{ $n }}</option>@endforeach</select>
                @if ($edificio->mappa)<div class="form-check mt-0"><input type="checkbox" id="mostra-mappa" data-mostra-mappa checked><label for="mostra-mappa">Mappa</label></div><button type="button" class="btn btn-outline-primary btn-xs" data-strumento="raddrizza" aria-pressed="false">Raddrizza la mappa</button><button type="button" class="btn btn-outline-primary btn-xs" data-strumento="sfondo" aria-pressed="false">Sposta la mappa</button>
                @else<a class="btn btn-outline-primary btn-xs" href="{{ route('aule.disegno.mappa', $edificio) }}">Aggiungi la mappa catastale</a>@endif</div>
            <p class="visually-hidden" aria-live="polite" data-avviso></p>
        </div>
        <div class="cad-lato">
            <section class="scheda" data-pannello hidden aria-label="Spazio scelto">
                <div class="cad-riga"><label for="sp-nome">Nome</label><input id="sp-nome" data-campo="nome" maxlength="60"></div>
                <div class="cad-riga"><label for="sp-tipo">Tipo</label><select id="sp-tipo" data-campo="tipo">@foreach (\App\Models\Aule\Spazio::TIPI as $k => $t)<option value="{{ $k }}">{{ $t[0] }}</option>@endforeach</select></div>
                <div class="cad-riga" data-riga><label for="sp-aula">Aula in elenco</label><select id="sp-aula" data-campo="aula"></select></div>
                <div class="cad-coppia"><div class="cad-riga" data-riga><label for="sp-l">Larghezza (m)</label><input id="sp-l" type="number" step="0.05" min="0.3" data-campo="larghezza"></div><div class="cad-riga" data-riga><label for="sp-h">Profondità (m)</label><input id="sp-h" type="number" step="0.05" min="0.3" data-campo="altezza"></div></div>
                <p>Superficie: <strong data-campo="area"></strong></p>
                <details class="cad-forma mb-3"><summary>Forma</summary><div class="pt-3"><div class="cad-riga"><label for="sp-lato">Lato</label><select id="sp-lato" data-campo="lato"></select></div>
                    <div class="d-flex flex-wrap gap-2 mb-3"><button type="button" class="btn btn-outline-primary btn-xs" data-metti-angolo>Aggiungi un angolo a metà</button><button type="button" class="btn btn-outline-primary btn-xs" data-togli-angolo>Togli l'angolo iniziale</button></div>
                    <div class="cad-riga"><label for="sp-curva">Parete curva: quanto sporge (m)</label><input id="sp-curva" type="number" step="0.1" value="1" data-campo="sporgenza"><small>Con il segno meno rientra.</small></div><button type="button" class="btn btn-outline-primary btn-xs" data-incurva>Incurva il lato</button></div></details>
                <h2 class="h6">Porte</h2><div data-porte></div><button type="button" class="btn btn-link btn-xs p-0 mb-3" data-metti-porta>Aggiungi una porta</button>
                <div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-outline-primary btn-xs" data-duplica>Duplica</button><button type="button" class="btn btn-outline-danger btn-xs" data-elimina>Elimina</button></div>
            </section>
            <p class="text-secondary" data-vuoto>Nessuno spazio scelto.</p>
            <details class="scheda"><summary>Aggiungi con le misure</summary><div class="cad-coppia pt-3"><div class="cad-riga"><label for="mis-w">Larghezza (m)</label><input id="mis-w" type="number" step="0.05" min="0.3" value="8" data-misura-w></div><div class="cad-riga"><label for="mis-h">Profondità (m)</label><input id="mis-h" type="number" step="0.05" min="0.3" value="6" data-misura-h></div></div><button type="button" class="btn btn-outline-primary btn-xs" data-con-misure>Aggiungi</button><small class="d-block mt-2">Il tipo è quello scelto in alto. Si mette accanto allo spazio scelto.</small></details>
            @if ($altri->isNotEmpty())<details class="scheda"><summary>Copia da un altro piano</summary><form data-copia-da class="pt-3"><div class="cad-riga"><label for="copia-piano">Piano</label><select id="copia-piano" name="piano">@foreach ($altri as $a)<option value="{{ route('aule.disegno.copia', $a) }}">{{ $a->nome_completo }}</option>@endforeach</select></div><div class="cad-riga"><label for="copia-cosa">Che cosa</label><select id="copia-cosa" name="cosa"><option value="struttura">Muri, scale, corridoi e servizi</option><option value="tutto">Tutto, anche le aule</option></select></div><button class="btn btn-outline-primary btn-xs">Copia</button></form></details>@endif
            <details class="scheda" open><summary>Spazi del piano</summary><p class="text-secondary mb-0 pt-2" data-nessuno>Ancora nessuno: comincia dal perimetro.</p><ul class="cad-elenco pt-3" data-elenco></ul></details>
            <details class="scheda"><summary>Nome del piano</summary><form method="post" action="{{ route('aule.disegno.piano.aggiorna', $piano) }}" class="pt-3">@csrf @method('put')<div class="cad-riga"><label for="nome-piano">Nome</label><input id="nome-piano" name="nome" value="{{ $piano->nome }}" maxlength="60" required></div><button class="btn btn-outline-primary btn-xs">Salva il nome</button></form><x-azione :url="route('aule.disegno.piano.elimina', $piano)" metodo="delete" conferma="Eliminare il piano con il suo disegno? Non si può annullare. Le aule restano in elenco." classe="btn btn-link btn-xs mt-2 p-0">Elimina il piano</x-azione></details>
        </div></div>
        <template id="riga-porta"><div class="cad-porta"><div><label data-per="data-porta-l" class="visually-hidden">Larghezza della porta in metri</label><input type="number" step="0.05" min="0.5" max="6" data-porta-l data-i></div><div class="form-check m-0"><input type="checkbox" data-porta-esodo data-i><label data-per="data-porta-esodo">Si apre verso l'uscita</label></div><button type="button" class="btn btn-link btn-xs p-0" data-togli-porta data-i>Togli</button></div></template>
    </div>
    <script src="{{ risorsa('js/aule.js') }}" defer></script>
</x-layout>

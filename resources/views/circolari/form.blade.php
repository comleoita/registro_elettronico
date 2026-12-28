@php
    $gestione = auth()->user()->gestione();
    $scelti = collect(old('destinatari', $circolare->exists ? $circolare->regole->map(fn ($r) => $r->gruppo.($r->riferimento_id ? ':'.$r->riferimento_id : ''))->all() : []));
    $nomi = $scelti->mapWithKeys(function ($s) use ($gruppi, $riferimenti) { [$g, $id] = explode(':', $s.':'); $t = $gruppi[$g][1] ?? null; return [$s => ($gruppi[$g][0] ?? $g).($t ? ': '.($riferimenti[$t][(int) $id] ?? '') : '')]; });
    $etichette = ['plesso' => 'Plessi', 'ordine' => 'Ordini di scuola', 'classe' => 'Classi', 'gruppo' => 'Gruppi di classi articolate', 'materia' => 'Materie', 'docente' => 'Docenti', 'alunno' => 'Studenti'];
@endphp
<x-layout :titolo="$circolare->exists ? 'Modifica bozza' : ($gestione ? 'Nuova circolare o comunicazione' : 'Nuova comunicazione')" :percorso="['Circolari' => route('circolari.index')]">
    <form method="post" enctype="multipart/form-data" action="{{ $circolare->exists ? route('circolari.update', $circolare) : route('circolari.store') }}">@csrf @if ($circolare->exists) @method('put') @endif
        <x-scheda titolo="Contenuto"><div class="row">
            <x-scelta nome="tipo" etichetta="Tipo" :opzioni="$gestione ? ['circolare' => 'Circolare', 'comunicazione' => 'Comunicazione'] : ['comunicazione' => 'Comunicazione']" :valore="$circolare->tipo" col="col-md-3" aiuto="Ogni tipo ha la propria numerazione annuale." /><x-campo nome="titolo" etichetta="Oggetto" :valore="$circolare->titolo" maxlength="200" col="col-md-6" required /><x-campo nome="categoria" etichetta="Categoria" :valore="$circolare->categoria" maxlength="60" col="col-md-3" />
            <x-area nome="testo" etichetta="Testo" :valore="$circolare->testo" righe="14" required data-editor />
            <div class="col-md-6 mb-4"><label for="allegati">Allegati (massimo 10 MB ciascuno)</label><input class="form-control" type="file" id="allegati" name="allegati[]" multiple>@foreach ($circolare->exists ? $circolare->allegati : [] as $f)<small class="d-block">Già allegato: {{ $f->nome }}</small>@endforeach</div>
            <x-campo nome="visibile_fino" etichetta="Visibile fino al" tipo="date" :valore="$circolare->visibile_fino" aiuto="Vuoto: sempre visibile." />
            <x-spunta nome="richiede_conferma" etichetta="Richiedi la conferma di lettura" :valore="old('richiede_conferma', $circolare->richiede_conferma)" /><x-spunta nome="richiede_adesione" etichetta="Richiedi l'adesione (sì o no)" :valore="old('richiede_adesione', $circolare->richiede_adesione)" />
        </div></x-scheda>
        <x-scheda titolo="Destinatari"><div data-destinatari>
            <div class="row align-items-start">
                <div class="col-md-5"><div class="form-group"><div class="select-wrapper"><label class="active" for="gruppo">Gruppo</label><select id="gruppo" data-gruppo>@foreach ($gruppi as $k => [$n, $t])<option value="{{ $k }}" data-tipo="{{ $t }}">{{ $n }}</option>@endforeach</select></div></div></div>
                @foreach ($riferimenti as $t => $lista)<div class="col-md-5" data-riferimento="{{ $t }}" hidden><div class="form-group"><div class="select-wrapper"><label class="active" for="rif-{{ $t }}">{{ $etichette[$t] }}</label><select id="rif-{{ $t }}" class="scelta-multipla" multiple size="7">@foreach ($lista as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></div></div></div>@endforeach
                <div class="col-md-2 mt-2"><button type="button" class="btn btn-outline-primary btn-sm" data-aggiungi>Aggiungi</button></div>
            </div>
            <h3 class="h6">Destinatari scelti</h3>
            <ul class="lista-destinatari" data-lista aria-live="polite">@foreach ($nomi as $v => $n)<li><input type="hidden" name="destinatari[]" value="{{ $v }}"><span>{{ $n }}</span><button type="button" class="btn btn-link btn-xs" data-rimuovi>Rimuovi</button></li>@endforeach</ul>
            @isset($gruppi['sito_web'])<p class="small text-secondary mb-0">Con "Al sito web" il testo e gli allegati si leggono anche sul sito della scuola, senza accesso: controlla che non contengano dati personali.</p>@endisset
        </div></x-scheda>
        <div class="d-flex gap-2"><button class="btn btn-primary" name="azione" value="pubblica">Pubblica</button><button class="btn btn-outline-primary" name="azione" value="bozza">Salva come bozza</button></div>
        <p class="small text-secondary mt-3">Il numero progressivo si assegna alla pubblicazione; dopo, il testo non si può più modificare.@if ($gestione && \App\Services\CircolariDaFirmare::attiva()) Le circolari vanno in coda per la firma digitale del dirigente e si pubblicano da sole appena firmate; le comunicazioni si pubblicano subito.@endif</p>
    </form>
</x-layout>

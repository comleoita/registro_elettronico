@php
    $nuova = ! $domanda->exists;
    $tipo = $domanda->tipo;
    $d = $domanda->dati ?? [];
    $righe = match ($tipo) {
        'scelta', 'multipla' => array_values(old('opzioni', array_map(fn ($o) => ['testo' => $o['testo'], 'giusta' => in_array($o['id'], $d['giuste'], true)], $d['opzioni'] ?? []) ?: array_fill(0, 4, ['testo' => '', 'giusta' => false]))),
        'abbina' => array_values(old('coppie', array_map(fn ($s) => ['sinistra' => $s['testo'], 'destra' => array_column($d['destra'], 'testo', 'id')[$d['giuste'][$s['id']]]], $d['sinistra'] ?? []) ?: array_fill(0, 3, ['sinistra' => '', 'destra' => '']))),
        default => [],
    };
    $azione = match (true) { ! $nuova => route('corsi.domande.aggiorna', $domanda), $elemento !== null => route('corsi.domande.salva', $elemento), default => route('corsi.archivio.salva') };
    $titolo = ($nuova ? 'Nuova domanda: ' : 'Modifica domanda: ').mb_strtolower(\App\Models\Corsi\Domanda::TIPI[$tipo]);
@endphp
<x-layout :titolo="$titolo" :percorso="$elemento ? [$elemento->corso->nome => route('corsi.show', $elemento->corso), $elemento->titolo => route('corsi.domande', $elemento)] : ['Classe virtuale' => route('corsi.index'), 'Domande' => route('corsi.archivio')]">
    <x-scheda><form method="post" action="{{ $azione }}">@csrf @unless ($nuova) @method('put') @endunless <input type="hidden" name="tipo" value="{{ $tipo }}"><div class="row">
        <x-area nome="testo" etichetta="Domanda" :valore="$domanda->testo" righe="4" data-editor="breve" required />
        @if (in_array($tipo, ['scelta', 'multipla', 'abbina'], true))
            <fieldset class="col-12 mb-4" data-costruttore><legend class="h6">{{ $tipo === 'abbina' ? 'Coppie giuste' : 'Risposte: '.($tipo === 'scelta' ? 'segna quella giusta' : 'segna tutte quelle giuste') }}</legend>
                <div class="righe-domanda" data-righe>@foreach ($righe as $i => $r)@include('corsi.riga-domanda', ['i' => $i, 'r' => $r])@endforeach</div>
                <template>@include('corsi.riga-domanda', ['i' => '__n__', 'r' => []])</template>
                <button type="button" class="btn btn-outline-primary btn-xs" data-aggiungi-riga>{{ $tipo === 'abbina' ? 'Aggiungi una coppia' : 'Aggiungi una risposta' }}</button>
                <small class="form-text d-block">{{ ['scelta' => 'Le righe vuote non contano.', 'multipla' => 'Ogni scelta sbagliata toglie quanto vale una giusta, senza scendere sotto zero.', 'abbina' => 'Agli studenti le voci di destra arrivano mescolate.'][$tipo] }}</small></fieldset>
        @elseif ($tipo === 'vf')
            <fieldset class="col-12 mb-4"><legend class="h6">La frase è</legend><div class="corso-radio"><label><input type="radio" name="giusta" value="v" @checked(old('giusta', $d['giusta'] ?? '') === 'v') required> Vera</label><label><input type="radio" name="giusta" value="f" @checked(old('giusta', $d['giusta'] ?? '') === 'f')> Falsa</label></div></fieldset>
        @elseif ($tipo === 'breve')
            <x-area nome="accettate" etichetta="Risposte accettate, una per riga" :valore="implode(PHP_EOL, $d['accettate'] ?? [])" righe="3" aiuto="Maiuscole e spazi in più non contano. Gli accenti sì." required />
        @elseif ($tipo === 'numerica')
            <x-campo nome="valore" etichetta="Risposta giusta" :valore="isset($d['valore']) ? \App\Services\CorrezioneQuiz::cifre($d['valore']) : null" required /><x-campo nome="tolleranza" etichetta="Tolleranza" :valore="($d['tolleranza'] ?? 0) ? \App\Services\CorrezioneQuiz::cifre($d['tolleranza']) : null" aiuto="Per esempio 0,1. Vuoto: valore esatto." />
        @else
            <p class="col-12">La risposta aperta la valuta il docente dalla pagina di ogni studente.</p>
        @endif
        <x-campo nome="punti" etichetta="Punti" tipo="number" min="0.25" max="100" step="0.25" :valore="$domanda->punti" col="col-md-3" required />
        <x-area nome="spiegazione" etichetta="Spiegazione" :valore="$domanda->spiegazione" righe="2" col="col-md-9" aiuto="Compare insieme alla risposta giusta." />
        @if (! $elemento)<x-scelta nome="materia_id" etichetta="Materia" :opzioni="$materie" :valore="$domanda->materia_id" vuoto="Nessuna" /><x-spunta nome="condivisa" etichetta="Condividi con i colleghi della materia" :valore="$domanda->condivisa" />
        @elseif ($nuova && auth()->user()->conduceCorsi())<x-spunta nome="in_archivio" etichetta="Salva anche nel mio archivio, per riusarla" col="col-12" />@endif
    </div><button class="btn btn-primary btn-sm">Salva</button></form></x-scheda>
</x-layout>

@php
    $criteri = array_values(old('criteri', $griglia->dati['criteri'] ?: [['nome' => '', 'descrizione' => ''], ['nome' => '', 'descrizione' => ''], ['nome' => '', 'descrizione' => '']]));
    $livelli = array_values(old('livelli', $griglia->dati['livelli']));
@endphp
<x-layout :titolo="$griglia->exists ? $griglia->nome : 'Nuova griglia'" :percorso="['Classe virtuale' => route('corsi.index'), 'Griglie' => route('corsi.griglie')]">
    <x-scheda><form method="post" action="{{ $griglia->exists ? route('corsi.griglie.aggiorna', $griglia) : route('corsi.griglie.salva') }}">@csrf @if ($griglia->exists) @method('put') @endif
        <div class="row"><x-campo nome="nome" etichetta="Nome" :valore="$griglia->nome" maxlength="120" required /></div>
        <fieldset class="mb-4" data-costruttore><legend class="h6">Criteri</legend><div class="righe-domanda" data-righe>@foreach ($criteri as $i => $c)@include('corsi.riga-criterio', ['i' => $i, 'c' => $c])@endforeach</div>
            <template>@include('corsi.riga-criterio', ['i' => '__n__', 'c' => []])</template><button type="button" class="btn btn-outline-primary btn-xs" data-aggiungi-riga>Aggiungi un criterio</button></fieldset>
        <fieldset class="mb-4"><legend class="h6">Livelli e punti</legend><div class="corso-livelli-punti">@foreach ($livelli as $i => $l)<div><input class="form-control" name="livelli[{{ $i }}][nome]" value="{{ $l['nome'] ?? '' }}" maxlength="40" aria-label="Nome del livello {{ $i + 1 }}"><input class="form-control" type="number" name="livelli[{{ $i }}][punti]" value="{{ $l['punti'] ?? '' }}" min="0" max="100" step="0.5" aria-label="Punti del livello {{ $i + 1 }}"></div>@endforeach</div><small class="form-text">Il voto si propone in proporzione ai punti; decidi sempre tu.</small></fieldset>
        <button class="btn btn-primary btn-sm">Salva</button></form></x-scheda>
</x-layout>

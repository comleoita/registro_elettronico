<x-layout :titolo="'Messaggio di '.$m->nome" :percorso="['Messaggi dal sito' => route('messaggi-sito.index')]">
    <x-scheda>
        <dl class="dati-profilo mb-4">
            <div><dt>Modulo</dt><dd>{{ $m->contatto->titolo }}</dd></div>
            @if ($m->argomento)<div><dt>Argomento</dt><dd>{{ $m->argomento }}</dd></div>@endif
            <div><dt>Arrivato il</dt><dd>{{ $m->created_at->format('d/m/Y H:i') }}</dd></div>
            <div><dt>Email</dt><dd>{{ $m->email }}</dd></div>
            @if ($m->telefono)<div><dt>Telefono</dt><dd>{{ $m->telefono }}</dd></div>@endif
        </dl>
        <p>{!! nl2br(e($m->testo)) !!}</p>
        <p class="small text-secondary">Nome ed email sono quelli scritti dal visitatore: nessuno li ha verificati.@if ($m->gestito_il) Gestito il {{ $m->gestito_il->format('d/m/Y') }}{{ $m->gestore ? ' da '.$m->gestore->nominativo : '' }}.@endif</p>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-primary btn-sm" href="mailto:{{ rawurlencode($m->email) }}?subject={{ rawurlencode('Re: '.$m->contatto->titolo) }}">Rispondi per email</a>
            <x-azione :url="route('messaggi-sito.gestito', $m)" metodo="put" :dati="['gestito' => $m->gestito_il ? 0 : 1]" classe="btn btn-outline-primary btn-sm">{{ $m->gestito_il ? 'Riapri' : 'Segna come gestito' }}</x-azione>
            <x-azione :url="route('messaggi-sito.elimina', $m)" metodo="delete" conferma="Eliminare il messaggio per tutti i destinatari?" classe="btn btn-outline-danger btn-sm">Elimina</x-azione>
        </div>
    </x-scheda>
</x-layout>

<x-layout titolo="Cambio del dirigente scolastico" :percorso="['Utenze e credenziali' => route('utenti.index')]">
    <p class="lead">Quando arriva un nuovo dirigente, registralo qui.</p>
    <p>Dirigente attuale: <strong>{{ $attuali->reject(fn ($x) => $corso && $x->is($corso['nuovo']))->pluck('nominativo')->join(', ') ?: 'nessuno' }}</strong></p>
    @if ($corso)
        <x-scheda titolo="In attesa del primo accesso">
            <p><strong>{{ $corso['nuovo']->nominativo }}</strong>, nome utente <code>{{ $corso['nuovo']->username }}</code>. Registrato il {{ $corso['il'] }} da {{ $corso['autore']?->nominativo ?? 'utenza eliminata' }}. Atto di nomina: {{ $corso['atto'] }}.</p>
            <p>Quando entrerà, l'utenza del dirigente precedente si disattiverà da sola.</p>
            <x-azione :url="route('utenti.dirigente.annulla')" conferma="Annullare il cambio? La nuova utenza non potrà entrare." classe="btn btn-outline-danger">Annulla il cambio</x-azione>
        </x-scheda>
    @else
        <x-scheda titolo="Nuovo dirigente">
            <form method="post" action="{{ route('utenti.dirigente.registra') }}" data-conferma="Registrare il nuovo dirigente? Dirigenza e segreteria riceveranno un avviso.">@csrf
                <div class="row">
                    <x-campo nome="cognome" etichetta="Cognome" required maxlength="80" /><x-campo nome="nome" etichetta="Nome" required maxlength="80" />
                    <x-campo nome="codice_fiscale" etichetta="Codice fiscale" maxlength="16" class="text-uppercase" autocomplete="off" required /><x-campo nome="email" etichetta="Email" tipo="email" />
                    <x-campo nome="atto" etichetta="Atto di nomina" required maxlength="160" aiuto="Per esempio: decreto USR n. 1234 del 1° settembre 2027." />
                    @if ($password)<x-campo nome="password_attuale" etichetta="La tua password" tipo="password" required autocomplete="current-password" aiuto="Per confermare che sei tu." />@endif
                </div>
                <button class="btn btn-primary">Registra il nuovo dirigente</button>
            </form>
        </x-scheda>
        <p>Il dirigente precedente resta attivo fino al primo accesso del nuovo, poi la sua utenza si disattiva. Ciò che ha firmato e pubblicato resta.</p>
    @endif
</x-layout>

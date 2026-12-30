@php($u = auth()->user())
<x-layout titolo="Utenze e credenziali">
    <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('utenti.lettere') }}">Lettere con le credenziali</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('utenti.dirigente') }}">Cambio del dirigente</a></x-slot:azioni>
    @php($nuove = ['ata' => \App\Enums\Ruolo::Ata->etichetta()] + ($u->dirigenza() ? ['segreteria' => 'Personale amministrativo', 'dsga' => 'DSGA'] : []) + ($u->dirigente() ? ['vicedirigente' => 'Vicedirigente'] : []))
        <x-pannello titolo="Nuova utenza per il personale"><form method="post" action="{{ route('utenti.store') }}">@csrf<div class="row">
            <x-campo nome="cognome" etichetta="Cognome" required /><x-campo nome="nome" etichetta="Nome" required /><x-campo nome="codice_fiscale" etichetta="Codice fiscale" maxlength="16" class="text-uppercase" autocomplete="off" required /><x-campo nome="email" etichetta="Email" tipo="email" />
            <x-scelta nome="ruolo" etichetta="Ruolo" :opzioni="$nuove" />
            @if ($u->dirigente())<x-scelta nome="docente_id" etichetta="Scheda docente (solo vicedirigente)" :opzioni="$senzaScheda->pluck('nominativo', 'id')" vuoto="Nessuna" aiuto="Se il docente ha già un'utenza, nominalo vicedirigente dalla sua scheda." />@endif
        </div><button class="btn btn-primary btn-sm">Crea utenza</button></form></x-pannello>
    <x-senza-codice />
    <form class="row align-items-end">
        <x-campo nome="q" etichetta="Nome, cognome o nome utente" :valore="request('q')" col="col-md-5" />
        <x-scelta nome="ruolo" etichetta="Ruolo" :opzioni="collect(\App\Enums\Ruolo::cases())->mapWithKeys(fn ($r) => [$r->value => $r->etichetta()])" :valore="request('ruolo')" vuoto="Tutti" col="col-md-4" data-invia /><div class="col-md-3 mb-5"><button class="btn btn-primary btn-sm">Cerca</button></div>
    </form>
    <x-tabella :colonne="['Nominativo', 'Nome utente', 'Ruolo', 'Ultimo accesso', 'Stato', '']" vuoto="Nessuna utenza trovata.">
        @foreach ($utenti as $x)
            @php($puo = $u->dirigente() || ($u->dirigenza() && ! $x->dirigenza()) || (! $x->gestione()))
            <tr><td>{{ $x->nominativo }}</td><td><code>{{ $x->username }}</code>@if ($u->dirigente() && $x->account_scuola)<br><small class="text-secondary">{{ $x->account_scuola }}</small>@endif</td><td>{{ $x->ruolo->etichetta() }}</td><td>{{ $x->ultimo_accesso?->format('d/m/Y H:i') ?? 'mai' }}</td><td>{{ $x->attivo ? 'Attiva' : 'Disattivata' }}</td>
                <td><x-anagrafica :persona="$x" /> @if ($u->dirigente() && $x->attivo && in_array($x->ruolo, \App\Enums\Ruolo::ATA, true))@if ($x->dsga())<x-azione :url="route('utenti.ruolo', $x)" :dati="['ruolo' => 'segreteria']" conferma="Togliere il ruolo di DSGA? Resterà personale amministrativo." classe="btn btn-link btn-xs">Togli DSGA</x-azione>@else<x-azione :url="route('utenti.ruolo', $x)" :dati="['ruolo' => 'dsga']" conferma="Nominare DSGA {{ $x->nominativo }}? Potrà scrivere negli inventari e vedere tutto quello che vede la segreteria." classe="btn btn-link btn-xs">Nomina DSGA</x-azione>@endif @endif @if ($u->dirigente())<button type="button" class="btn btn-link btn-xs" data-modale="#account-scuola" data-dati="{{ json_encode(['azione' => route('utenti.account', $x), 'titolo' => $x->nominativo, 'campi' => ['account_scuola' => $x->account_scuola]]) }}">Account Google</button> @endif @if ($puo && ! $x->is($u))<x-azione :url="route('utenti.reimposta', $x)" :conferma="\App\Services\Credenziali::conferma($x)" classe="btn btn-link btn-xs">Nuova password</x-azione><x-azione :url="route('utenti.attiva', $x)" classe="btn btn-link btn-xs">{{ $x->attivo ? 'Disattiva' : 'Riattiva' }}</x-azione>@if ($u->dirigenza() && $protetti->contains($x->id)) <x-azione :url="route('utenti.azzeraCodice', $x)" conferma="Togliere il codice temporaneo e gli account collegati di questa persona? Fallo solo dopo averla riconosciuta." classe="btn btn-link btn-xs">Azzera codice temporaneo</x-azione> @endif @endif</td></tr>
        @endforeach
    </x-tabella>
    {{ $utenti->links('pagine') }}
    @if ($u->dirigente())<x-modale id="account-scuola" titolo="Account Google" azione="#" metodo="put"><x-campo nome="account_scuola" etichetta="Account Google della scuola" tipo="email" col="col-12" aiuto="Chi usa questa utenza entrerà in questo account Google, se il collegamento è attivo." /></x-modale>@endif
</x-layout>

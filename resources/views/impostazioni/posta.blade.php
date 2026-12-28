@use('App\Services\CaselleInArrivo')
@use('App\Services\Posta')
@use('App\Support\Segreti')
<x-layout titolo="Posta elettronica">
    <p>Le caselle della scuola in un posto solo. I messaggi in arrivo finiscono fra i documenti da protocollare: il registro li legge soltanto, non li cancella e non li sposta. Si parte dai messaggi che arrivano dopo aver acceso la lettura: quelli già presenti si aggiungono da Protocollo, Carica la posta.</p>
    @unless (modulo('protocollo'))<div class="alert alert-info">Il modulo Protocollo è disattivo: le caselle in arrivo non vengono lette. L'invio funziona.</div>@endunless
    @foreach ($caselle as $c => $x)
        @php
            $v = fn ($campo, $altrimenti = null) => impostazione("casella_{$c}_$campo", $altrimenti);
            $s = fn ($campo, $altrimenti = null) => impostazione(Posta::chiave($c, $campo), $altrimenti);
            $gia = 'Già salvata: scrivi solo per sostituirla.';
        @endphp
        <x-scheda :titolo="$x['nome']" id="{{ $c }}">
            <x-slot:azioni><span class="badge {{ $x['arrivo'] ? 'bg-success' : 'bg-secondary' }}">Arrivo {{ $x['arrivo'] ? 'attivo' : 'spento' }}</span><span class="badge {{ $x['uscita'] ? 'bg-success' : 'bg-secondary' }}">Uscita {{ $x['uscita'] ? 'attiva' : 'spenta' }}</span></x-slot:azioni>
            <form method="post" action="{{ route('impostazioni.posta.salva', $c) }}" autocomplete="off">@csrf @method('put')
                <fieldset><legend class="h6 px-0">Posta in arrivo</legend><div class="row">
                    <x-scelta :nome="$c.'[in_tipo]'" etichetta="Protocollo" :opzioni="CaselleInArrivo::PROTOCOLLI" :valore="$v('tipo', 'imap')" col="col-md-3" />
                    <x-campo :nome="$c.'[in_host]'" etichetta="Server" :valore="$v('host')" :placeholder="$c === 'pec' ? 'imaps.pec.esempio.it' : 'imap.esempio.it'" col="col-md-5" />
                    <x-campo :nome="$c.'[in_porta]'" etichetta="Porta" tipo="number" min="1" max="65535" :valore="$v('porta')" placeholder="993 o 995" col="col-md-2" />
                    <x-campo :nome="$c.'[in_cartella]'" etichetta="Cartella" :valore="$v('cartella')" placeholder="INBOX" col="col-md-2" />
                    <x-campo :nome="$c.'[in_utente]'" etichetta="Nome utente" :valore="$v('utente')" autocomplete="off" />
                    <x-campo :nome="$c.'[in_password]'" etichetta="Password" tipo="password" autocomplete="new-password" :aiuto="Segreti::leggi('casella_'.$c.'_password') ? $gia : null" />
                    <x-spunta :nome="$c.'[in_attiva]'" etichetta="Leggi la casella ogni dieci minuti" :valore="$v('attiva') === '1'" col="col-12 mb-3" />
                </div>
                @if ($e = $v('errore'))<p class="text-danger">Ultima lettura non riuscita: {{ $e }}</p>@elseif ($q = $v('letta'))<p class="small text-secondary">Ultima lettura: {{ \Illuminate\Support\Carbon::parse($q)->format('d/m/Y H:i') }}.</p>@endif</fieldset>
                <fieldset><legend class="h6 px-0">Posta in uscita</legend>
                    @if ($c === 'peo')<p class="small">Da qui partono anche gli avvisi e il recupero della password.@if ($x['uscita'] && ! $x['configurata']) Ora si usa il server indicato nel file di configurazione.@endif</p>@endif
                    <div class="row">
                    <x-campo :nome="$c.'[out_host]'" etichetta="Server SMTP" :valore="$s('host')" :placeholder="$c === 'pec' ? 'smtps.pec.esempio.it' : 'smtp.esempio.it'" col="col-md-5" />
                    <x-campo :nome="$c.'[out_porta]'" etichetta="Porta" tipo="number" min="1" max="65535" :valore="$s('porta')" placeholder="587 o 465" col="col-md-2" />
                    <x-scelta :nome="$c.'[out_protezione]'" etichetta="Protezione" :opzioni="Posta::PROTEZIONI" :valore="$s('protezione', $c === 'pec' ? 'ssl' : 'starttls')" col="col-md-5" />
                    <x-campo :nome="$c.'[out_mittente]'" etichetta="Indirizzo del mittente" tipo="email" :valore="$s('mittente')" col="col-md-4" />
                    <x-campo :nome="$c.'[out_utente]'" etichetta="Nome utente" :valore="$s('utente')" autocomplete="off" col="col-md-4" />
                    <x-campo :nome="$c.'[out_password]'" etichetta="Password" tipo="password" autocomplete="new-password" :aiuto="Segreti::leggi(Posta::chiave($c, 'password')) ? $gia : null" col="col-md-4" />
                </div></fieldset>
                <fieldset><legend class="h6 px-0">Risposte automatiche a chi scrive</legend><div class="row">
                    @if ($c === 'peo')<x-spunta nome="peo[conferma_ricezione]" etichetta="Conferma di avvenuta ricezione" :valore="$v('conferma_ricezione') === '1'" col="col-12" />@endif
                    <x-spunta :nome="$c.'[conferma_protocollo]'" etichetta="Conferma di avvenuto protocollo, con numero e data" :valore="$v('conferma_protocollo') === '1'" col="col-12" />
                </div>@if ($c === 'pec')<p class="small text-secondary mt-2 mb-0">La ricezione è già attestata dalla ricevuta di consegna della PEC.</p>@endif</fieldset>
                <button class="btn btn-primary btn-sm mt-3">Salva</button>
            </form>
            @if ($x['arrivo'] || $x['uscita'])<div class="d-flex flex-wrap gap-2 mt-3">
                @if ($x['arrivo'])<x-azione :url="route('impostazioni.posta.arrivo', $c)" classe="btn btn-outline-primary btn-sm">Prova l'arrivo</x-azione>@endif
                @if ($x['uscita'])<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#prova-invio" data-dati="{{ json_encode(['azione' => route('impostazioni.posta.invio', $c), 'titolo' => 'Prova di invio: '.$x['nome']]) }}">Prova l'invio</button>@endif
            </div>@endif
        </x-scheda>
    @endforeach
    <x-modale id="prova-invio" titolo="Prova di invio" azione="#" salva="Invia la prova"><x-campo nome="destinatario" etichetta="Destinatario" tipo="email" :valore="auth()->user()->email" col="col-12" required /></x-modale>
</x-layout>

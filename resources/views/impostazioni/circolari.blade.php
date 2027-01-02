<x-layout titolo="Circolari">
    <x-scheda titolo="Firma digitale"><form method="post" action="{{ route('impostazioni.circolari') }}">@csrf @method('put')
        @if (! $possibile)<div class="alert alert-warning">Servono i moduli Firma digitale e Protocollo, e {{ modulo('firma') ? 'il protocollo è disattivo' : 'la firma è disattiva' }}: si attivano da <a href="{{ route('impostazioni.moduli') }}">Moduli del registro</a>.</div>
        @elseif (! $dirigente?->fiscale())<div class="alert alert-warning">Manca il codice fiscale del dirigente: serve per riconoscere la sua firma. Si aggiunge da <a href="{{ route('utenti.index') }}">Utenze e credenziali</a>.</div>@endif
        <div class="row"><x-spunta nome="circolari_firma" etichetta="Metti le circolari in coda per la firma digitale del dirigente" :valore="impostazione('circolari_firma') === '1'" aiuto="Appena firmate si pubblicano da sole. Vale per tutte le circolari, chiunque le scriva; le comunicazioni si pubblicano subito." col="col-12" /></div>
        <ul class="small text-secondary mt-3">
            <li>Premendo "Pubblica" la circolare riceve numero e protocollo e va in coda fra i documenti da firmare del dirigente.</li>
            <li>Appena è firmata si pubblica da sola e partono gli avvisi. Fino ad allora la vedono solo dirigenza e segreteria.</li>
            <li>Se il dirigente la rifiuta, torna una bozza con il motivo e il suo protocollo viene annullato.</li>
            <li>La firma è sul testo della circolare. Gli allegati si protocollano insieme, senza firma.</li>
        </ul>
        @if ($inFirma)<p>{{ $inFirma === 1 ? 'Una circolare è in coda' : "$inFirma circolari sono in coda" }}: anche se togli l'opzione, vanno firmate oppure ritirate.</p>@endif
        <button class="btn btn-primary btn-sm">Salva</button>
    </form></x-scheda>
</x-layout>

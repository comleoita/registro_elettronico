<x-layout titolo="Codici e uffici" :percorso="['Protocollo' => route('protocollo.index'), 'Impostazioni' => route('protocollo.impostazioni.index')]">
    <form method="post" action="{{ route('protocollo.impostazioni.dati') }}">@csrf @method('put')
        <x-scheda><div class="row"><x-campo nome="aoo" etichetta="Codice AOO" :valore="impostazione('protocollo_aoo')" maxlength="7" col="col-md-4" aiuto="Serve per la segnatura XML, insieme al codice IPA che si scrive in Impostazioni, Istituto." />
            <x-campo nome="uffici" etichetta="Uffici a cui si assegnano i documenti" :valore="impostazione('protocollo_uffici') ?: config('protocollo.uffici')" maxlength="500" col="col-12" aiuto="Separati da virgola." />
            <x-campo nome="giorni" etichetta="Giorni lavorativi per registrare" tipo="number" min="1" max="30" :valore="impostazione('protocollo_giorni', '3')" col="col-md-4" required aiuto="Oltre questi giorni dall'arrivo il registro avvisa e chiede il motivo del ritardo." /></div>
            <button class="btn btn-primary btn-sm">Salva</button></x-scheda>
    </form>
    <p>Le caselle da cui arrivano i documenti, ordinaria e PEC, si collegano in <a href="{{ route('impostazioni.posta') }}">Posta elettronica</a>.</p>
</x-layout>

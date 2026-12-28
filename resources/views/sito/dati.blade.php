@php
    use App\Services\SitoAperto;
    $atti = modulo('protocollo');
@endphp
<x-sito.pagina titolo="Dati aperti" descrizione="Feed, calendario e dati del sito in formati leggibili da altri programmi."><x-sito.testata titolo="Dati aperti" testo="Le informazioni pubbliche di questo sito, in formati che altri programmi leggono da soli. Non serve registrarsi." />
<div class="container py-4">@include('sito.parti.aperti')
    <section class="sito-sezione"><h2>Come si leggono i dati</h2><ul>
        <li>Gli elenchi hanno 50 elementi per pagina: l'indirizzo della pagina seguente è in <code>successiva</code>.</li>
        <li>Con <code>?modificati_dal=2027-01-31</code> arrivano solo le novità da quel giorno.</li>
        <li>Per i contenuti si può scegliere il tipo, per esempio <code>?tipo=notizia</code>. Tipi: {{ implode(', ', SitoAperto::tipiInBlocco()) }}.</li>
        <li>Le date seguono il formato ISO 8601; i testi sono in HTML.</li>
    </ul><p>I dati personali pubblicati si possono riutilizzare solo alle condizioni previste dalle norme sulla protezione dei dati.</p></section>
</div></x-sito.pagina>

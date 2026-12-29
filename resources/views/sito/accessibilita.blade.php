@php($email = impostazione('sito_accessibilita_email') ?: impostazione('istituto_email'))
<x-sito.pagina titolo="Segnala un problema di accessibilità" descrizione="Come segnalare alla scuola una pagina o un documento che non riesci a usare."><x-sito.testata titolo="Segnala un problema di accessibilità" testo="Se non riesci a leggere o usare una pagina, un documento o un servizio di questo sito, diccelo." />
<div class="container py-4"><div class="sito-testo">
    <h2>Come fare</h2>
    @if ($email)<p>Scrivi a <a href="mailto:{{ $email }}?subject={{ rawurlencode('Accessibilità del sito') }}">{{ $email }}</a>@if ($x = impostazione('istituto_telefono')) o telefona al numero <a href="tel:{{ preg_replace('/[^\d+]/', '', $x) }}">{{ $x }}</a>@endif. Indica:</p>
    @else<p>Contatta la scuola. Indica:</p>@endif
    <ul><li>l'indirizzo della pagina o il nome del documento;</li><li>che cosa non funziona;</li><li>se vuoi, il dispositivo, il programma o l'ausilio che usi.</li></ul>
    <p>Puoi anche chiedere che un'informazione ti sia data in un formato accessibile. La scuola risponde entro 30 giorni.</p>
    <h2>Se la risposta non arriva o non basta</h2>
    <p>Puoi rivolgerti al <a href="https://www.agid.gov.it/it/agenzia/difensore-civico-il-digitale">Difensore civico per il digitale</a>, presso l'Agenzia per l'Italia Digitale.</p>
    @if (impostazione('sito_accessibilita') || impostazione('sito_obiettivi'))<h2>Documenti</h2><ul>@if ($x = impostazione('sito_accessibilita'))<li><a href="{{ $x }}">Dichiarazione di accessibilità</a></li>@endif @if ($x = impostazione('sito_obiettivi'))<li><a href="{{ $x }}">Obiettivi di accessibilità</a></li>@endif</ul>@endif
</div></div></x-sito.pagina>

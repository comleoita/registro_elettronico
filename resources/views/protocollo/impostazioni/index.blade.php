<x-layout titolo="Protocollo">
    @include('protocollo.nav')
    <ul class="scorciatoie">
        @foreach (['documenti' => ['documenti', 'Documenti del registro', 'Quali prendono il numero da soli'], 'titolario' => ['indirizzi', 'Titolario', 'Classificazione e tempi di conservazione'], 'rubrica' => ['utenze', 'Rubrica e modelli', 'Mittenti, destinatari e registrazioni ripetute'], 'conservazione' => ['archivio-registri', 'Registri e conservazione', 'Registro giornaliero, emergenza, pacchetti']] + (auth()->user()->gestione() ? ['scarti' => ['archivio-registri', 'Scarto', 'Documenti da eliminare a fine conservazione']] : []) + (auth()->user()->dirigenza() ? ['timbro' => ['protocollo', 'Timbro sui PDF', 'Posizione, colore e codici di verifica'], 'dati' => ['notifiche', 'Codici e uffici', 'Codice AOO e uffici a cui assegnare'], 'servizi' => ['impostazioni', 'Servizi esterni', 'Marca temporale, sigillo e conservatore'], 'persone' => ['accessi', 'Chi lavora al protocollo', 'Permesso per altre persone']] : []) as $r => [$icona, $n, $t])
            <li><a href="{{ route("protocollo.impostazioni.$r") }}"><x-icona :nome="$icona" classe="icon-primary" /><strong>{{ $n }}</strong><span>{{ $t }}</span></a></li>
        @endforeach
        <li><a href="{{ route('protocollo.impostazioni.manuale') }}"><x-icona nome="modelli" classe="icon-primary" /><strong>Manuale di gestione</strong><span>Scarica la bozza da completare</span></a></li>
    </ul>
    @php($manuale = \App\Models\Modello::predefinito('manuale_protocollo'))
    <p class="small text-secondary">La scuola deve adottare e pubblicare il manuale di gestione. @if (auth()->user()->gestione())Il testo si completa in <a href="{{ route('modelli.edit', $manuale) }}">Modelli dei documenti</a>.@endif</p>
</x-layout>

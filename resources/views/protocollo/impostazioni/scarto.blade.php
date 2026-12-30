@php($dirige = auth()->user()->dirigenza())
<x-layout :titolo="'Proposta di scarto n. '.$s->id" :percorso="['Protocollo' => route('protocollo.index'), 'Scarto' => route('protocollo.impostazioni.scarti')]">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('protocollo.impostazioni.scarti.elenco', $s) }}">Elenco in PDF</a>
        @if ($dirige && $s->stato === 'proposta' && $incluse)<button type="button" class="btn btn-primary btn-sm" data-modale="#modale-invia">Annota la richiesta</button>@endif
        @if ($dirige && $s->stato === 'inviata')<button type="button" class="btn btn-primary btn-sm" data-modale="#modale-autorizza">Annota l'autorizzazione</button>@endif
        @if ($dirige && $s->stato === 'autorizzata')<button type="button" class="btn btn-danger btn-sm" data-modale="#modale-esegui">Elimina i file</button>@endif</x-slot:azioni>
    <x-scheda><dl class="row mb-0"><dt class="col-sm-4">Stato</dt><dd class="col-sm-8">{{ \App\Models\Protocollo\Scarto::STATI[$s->stato] }}</dd>
        <dt class="col-sm-4">Documenti da scartare</dt><dd class="col-sm-8">{{ $incluse }}, registrati fino al {{ $s->fino_a }}</dd>
        @if ($s->inviata_il)<dt class="col-sm-4">Richiesta inviata</dt><dd class="col-sm-8">{{ $s->inviata_il->format('d/m/Y') }}</dd>@endif
        @if ($s->autorizzata_il)<dt class="col-sm-4">Autorizzazione</dt><dd class="col-sm-8">{{ $s->autorizzazione }}, {{ $s->autorizzata_il->format('d/m/Y') }}</dd>@endif
        @if ($s->verbale)<dt class="col-sm-4">Verbale</dt><dd class="col-sm-8"><a href="{{ route('protocollo.show', $s->verbale) }}">Protocollo {{ $s->verbale->numero_completo }}</a></dd>@endif</dl>
        @if ($dirige && in_array($s->stato, ['proposta', 'inviata', 'autorizzata'], true))<x-azione :url="route('protocollo.impostazioni.scarti.avanza', [$s, 'annulla'])" conferma="Annullare la proposta? Nessun documento viene toccato." classe="btn btn-link btn-sm px-0">Annulla la proposta</x-azione>@endif</x-scheda>
    <x-tabella :colonne="['Protocollo', 'Oggetto', 'Titolario', 'Da conservare', '']" vuoto="Nessun documento.">@foreach ($righe as $x)
        @php($r = $x->registrazione)
        <tr @class(['text-secondary' => $x->esclusa])><td><a href="{{ route('protocollo.show', $r) }}">{{ $r->numero_completo }}</a></td><td>{{ $r->vede(auth()->user()) ? $r->oggetto : 'Riservato' }}@if ($x->esclusa)<small class="d-block">Non si scarta: {{ $x->esclusa }}</small>@endif</td><td>{{ $r->voce?->codice }}</td><td>{{ \App\Models\Protocollo\Voce::anni($r->conservazione) }}</td>
            <td>@if ($s->stato === 'proposta')@if ($x->esclusa)<x-azione :url="route('protocollo.impostazioni.scarti.riga', $x)" metodo="put" :dati="['rimetti' => 1]" classe="btn btn-link btn-xs">Rimetti</x-azione>@else<button type="button" class="btn btn-link btn-xs" data-modale="#modale-togli" data-dati="{{ json_encode(['azione' => route('protocollo.impostazioni.scarti.riga', $x)]) }}">Conserva</button>@endif @endif</td></tr>
    @endforeach</x-tabella>
    {{ $righe->links() }}
    <x-modale id="modale-togli" titolo="Conserva ancora" azione="#" metodo="put"><x-campo nome="motivo" etichetta="Motivo" maxlength="300" col="col-12" required /></x-modale>
    @if ($dirige)
        <x-modale id="modale-invia" titolo="Richiesta alla Soprintendenza" :azione="route('protocollo.impostazioni.scarti.avanza', [$s, 'invia'])"><div class="col-12"><p>Manda l'elenco in PDF alla Soprintendenza archivistica della regione, poi annota qui la data. Da quel momento l'elenco non cambia più.</p></div><x-campo nome="inviata_il" etichetta="Inviata il" tipo="date" :valore="today()" col="col-12" required /></x-modale>
        <x-modale id="modale-autorizza" titolo="Autorizzazione" :azione="route('protocollo.impostazioni.scarti.avanza', [$s, 'autorizza'])"><x-campo nome="autorizzazione" etichetta="Numero ed ente" maxlength="300" col="col-12" required /><x-campo nome="autorizzata_il" etichetta="Data" tipo="date" col="col-12" required /></x-modale>
        <x-modale id="modale-esegui" titolo="Elimina i file" :azione="route('protocollo.impostazioni.scarti.avanza', [$s, 'esegui'])" salva="Elimina per sempre"><div class="col-12"><p>I file di {{ $incluse }} protocolli si eliminano per sempre dal protocollo. Vanno eliminati anche dalle copie di sicurezza, dalla carta e presso il conservatore.</p></div><x-campo nome="modalita" etichetta="Come si eliminano gli originali" maxlength="500" col="col-12" required aiuto="Per esempio: file cancellati dal registro, carta consegnata alla ditta incaricata del macero." /><x-spunta nome="conferma" etichetta="Ho l'autorizzazione e confermo l'eliminazione" col="col-12" /></x-modale>
    @endif
</x-layout>

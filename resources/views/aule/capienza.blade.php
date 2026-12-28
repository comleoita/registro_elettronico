<x-layout titolo="Aule e capienza" :percorso="['Aule e spazi' => route('aule.index')]">
    <link rel="stylesheet" href="{{ risorsa('css/aule.css') }}">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('orario.aule.index') }}">Modifica i locali</a></x-slot:azioni>
    <p>Per le aule disegnate il registro propone i posti in base alla superficie. La capienza la decide la scuola, con chi si occupa della sicurezza.</p>
    <x-pannello titolo="Nuova aula" :aperto="$aule->isEmpty()"><form method="post" action="{{ route('aule.capienza.crea') }}">@csrf<div class="row"><x-campo nome="nome" etichetta="Nome" maxlength="60" col="col-md-4" required /><x-scelta nome="tipo" etichetta="Tipo" :opzioni="config('registro.tipi_aula')" col="col-md-3" /><x-scelta nome="sede" etichetta="Plesso" :opzioni="$plessi" vuoto="Non indicato" col="col-md-3" /><x-campo nome="posti" etichetta="Posti" tipo="number" min="1" max="1000" col="col-md-2" /></div><button class="btn btn-primary btn-sm">Aggiungi</button></form></x-pannello>
    @can('dirigenza')<x-pannello titolo="Come si calcola la proposta"><form method="post" action="{{ route('aule.capienza.regole') }}">@csrf @method('put')<div class="row">
        <x-campo nome="mq" etichetta="Metri quadri per alunno" tipo="number" step="0.01" min="0.8" max="10" :valore="$regole['mq']" col="col-md-4" required aiuto="Riferimento del D.M. 18/12/1975: 1,80 fino alla secondaria di primo grado, 1,96 nel secondo grado." />
        <x-campo nome="persone" etichetta="Persone al massimo in un'aula" tipo="number" min="10" max="60" :valore="$regole['persone']" col="col-md-4" required aiuto="26 per il D.M. 26/8/1992, adulti compresi." />
        <x-campo nome="adulti" etichetta="Di cui adulti" tipo="number" min="1" max="5" :valore="$regole['adulti']" col="col-md-4" required />
        <x-spunta nome="dichiarazione" etichetta="C'è la dichiarazione del titolare dell'attività" :valore="$regole['dichiarazione']" col="col-12 mb-3" aiuto="Serve per superare 26 persone in un'aula (D.M. 26/8/1992, punto 5)." /></div><button class="btn btn-primary btn-sm">Salva</button></form></x-pannello>@endcan
    @if ($aule->isNotEmpty())
    <form method="post" action="{{ route('aule.capienza.salva') }}" data-capienza>@csrf @method('put')
        <x-tabella :colonne="['Aula', 'Superficie', 'Proposta', 'Posti', 'Senza scale', 'Classe di quest\'anno']">
            @foreach ($aule as $a) @php($p = $proposte[$a->id])<tr>
                <th scope="row">{{ $a->nome }}@if ($a->spazio)<br><small class="fw-normal">{{ $a->spazio->piano->nome_completo }}</small>@elseif ($a->sede)<br><small class="fw-normal">{{ $a->sede }}</small>@endif</th>
                <td>{{ $a->spazio ? \App\Services\Aule\Geometria::numero($a->spazio->area).' m²' : 'Da disegnare' }}</td>
                <td>@if ($p)<strong data-proposta="{{ $p['posti'] }}">{{ $p['posti'] }}</strong><br><small>{{ $p['perche'] }}</small>@else – @endif</td>
                <td><label class="visually-hidden" for="posti-{{ $a->id }}">Posti di {{ $a->nome }}</label><input class="form-control" id="posti-{{ $a->id }}" style="width: 6rem" type="number" min="1" max="1000" name="posti[{{ $a->id }}]" value="{{ old("posti.$a->id", $a->posti) }}">@if ($a->capienza_confermata_il)<small>Confermati il {{ $a->capienza_confermata_il->format('d/m/Y') }}</small>@endif</td>
                <td><label class="visually-hidden" for="acc-{{ $a->id }}">{{ $a->nome }} si raggiunge senza scale</label><select class="form-select" id="acc-{{ $a->id }}" name="accessibile[{{ $a->id }}]"><option value="">{{ $a->accessibile === null && $a->raggiungibile() !== null ? ($a->raggiungibile() ? 'Sì, dal disegno' : 'No, dal disegno') : 'Dal disegno' }}</option><option value="1" @selected($a->accessibile === true)>Sì</option><option value="0" @selected($a->accessibile === false)>No</option></select></td>
                <td>@foreach ($a->classi as $c){{ $c->nome }}, {{ $alunni[$c->id] ?? 0 }} alunni @if ($a->posti && ($alunni[$c->id] ?? 0) > $a->posti)<span class="badge bg-danger">Oltre i posti</span>@endif<br>@endforeach</td></tr>@endforeach
        </x-tabella>
        <button class="btn btn-primary btn-sm">Conferma le capienze</button>@if ($proposte->filter()->isNotEmpty()) <button type="button" class="btn btn-outline-primary btn-sm" data-usa-proposte>Riporta tutte le proposte</button>@endif
    </form>
    <script src="{{ risorsa('js/aule.js') }}" defer></script>
    @endif
</x-layout>

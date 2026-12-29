<x-layout :titolo="$m->nome" :percorso="['Minisiti' => route('gestione-minisiti.index')]">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('minisito', $m->slug) }}">{{ $m->visibile() ? 'Apri il minisito' : 'Anteprima' }}</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('gestione-minisiti.nuovo', [$m, 'pagina']) }}">Nuova pagina</a> @if ($m->giornalino())<a class="btn btn-outline-primary btn-sm" href="{{ route('gestione-minisiti.nuovo', [$m, 'numero']) }}">Nuovo numero</a>@endif <a class="btn btn-primary btn-sm" href="{{ route('gestione-minisiti.nuovo', [$m, 'notizia']) }}">{{ $m->giornalino() ? 'Nuovo articolo' : 'Nuova notizia' }}</a></x-slot:azioni>
    @include('minisiti.gestione.nav')
    <div @class(['alert', $m->visibile() ? 'alert-success' : 'alert-warning'])><div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <span>@if ($m->sospeso)<strong>Il minisito è sospeso</strong> da chi gestisce il sito della scuola.@elseif ($m->visibile())<strong>Il minisito è in linea</strong> all'indirizzo {{ $m->canonico() }}@else<strong>Il minisito è in bozza:</strong> lo vede solo chi lo cura.@endif</span>
        <span class="d-flex flex-wrap gap-2">@if ($amministra)<x-azione :url="route('gestione-minisiti.stato', $m)" metodo="put" :dati="['stato' => $m->stato === 'pubblicato' ? 'bozza' : 'pubblicato']" :conferma="$m->stato === 'pubblicato' ? 'Togliere il minisito dalla linea? I visitatori non lo troveranno più.' : 'Mettere in linea il minisito? Lo vedrà chiunque.'" :classe="$m->stato === 'pubblicato' ? 'btn btn-outline-primary btn-sm' : 'btn btn-primary btn-sm'">{{ $m->stato === 'pubblicato' ? 'Riporta in bozza' : 'Metti in linea' }}</x-azione>@endif
            @if ($web)<x-azione :url="route('gestione-minisiti.sospendi', $m)" metodo="put" :dati="['sospeso' => $m->sospeso ? 0 : 1]" :conferma="$m->sospeso ? 'Togliere la sospensione?' : 'Sospendere il minisito? Non sarà visibile e nessuno dei suoi amministratori potrà rimetterlo in linea.'" classe="btn btn-outline-primary btn-sm">{{ $m->sospeso ? 'Togli la sospensione' : 'Sospendi' }}</x-azione>@endif</span>
    </div></div>
    @if (! $pubblica)<p>Prepari bozze e modifiche: le pubblica un amministratore del minisito, che riceve un avviso.</p>@endif
    <x-tabella :colonne="['Titolo', 'Tipo', 'Stato', 'Ultima modifica']" vuoto="Nessun contenuto.">
        @foreach ($contenuti as $c)<tr>
            <td><a href="{{ route('gestione-minisiti.contenuti.modifica', [$m, $c]) }}">{{ $c->titolo }}</a></td>
            <td>{{ $c->tipo('nome') }}@if ($c->rubrica)<br><span class="small text-secondary">{{ $c->rubrica['nome'] }}{{ $c->in_evidenza ? ', in evidenza' : '' }}</span>@endif</td>
            <td>@if ($c->proposta)<span class="badge bg-warning">Modifiche da approvare</span>@elseif ($c->stato === 'da_approvare')<span class="badge bg-warning">Da approvare</span>@else{{ $c->inLinea() ? 'In linea' : 'Bozza' }}@endif</td>
            <td>{{ $c->updated_at->format('d/m/Y H:i') }}<br><span class="small text-secondary">{{ ($c->proponente ?? $c->redattore)?->nominativo }}</span></td>
        </tr>@endforeach
    </x-tabella>
    @if ($cestino->isNotEmpty())<details class="scheda pannello"><summary>Cestino ({{ $cestino->count() }})</summary><ul class="da-fare mt-3">@foreach ($cestino as $c)<li class="d-flex justify-content-between gap-3"><span>{{ $c->titolo }}</span><x-azione :url="route('gestione-minisiti.contenuti.ripristina', [$m, $c])">Ripristina</x-azione></li>@endforeach</ul></details>@endif
    @if ($web)<x-azione :url="route('gestione-minisiti.elimina', $m)" metodo="delete" conferma="Eliminare il minisito? Non sarà più visibile; potrai ripristinarlo dall'elenco dei minisiti." classe="btn btn-outline-danger btn-sm">Elimina il minisito</x-azione>@endif
</x-layout>

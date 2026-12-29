@php($u = auth()->user())
<x-layout titolo="Obiettivi di apprendimento" :percorso="['Scrutini' => route('scrutini.index')]">
    @if ($u->dirigenza())<x-slot:azioni><x-azione :url="route('scrutini.obiettivi.attiva')" metodo="put" :dati="['attivi' => $attivi ? 0 : 1]" :classe="$attivi ? 'btn btn-outline-primary btn-sm' : 'btn btn-primary btn-sm'">{{ $attivi ? 'Togli dalle pagelle' : 'Riporta nelle pagelle' }}</x-azione></x-slot:azioni> @endif
    <p>{{ $attivi ? 'Gli obiettivi scritti qui compaiono nel documento di valutazione della primaria.' : 'Gli obiettivi non compaiono ancora nelle pagelle: la scelta è della dirigenza.' }} Riportarli è facoltativo e non hanno un giudizio proprio (art. 3, comma 3, O.M. 3/2025).</p>
    <ul class="nav nav-tabs mb-4">@foreach (range(1, 5) as $n)<li class="nav-item"><a @class(['nav-link', 'active' => $n === $anno]) @if ($n === $anno) aria-current="page" @endif href="{{ route('scrutini.obiettivi', ['anno' => $n]) }}">Classi {{ ['prime', 'seconde', 'terze', 'quarte', 'quinte'][$n - 1] }}</a></li>@endforeach</ul>
    <x-tabella :colonne="['Disciplina', 'Valutazione intermedia', 'Valutazione finale', '']" vuoto="Nessuna disciplina per queste classi.">
        @foreach ($materie as $m)@php($o = $scritti[$m->id] ?? null)
            <tr><td><strong>{{ $m->nome }}</strong></td>
                <td>@if ($r = $o?->del(false))<ul class="mb-0 ps-3">@foreach ($r as $t)<li>{{ $t }}</li>@endforeach</ul>@else<span class="text-secondary">Da scrivere</span>@endif</td>
                <td>@if ($o && blank($o->finali))<span class="text-secondary">Gli stessi</span>@elseif ($r = $o?->del(true))<ul class="mb-0 ps-3">@foreach ($r as $t)<li>{{ $t }}</li>@endforeach</ul>@endif</td>
                <td class="text-end">@if ($servizio->scrive($u, $m, $anno))<button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-obiettivi" data-dati="{{ json_encode(['azione' => route('scrutini.obiettivi.salva', [$anno, $m]), 'titolo' => $m->nome.', classi '.$anno.'ª', 'campi' => ['intermedi' => (string) $o?->intermedi, 'finali' => (string) $o?->finali]]) }}" aria-label="Modifica gli obiettivi di {{ $m->nome }}">Modifica</button>@endif</td></tr>
        @endforeach
    </x-tabella>
    <x-modale id="modale-obiettivi" titolo="Obiettivi" :azione="route('scrutini.obiettivi')" metodo="put" larga>
        <x-area nome="intermedi" etichetta="Obiettivi, uno per riga" righe="6" :aiuto="'Al massimo '.\App\Services\Obiettivi::MASSIMO.'. Si possono incollare dal curricolo della scuola.'" />
        <x-area nome="finali" etichetta="Obiettivi della valutazione finale" righe="6" aiuto="Lascia vuoto se sono gli stessi." />
    </x-modale>
</x-layout>

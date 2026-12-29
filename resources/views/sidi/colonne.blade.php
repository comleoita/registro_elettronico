<x-layout titolo="Che cosa c'è nelle colonne" :percorso="['Scambio con il SIDI' => route('sidi.index'), 'Carica un elenco' => route('sidi.elenco.form')]">
    @if (count($d['tabelle']) > 1)<x-scheda titolo="Tabella da leggere"><p>Nell'archivio ce n'è più di una.</p><div class="d-flex flex-wrap gap-2">
        @foreach (array_keys($d['tabelle']) as $n)<a href="{{ route('sidi.elenco.colonne', ['tabella' => $n]) }}" @class(['btn btn-xs', 'btn-primary' => $n === $d['scelta'], 'btn-outline-primary' => $n !== $d['scelta']]) @if ($n === $d['scelta']) aria-current="true" @endif>{{ $n }} ({{ count($d['tabelle'][$n]['righe']) }})</a>@endforeach</div></x-scheda>@endif
    <x-scheda titolo="Abbina le colonne">
        <p>Il registro le ha riconosciute dal nome. Controlla e correggi; quelle senza abbinamento non si leggono.</p>
        <form method="post" action="{{ route('sidi.elenco.abbina') }}">@csrf
            <x-tabella :colonne="['Nel file', 'Esempio', 'Nel registro']">
                @foreach ($tabella['colonne'] as $i => $c)<tr><td id="col-{{ $i }}">{{ $c ?: 'Colonna '.($i + 1) }}</td><td class="text-break">{{ \Illuminate\Support\Str::limit(collect($tabella['righe'])->pluck($i)->first(fn ($v) => $v !== '') ?? '', 40) }}</td>
                    <td><select name="colonne[{{ $i }}]" class="form-select" aria-labelledby="col-{{ $i }}"><option value="">Non leggere</option>@foreach ($campi as $k => $n)<option value="{{ $k }}" @selected(old("colonne.$i", $d['abbinamento'][$i] ?? null) === $k)>{{ $n }}</option>@endforeach</select></td></tr>@endforeach
            </x-tabella>
            <button class="btn btn-primary">Confronta con il registro</button></form>
        <div class="mt-2"><x-azione :url="route('sidi.elenco.annulla')" metodo="delete" classe="btn btn-link btn-xs">Annulla ed elimina il file</x-azione></div>
    </x-scheda>
</x-layout>

@php($anni = range(1, $indirizzo->durata()))
<x-layout :titolo="$indirizzo->nome" :percorso="['Indirizzi' => route('indirizzi.index')]">
    <x-slot:azioni><x-azione :url="route('indirizzi.duplica', $indirizzo)" classe="btn btn-outline-primary btn-sm">Duplica</x-azione></x-slot:azioni>
    <p>@if ($indirizzo->fonte)Fonte: {{ $indirizzo->fonte }}. @endif @if ($indirizzo->coorte_da)Vale per le classi che iniziano dal {{ $indirizzo->coorte_da }}. @elseif ($indirizzo->coorte_a)Vale per le classi iniziate fino al {{ $indirizzo->coorte_a }}. @endif Ore settimanali.</p>
    @if ($indirizzo->da_verificare)<div class="alert alert-warning">Nella fonte consultata le ore non corrispondono al totale per gli anni: {{ str_replace(' ', ', ', $indirizzo->da_verificare) }}. Verificare sull'allegato ministeriale; salvando il quadro l'avviso scompare.</div>@endif
    <form method="post" action="{{ route('indirizzi.update', $indirizzo) }}">@csrf @method('put')
        <x-scheda><div class="row"><x-campo nome="nome" etichetta="Nome" :valore="$indirizzo->nome" required col="col-12" /></div>
            <x-tabella :colonne="array_merge(['Materia'], array_map(fn ($a) => $a.'ª', $anni), ['Classi di concorso'])">
                @foreach ($indirizzo->materie->concat([null, null, null]) as $k => $m)
                    <tr><td><input class="form-control" name="righe[{{ $k }}][materia]" value="{{ old("righe.$k.materia", $m?->materia) }}" maxlength="120" aria-label="Materia {{ $k + 1 }}" style="min-width:18rem"></td>
                        @foreach ($anni as $a)<td><input class="form-control campo-ore" name="righe[{{ $k }}][ore][{{ $a }}]" value="{{ old("righe.$k.ore.$a", $m && $m->prevista($a) ? $m->ore($a) : '') }}" maxlength="5" aria-label="Ore in {{ $a }}ª, materia {{ $k + 1 }}"></td>@endforeach
                        <td><input class="form-control" name="righe[{{ $k }}][classi]" value="{{ old("righe.$k.classi", str_replace(',', ', ', (string) $m?->classi_concorso)) }}" aria-label="Classi di concorso, materia {{ $k + 1 }}" style="min-width:14rem"></td></tr>
                @endforeach
                <tr class="fw-bold"><td>Totale previsto</td>@foreach ($anni as $a)<td>{{ $indirizzo->oreAnno($a) }}</td>@endforeach<td></td></tr>
                @if ($indirizzo->autonomia)<tr class="text-secondary"><td>di cui quota di autonomia della scuola</td>@foreach (explode(' ', $indirizzo->autonomia) as $o)<td>{{ $o }}</td>@endforeach<td></td></tr>@endif
            </x-tabella>
            <p class="small text-secondary">Lascia vuote le ore negli anni in cui la materia non c'è. Un intervallo come 0-3 indica materie alternative, scelte dalla scuola. @if ($indirizzo->compresenza)Compresenza: {{ str_replace(',', ', ', $indirizzo->compresenza) }}.@endif Per togliere una materia cancella il nome.</p>
            <button class="btn btn-primary btn-sm">Salva</button></x-scheda>
    </form>
</x-layout>

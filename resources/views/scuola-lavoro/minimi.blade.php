<x-layout titolo="Ore minime di formazione scuola-lavoro" :percorso="['Scuola-lavoro' => route('scuola-lavoro.index')]">
    <p>La legge fissa le ore minime negli ultimi tre anni: 90 nei licei, 150 negli istituti tecnici (licei tecnologici), 210 negli istituti professionali (licei professionali). La scuola può chiederne di più.</p>
    <p class="small text-secondary">Art. 1, comma 784, L. 145/2018. I nuovi nomi degli istituti (D.L. 170/2026) non cambiano l'ordinamento, quindi nemmeno le ore.</p>
    @if ($senza->isNotEmpty())<div class="alert alert-warning">Senza indirizzo di studio non si può calcolare la percentuale: {{ $senza->join(', ') }}. <a href="{{ route('classi.index') }}">Scegli l'indirizzo della classe</a></div>@endif
    <form method="post">@csrf @method('put')<x-scheda titolo="Indirizzi della scuola">
        @if ($indirizzi->isEmpty())<p class="mb-0">Nessuna classe ha ancora un indirizzo di studio di secondo grado.</p>@else
        <x-tabella :colonne="['Indirizzo', 'Minimo di legge', 'Ore chieste dalla scuola']">@foreach ($indirizzi as $i)
            <tr><td>{{ $i->nome }}<small class="d-block text-secondary">{{ $i->gruppo }}</small></td><td>{{ $fsl->minimoDiLegge($i) }}</td>
                <td><input class="form-control fsl-ore" type="number" min="1" max="1000" name="ore[{{ $i->id }}]" value="{{ old("ore.{$i->id}", $fsl->minimo($i)) }}" aria-label="Ore per {{ $i->nome }}">@if ($fsl->minimo($i) < $fsl->minimoDiLegge($i))<small class="insufficiente d-block">Sotto il minimo di legge</small>@endif</td></tr>@endforeach</x-tabella>
        <button class="btn btn-primary btn-sm">Salva</button>@endif</x-scheda></form>
    <p>Per un solo studente, per esempio dopo un trasferimento o un esame di idoneità, il monte ore si cambia dalla sua pagina.</p>
</x-layout>

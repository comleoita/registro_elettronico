<x-layout titolo="Firma digitale">
    @if (session('firma-tessera'))<div class="alert alert-success" role="status">{{ session('firma-tessera') }}</div>@endif
    @if (! $fiscale)<div class="alert alert-warning">Nella tua scheda manca il codice fiscale: serve per riconoscere la tua firma. Chiedi alla segreteria di aggiungerlo.</div>@endif
    <x-scheda titolo="Da firmare">
        @if ($daFirmare->isEmpty())<p class="mb-0">Nessun documento da firmare.</p>@else
        <form method="post" action="{{ route('firma-tessera.computer') }}" id="firma-insieme">@csrf
            <x-tabella :colonne="['', 'Documento', '']">
                @foreach ($daFirmare as $f)
                    <tr><td><div class="form-check mt-0"><input type="checkbox" name="firme[]" value="{{ $f->id }}" id="firma-{{ $f->id }}" checked><label for="firma-{{ $f->id }}"><span class="visually-hidden">Scegli {{ $f->documento->titolo }}</span></label></div></td>
                        <td><a href="{{ route('firma-tessera.file', $f->id) }}"><strong>{{ $f->documento->titolo }}</strong></a><br><small class="text-secondary">{{ $f->documento->dettaglio }}{{ $f->nota ? '. '.$f->nota : '' }}</small></td>
                        <td class="text-end"><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-carica" data-dati="{{ json_encode(['azione' => route('firma-tessera.carica', $f->id)]) }}">Carica firmato</button> <button type="button" class="btn btn-link btn-xs" data-modale="#modale-rifiuta" data-dati="{{ json_encode(['azione' => route('firma-tessera.rifiuta', $f->id)]) }}">Rifiuta</button></td></tr>
                @endforeach
            </x-tabella>
            <button class="btn btn-primary">Firma con la tessera</button>
        </form>
        <p class="small text-secondary mt-3 mb-0">Apri i documenti prima di firmarli. Se usi un altro programma o la firma remota, scarica il file, firmalo e premi "Carica firmato".</p>
        @endif
    </x-scheda>
    @if ($firmate->isNotEmpty())<x-scheda titolo="Firmati"><x-tabella :colonne="['Documento', 'Firmato', '']">
        @foreach ($firmate as $f)<tr><td>{{ $f->documento->titolo }}<br><small class="text-secondary">{{ $f->documento->dettaglio }}</small></td><td>{{ $f->firmata_il->format('d/m/Y H:i') }}</td><td class="text-end"><a class="btn btn-outline-primary btn-xs" href="{{ route('firma-tessera.file', $f->id) }}">Scarica</a></td></tr>@endforeach
    </x-tabella>{{ $firmate->links('pagine') }}</x-scheda>@endif
    <x-modale id="modale-carica" titolo="Carica il documento firmato" azione="#" salva="Controlla e salva" file><x-campo nome="file" etichetta="PDF firmato o file .p7m" tipo="file" col="col-12" accept=".pdf,.p7m" required /></x-modale>
    <x-modale id="modale-rifiuta" titolo="Rifiuta la firma" azione="#" salva="Rifiuta"><x-campo nome="motivo" etichetta="Motivo" maxlength="300" col="col-12" required /></x-modale>
</x-layout>

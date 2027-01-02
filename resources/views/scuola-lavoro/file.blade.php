{{-- Documenti di una convenzione o di un percorso. $documenti, $dichiara: può dichiarare la copia conforme, $apre --}}
<x-tabella :colonne="['Documento', 'Firma', 'Caricato', 'Originale e controlli']" vuoto="Nessun documento.">
    @foreach ($documenti as $d)
        <tr @class(['text-secondary' => $d->sostituito_il])><td><a href="{{ route('scuola-lavoro.documento', $d) }}">{{ $d->nome }}</a><small class="d-block">{{ \App\Models\Fsl\Documento::TIPI[$d->tipo] }}{{ $d->sostituito_il ? ', sostituito il '.$d->sostituito_il->format('d/m/Y') : '' }}</small></td>
            <td>{{ $d->firma ? \App\Models\Fsl\Documento::FIRME[$d->firma] : '' }}@if ($d->verifica)@foreach ($d->firmeVerificate() as $v)<small class="d-block">Verificata: {{ $v }}</small>@endforeach @elseif ($d->firma === 'digitale')<small class="d-block">Firma non verificata dal registro</small>@endif</td>
            <td>{{ $d->created_at->format('d/m/Y H:i') }}<small class="d-block">{{ $d->tipo === 'azienda' ? 'Dal collegamento per la firma' : $d->autore?->nominativo }}</small></td>
            <td>@if ($d->firma === 'carta')@if ($d->originale)<span>Originale: {{ $d->originale }}</span>@endif @if ($d->conforme_il)<small class="d-block">Copia confrontata con l'originale da {{ $d->confrontatore?->nominativo }} il {{ $d->conforme_il->format('d/m/Y') }}</small>@elseif ($dichiara && ! $d->sostituito_il)<button type="button" class="btn btn-link btn-xs p-0 d-block" data-modale="#conforme" data-dati="{{ json_encode(['azione' => route('scuola-lavoro.documento.conforme', $d), 'campi' => ['originale' => $d->originale, 'confrontata' => false]]) }}">Dichiara la copia conforme</button>@else<small class="d-block">Copia non ancora confrontata</small>@endif @endif
                <details><summary class="small">Impronta</summary><code class="fsl-impronta">SHA-256 {{ $d->sha256 }}</code></details></td></tr>
    @endforeach
</x-tabella>
@if ($dichiara)<x-modale id="conforme" titolo="Copia conforme all'originale" azione="#" salva="Dichiara">
    <x-campo nome="originale" etichetta="Dove si trova l'originale firmato" maxlength="200" col="col-12" aiuto="Per esempio: segreteria didattica, armadio 2, faldone FSL 2026/27." required />
    <x-spunta nome="confrontata" etichetta="Ho confrontato la copia con l'originale e corrispondono" col="col-12 mb-3" required />
    <p class="col-12 small text-secondary mb-0">È una dichiarazione interna, con nome e data. L'originale su carta va conservato: per sostituirlo serve l'attestazione firmata digitalmente prevista dall'art. 22 del Codice dell'amministrazione digitale.</p></x-modale>@endif

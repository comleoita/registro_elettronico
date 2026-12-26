@use('App\Models\DocumentoDidattico')
@php($u = auth()->user())
<x-layout :titolo="$d->titolo" :percorso="$u->dirigenza() ? ['Quadro delle consegne' => route('documenti.quadro', ['classe' => $d->classe_id])] : ['Documenti' => route('documenti.index')]">
    <x-slot:azioni>
        @if ($d->testo)<a class="btn btn-outline-primary btn-sm" href="{{ route('documenti.pdf', $d) }}">PDF</a>@endif
        @if ($d->stato === 'consegnato' && $d->responsabile($u))<x-azione :url="route('documenti.riprendi', $d)" conferma="Riprendere il documento per modificarlo? Andrà consegnato di nuovo." classe="btn btn-outline-primary btn-sm">Riprendi</x-azione>@endif
        @if ($u->dirigenza() && $d->pubblicabile() && $d->stato === 'approvato')<x-azione :url="route('documenti.pubblica', $d)" conferma="{{ $d->pubblicato_il ? 'Nascondere il documento a studenti e famiglie?' : 'Rendere visibile il documento a studenti e famiglie della classe?' }}" classe="btn btn-primary btn-sm">{{ $d->pubblicato_il ? 'Revoca pubblicazione' : 'Pubblica alle famiglie' }}</x-azione>@endif
        @if ($d->tipo === 'documento_maggio' && $d->stato === 'approvato' && $u->gestisceProtocollo() && ($prot = $d->ultimoProtocollo('documento_maggio')))<a class="btn btn-outline-primary btn-sm" href="{{ route('protocollo.show', [$prot, 'pubblica' => 1]) }}">Pubblica all'albo</a>@endif
    </x-slot:azioni>
    <p>Stato: @include('documenti.stato') @if ($d->consegnato_il && ! $d->aperto())Consegnato il {{ $d->consegnato_il->format('d/m/Y') }}.@endif @if ($d->esaminatore && ! in_array($d->stato, ['bozza', 'consegnato']))Esaminato da {{ $d->esaminatore->nominativo }} il {{ $d->esaminato_il->format('d/m/Y') }}.@endif @if ($scadenza)Scadenza: {{ $scadenza->format('d/m/Y') }}.@endif</p>
    @if ($d->stato === 'approvato')<x-protocollo :di="$d" :tipi="[\App\Services\DocumentiProtocollo::tipoDidattico($d)]" />@endif
    @if ($d->osservazioni && ($d->responsabile($u) || $u->dirigenza()))<div class="alert alert-{{ $d->stato === 'restituito' ? 'warning' : 'info' }}"><strong>Osservazioni della dirigenza</strong><p class="testo-libero mb-0">{{ $d->osservazioni }}</p></div>@endif
    @if ($d->diClasse() && ($scrive || $u->dirigenza()))<div class="alert alert-info">Questo documento diventa pubblico: non scrivere nomi o altri dati personali degli studenti (nota del Garante 21 marzo 2017, n. 10719). Dopo l'approvazione va pubblicato anche all'albo on line.</div>@endif

    @if ($esamina && in_array($d->stato, ['consegnato', 'approvato']))
        <x-scheda titolo="Esame della dirigenza"><form method="post" action="{{ route('documenti.esamina', $d) }}">@csrf<div class="row"><x-area nome="osservazioni" etichetta="Osservazioni" aiuto="Obbligatorie se restituisci il documento." /></div>
            <div class="d-flex flex-wrap gap-2">@if ($d->stato === 'consegnato')<button class="btn btn-primary btn-sm" name="esito" value="approvato">Approva</button>@endif<button class="btn btn-outline-primary btn-sm" name="esito" value="restituito">Restituisci al docente</button></div></form></x-scheda>
    @endif

    @foreach ($mie as $c)
        @php($mio = $d->contributi->firstWhere('cattedra_id', $c->id))
        <x-pannello :titolo="'Il tuo contributo: '.$c->materia->nome.($mio ? ' (inserito)' : '')" :aperto="! $scrive && ! $mio"><form method="post" action="{{ route('documenti.contributo', [$d, $c]) }}">@csrf @method('put')
            <div class="row"><x-area nome="testo" etichetta="Contenuti, metodi, strumenti, criteri di valutazione e obiettivi raggiunti nella materia" :valore="$mio?->testo" righe="8" maxlength="12000" data-editor="breve" /></div><button class="btn btn-primary btn-sm">Salva il contributo</button></form></x-pannello>
    @endforeach

    @if ($scrive)
        <form method="post" action="{{ route('documenti.update', $d) }}" enctype="multipart/form-data">@csrf @method('put')
            <x-scheda titolo="Testo"><div class="row"><x-area nome="testo" etichetta="Documento" :valore="$d->testo" righe="22" data-editor />
                <div class="col-md-6 mb-4"><label for="allegati">Carica un file (massimo 10 MB ciascuno)</label><input class="form-control" type="file" id="allegati" name="allegati[]" multiple></div>
                <x-spunta nome="solo_file" etichetta="Il documento è solo il file caricato: non usare il testo" :valore="! $d->testo && $d->allegati->isNotEmpty()" /></div>
                <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" name="azione" value="consegna">Salva e consegna</button><button class="btn btn-outline-primary" name="azione" value="salva">Salva la bozza</button></div></x-scheda>
        </form>
    @elseif ($d->testo)
        <x-scheda titolo="Testo"><div class="testo-formattato">{!! $d->testo !!}</div></x-scheda>
    @endif

    @if ($d->allegati->isNotEmpty())<x-scheda titolo="File"><ul class="mb-0">@foreach ($d->allegati as $f)<li><a href="{{ route('allegati.scarica', $f) }}">{{ $f->nome }}</a>@if ($scrive) <x-azione :url="route('documenti.allegati.elimina', [$d, $f])" metodo="delete" conferma="Eliminare il file?" classe="btn btn-link btn-xs">Elimina</x-azione>@endif</li>@endforeach</ul></x-scheda>@endif

    @if ($d->diClasse() && ($scrive || $u->dirigenza()))
        <x-scheda titolo="Contributi dei docenti"><x-tabella :colonne="['Materia', 'Docente', 'Contributo']">
            @foreach ($cattedre as $c)@php($k = $d->contributi->firstWhere('cattedra_id', $c->id))<tr><td>{{ $c->materia->nome }}</td><td>{{ $c->docente->nominativo }}</td><td>@if ($k)<details><summary>Inserito il {{ $k->updated_at->format('d/m/Y') }}</summary><div class="testo-formattato">{!! $k->testo !!}</div></details>@else<span class="text-secondary">Manca</span>@endif</td></tr>@endforeach
        </x-tabella>@if ($scrive)<p class="small text-secondary mb-0">Per inserire i contributi nel testo usa "Prepara di nuovo" qui sotto prima di completare le altre parti, oppure copiali dove servono.</p>@endif</x-scheda>
    @endif

    @if ($scrive)
        <x-scheda titolo="Prepara di nuovo dal modello">
            <p>Riscrive il testo partendo dal modello, con {{ $d->diClasse() ? 'i contributi dei docenti' : ($d->tipo === 'programma_svolto' ? 'gli argomenti firmati nel registro fino a oggi' : 'i dati della cattedra') }}. Il testo attuale resta fra le copie di riserva.</p>
            <form method="post" action="{{ route('documenti.rigenera', $d) }}" class="row align-items-end" data-conferma="Sostituire il testo attuale? Le modifiche non salvate andranno perse.">@csrf
                @if ($modelli->count() > 1)<x-scelta nome="modello_id" etichetta="Modello" :opzioni="$modelli" />@endif<div class="col-md-4 mb-3"><button class="btn btn-outline-primary btn-sm">Prepara di nuovo</button></div></form>
        </x-scheda>
        @if ($versioni->isNotEmpty())<x-scheda titolo="Copie di riserva"><x-tabella :colonne="['Versione', 'Sostituita da', '']">
            @foreach ($versioni as $v)<tr><td>{{ $v->created_at->format('d/m/Y H:i') }}<details><summary class="small">Leggi</summary><div class="testo-formattato">{!! $v->testo !!}</div></details></td><td>{{ $v->autore?->nominativo }}</td><td><x-azione :url="route('documenti.ripristina', $d)" :dati="['versione' => $v->id]" conferma="Ripristinare questa versione?">Ripristina</x-azione></td></tr>@endforeach
        </x-tabella></x-scheda>@endif
    @endif
</x-layout>

<x-layout titolo="Istituto"><form method="post" action="{{ route('impostazioni.istituto') }}" enctype="multipart/form-data">@csrf @method('put')
    @if ($scuola)
    <x-scheda titolo="Dati della scuola"><div class="row">
        @foreach (\Illuminate\Support\Arr::except($campi, 'istituto_dirigente') as $k => $n)<x-campo :nome="$k" :etichetta="$n" :valore="impostazione($k)" :required="$k === 'istituto_nome'" :aiuto="$k === 'sito_tipo' ? 'Sui documenti sta prima del nome: '.nome_scuola().'.' : null" />@endforeach
        <x-campo nome="sito_motto" etichetta="Frase di presentazione" :valore="impostazione('sito_motto')" maxlength="300" col="col-12" aiuto="Compare nella pagina iniziale del sito." />
    </div><p class="small text-secondary mb-0">Valgono per il registro, le stampe, il protocollo e il sito web.</p></x-scheda>
    <x-scheda titolo="Dirigente scolastico" id="dirigente"><p>Ogni documento porta il nome di chi era in servizio quando è stato fatto, anche se lo ristampi dopo anni.</p><div class="row">
        <x-campo nome="istituto_dirigente" etichetta="Nome sui documenti" :valore="impostazione('istituto_dirigente')" maxlength="200" :required="(bool) impostazione('istituto_dirigente')" />
    </div>
    @if (impostazione('istituto_dirigente'))<fieldset class="mb-4"><legend class="h6">Se cambi il nome, perché?</legend>
        <div class="form-check"><input type="radio" name="dirigente_cambio" id="dirigente-correzione" value="correzione" @checked(old('dirigente_cambio') === 'correzione')><label for="dirigente-correzione">Era scritto male: si corregge su tutti i suoi documenti</label></div>
        <div class="form-check"><input type="radio" name="dirigente_cambio" id="dirigente-nuovo" value="nuovo" @checked(old('dirigente_cambio') === 'nuovo')><label for="dirigente-nuovo">È arrivato un nuovo dirigente: i documenti di prima restano a nome del precedente</label></div>
    </fieldset>
    <div class="row"><x-campo nome="dirigente_dal" etichetta="Nuovo dirigente in servizio dal" tipo="date" :max="today()->format('Y-m-d')" aiuto="Serve solo se è arrivato un nuovo dirigente." /></div>
    <h3 class="h6">Dirigenti precedenti</h3>
    @foreach ([...\App\Support\Dirigenti::precedenti(), ['nome' => '', 'al' => '']] as $i => $p)<div class="row"><x-campo :nome="'precedenti['.$i.'][nome]'" etichetta="Nome" :valore="$p['nome']" maxlength="200" /><x-campo :nome="'precedenti['.$i.'][al]'" etichetta="Ultimo giorno di servizio" tipo="date" :valore="substr($p['al'], 0, 10)" :max="today()->format('Y-m-d')" /></div>@endforeach
    <p class="small text-secondary mb-0">Per togliere una riga, cancella il nome. Se il nuovo dirigente viene registrato da "Cambio del dirigente", il passaggio avviene da solo al suo primo accesso.</p>@endif</x-scheda>
    <x-scheda titolo="Logo"><div class="row align-items-center">
        <x-campo nome="logo" etichetta="Logo della scuola" tipo="file" accept="image/png,image/jpeg" aiuto="PNG o JPG, massimo 1 MB. Meglio con lo sfondo trasparente." />
        @if (logo_scuola())<div class="col-md-6 mb-4"><img src="{{ logo_scuola() }}" alt="Logo attuale" class="logo-attuale"><x-spunta nome="togli_logo" etichetta="Togli il logo" col="" /></div>@endif
    </div><p class="small text-secondary mb-0">Compare nella testata del registro e del sito, nel piè di pagina del sito accanto all'emblema della Repubblica e nelle circolari. Gli altri documenti riportano l'emblema e il Ministero, finché non componi una testata diversa in <a href="{{ route('impostazioni.testata') }}">Testata documenti</a>.</p></x-scheda>
    <x-scheda titolo="Registro di classe"><div class="row"><x-spunta nome="firma_sostituzione_libera" etichetta="Ogni docente può firmare in sostituzione in qualsiasi classe" :valore="impostazione('firma_sostituzione_libera', '1') === '1'" col="col-12" /></div><p class="small text-secondary mb-0">Se disattivato, serve una supplenza assegnata dalla segreteria o dalla dirigenza.</p></x-scheda>
    @if (modulo('sostituzioni'))<x-scheda titolo="Sostituzioni del giorno"><p>Chi può vederle nel registro e scaricarle in PDF (A4), da <strong>Orario</strong>:</p>
        <div class="row"><x-spunta nome="sostituzioni_docenti" etichetta="Tutti i docenti" :valore="impostazione('sostituzioni_docenti', '0') === '1'" /><x-spunta nome="sostituzioni_studenti" etichetta="Gli studenti" :valore="impostazione('sostituzioni_studenti', '0') === '1'" /></div>
        <p class="small text-secondary mb-0">Vedono ora, classe, aula e chi sostituisce, da oggi ai prossimi sette giorni. Mai chi è assente, il motivo o il sostegno. Nei giorni di sciopero non si mostra niente.</p></x-scheda>@endif
    <x-scheda titolo="Studenti maggiorenni"><div class="row"><x-spunta nome="maggiorenni_genitori" etichetta="Anche i genitori possono ancora giustificare, inviare richieste e prenotare colloqui" :valore="impostazione('maggiorenni_genitori', '1') === '1'" col="col-12" /></div><p class="small text-secondary mb-0">Lo studente maggiorenne può sempre farlo da solo. Le autorizzazioni per uscite e viaggi le firma solo lui.</p></x-scheda>
    <x-scheda titolo="Voti"><div class="row"><x-campo nome="voti_giorni_modifica" etichetta="Giorni entro cui il docente può modificare un voto" tipo="number" min="1" max="365" :valore="\App\Models\Voto::giorniModifica()" :disabled="! auth()->user()->dirigente()" aiuto="Si contano dall'inserimento. Dopo può modificarlo solo il dirigente scolastico, che è anche l'unico a poter cambiare questo valore." /></div></x-scheda>
    @endif
    @if ($pagine !== null)
    <x-scheda titolo="Sito web: piè di pagina"><div class="row">
        <x-area nome="sito_testo_piede" etichetta="Altre informazioni" :valore="impostazione('sito_testo_piede')" righe="2" />
        @foreach (['sito_usr' => 'Ufficio scolastico regionale', 'sito_ust' => 'Ufficio scolastico territoriale', 'sito_comune' => 'Comune'] as $k => $n)<x-campo :nome="$k" :etichetta="$n" tipo="url" :valore="impostazione($k)" placeholder="https://" />@endforeach
        <x-spunta nome="sito_europa" etichetta="Mostra il logo dell'Unione europea, per i siti finanziati con il PNRR" :valore="impostazione('sito_europa') === '1'" col="col-12" />
    </div></x-scheda>
    <x-scheda titolo="Sito web: canali social"><div class="row">@foreach (config('sito.sociali') as $k => $n)<x-campo :nome="'sito_'.$k" :etichetta="$n" tipo="url" :valore="impostazione('sito_'.$k)" placeholder="https://" />@endforeach</div></x-scheda>
    <x-scheda titolo="Sito web: accessibilità e privacy" id="accessibilita"><div class="row">
        <x-campo nome="sito_accessibilita" etichetta="Dichiarazione di accessibilità" tipo="url" :valore="impostazione('sito_accessibilita')" placeholder="https://form.agid.gov.it/" aiuto="Il responsabile per la transizione digitale la compila su form.agid.gov.it e la riconferma ogni anno entro il 23 settembre. Qui va il collegamento che riceve." />
        <x-campo nome="sito_obiettivi" etichetta="Obiettivi di accessibilità" tipo="url" :valore="impostazione('sito_obiettivi')" placeholder="https://" aiuto="Si pubblicano ogni anno entro il 31 marzo, con form.agid.gov.it." />
        <x-campo nome="sito_accessibilita_email" etichetta="Email per segnalare problemi di accessibilità" tipo="email" :valore="impostazione('sito_accessibilita_email')" aiuto="Se è vuota si usa quella della scuola. Bisogna rispondere entro 30 giorni." />
        <x-campo nome="sito_whistleblowing" etichetta="Segnalazione di illeciti" tipo="url" :valore="impostazione('sito_whistleblowing')" placeholder="https://" />
        @if ($pagine->isNotEmpty())<div class="w-100"></div>
        <x-scelta nome="sito_pagina_privacy" etichetta="Pagina della privacy" :opzioni="$pagine" :valore="impostazione('sito_pagina_privacy')" /><x-scelta nome="sito_pagina_note" etichetta="Pagina delle note legali" :opzioni="$pagine" :valore="impostazione('sito_pagina_note')" />@endif
        <x-spunta nome="sito_mostra_data" etichetta="Mostra la data dell'ultimo aggiornamento nelle pagine" :valore="impostazione('sito_mostra_data', '1') === '1'" col="col-12" />
    </div></x-scheda>
    @endif
    <button class="btn btn-primary">Salva</button></form></x-layout>

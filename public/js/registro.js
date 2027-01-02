// Finestre di conferma e di avviso al posto di quelle del browser.
const chiedi = (testo, { titolo = 'Conferma', ok = 'Conferma', annulla = 'Annulla', pericolo = false } = {}) => new Promise((risposta) => {
    const m = document.createElement('div');
    m.className = 'modal fade finestra-conferma';
    m.tabIndex = -1;
    m.setAttribute('role', 'alertdialog');
    m.setAttribute('aria-labelledby', 'conferma-titolo');
    m.setAttribute('aria-describedby', 'conferma-testo');
    m.innerHTML = '<div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title h5" id="conferma-titolo"></h2></div><div class="modal-body"><p id="conferma-testo" class="mb-0"></p></div><div class="modal-footer"><button type="button" class="btn btn-outline-primary btn-sm" data-bs-dismiss="modal"></button><button type="button" class="btn btn-sm" data-ok></button></div></div></div>';
    m.querySelector('h2').textContent = titolo;
    m.querySelector('p').textContent = testo;
    const [no, si] = m.querySelectorAll('button');
    no.textContent = annulla;
    no.hidden = !annulla;
    si.textContent = ok;
    si.classList.add(pericolo ? 'btn-danger' : 'btn-primary');
    document.body.append(m);
    const sotto = document.querySelector('.modal.show');
    const finestra = new window.bootstrap.Modal(m);
    let esito = false;
    si.addEventListener('click', () => { esito = true; finestra.hide(); });
    m.addEventListener('shown.bs.modal', () => (pericolo && annulla ? no : si).focus());
    m.addEventListener('hidden.bs.modal', () => {
        m.remove();
        // Se sotto c'era un'altra finestra, la pagina resta bloccata finché non si chiude anche quella.
        if (sotto?.classList.contains('show')) document.body.classList.add('modal-open');
        risposta(esito);
    });
    finestra.show();
    if (sotto) [...document.querySelectorAll('.modal-backdrop')].pop()?.classList.add('sopra');
});
window.chiedi = chiedi;
window.avvisa = (testo, titolo = 'Attenzione') => chiedi(testo, { titolo, ok: 'Ho capito', annulla: '' });

// Conferma prima delle azioni importanti. Si ascolta prima degli altri comandi, che partono solo dopo il sì.
document.addEventListener('submit', async (e) => {
    const modulo = e.target;
    if (!modulo.dataset.conferma || modulo.dataset.confermato) {
        delete modulo.dataset.confermato;
        return;
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    const comando = e.submitter;
    const nome = (comando?.querySelector('.visually-hidden') ?? comando)?.textContent.trim();
    if (!await chiedi(modulo.dataset.conferma, { ok: nome && nome.length < 32 ? nome : 'Conferma', pericolo: /danger/.test(comando?.className ?? '') })) return;
    modulo.dataset.confermato = '1';
    modulo.requestSubmit(comando ?? undefined);
}, true);

// Filtri che si applicano al cambio di selezione.
document.addEventListener('change', (e) => {
    if (e.target.matches('[data-invia]')) e.target.form.requestSubmit();
});

// Presenze: gli studenti spuntati si aggiornano insieme.
document.querySelectorAll('[data-presenze]').forEach((box) => {
    const comando = box.querySelector('[data-scelti]');
    const tutti = box.querySelector('[data-tutti]');
    if (!comando) return;
    const spunte = [...box.querySelectorAll('input[data-studente]')];
    const aggiorna = () => {
        const scelti = spunte.filter((s) => s.checked);
        comando.disabled = !scelti.length;
        comando.querySelector('span').textContent = scelti.length ? ` (${scelti.length})` : '';
        comando.dataset.dati = JSON.stringify({ ...JSON.parse(comando.dataset.base), alunni: scelti.map((s) => s.value), titolo: scelti.length === 1 ? scelti[0].dataset.studente : `${scelti.length} studenti` });
        tutti.checked = scelti.length === spunte.length;
        spunte.forEach((s) => s.closest('tr').classList.toggle('riga-scelta', s.checked));
    };
    box.addEventListener('change', (e) => { if (e.target === tutti) spunte.forEach((s) => { s.checked = tutti.checked; }); aggiorna(); });
    aggiorna();
});

// Dopo una modifica alle presenze si resta allo stesso punto della pagina.
if (document.querySelector('[data-presenze]')) {
    const punto = sessionStorage.getItem('presenze');
    sessionStorage.removeItem('presenze');
    if (punto) window.scrollTo({ top: Number(punto), behavior: 'instant' });
    ['#cambia-presenza', '#cambia-ora'].forEach((id) => document.querySelector(id)?.addEventListener('submit', () => sessionStorage.setItem('presenze', window.scrollY)));
}

// Finestra della presenza: l'ora serve solo per ritardo e uscita.
document.querySelectorAll('[data-stati]').forEach((modale) => {
    const aggiorna = () => {
        const stato = modale.querySelector('input[name=stato]:checked')?.value;
        modale.querySelectorAll('[data-per-stato]').forEach((el) => { el.hidden = !el.dataset.perStato.split(' ').includes(stato); });
        const etichetta = modale.querySelector('[data-per-stato="breve ritardo uscita"] label');
        if (etichetta) etichetta.textContent = stato === 'uscita' ? 'Esce dopo la' : 'Entra alla';
    };
    modale.addEventListener('change', aggiorna);
    modale.closest('.modal').addEventListener('show.bs.modal', aggiorna);
    aggiorna();
});

// Agenda: compiti e verifiche chiedono la cattedra, le comunicazioni le classi.
document.querySelectorAll('[data-tipo-evento]').forEach((select) => {
    const aggiorna = () => {
        const com = select.value === 'comunicazione';
        select.form.querySelectorAll('[data-per="cattedra"]').forEach((el) => { el.hidden = com; });
        select.form.querySelectorAll('[data-per="classi"]').forEach((el) => { el.hidden = !com; });
    };
    select.addEventListener('change', aggiorna);
    aggiorna();
});

// Circolari: composizione dell'elenco dei destinatari.
document.querySelectorAll('[data-destinatari]').forEach((box) => {
    const gruppo = box.querySelector('[data-gruppo]');
    const riferimenti = box.querySelectorAll('[data-riferimento]');
    const lista = box.querySelector('[data-lista]');
    const mostra = () => {
        const tipo = gruppo.selectedOptions[0].dataset.tipo;
        riferimenti.forEach((r) => { r.hidden = r.dataset.riferimento !== tipo; });
    };
    gruppo.addEventListener('change', mostra);
    mostra();
    box.querySelector('[data-aggiungi]').addEventListener('click', () => {
        const opzione = gruppo.selectedOptions[0];
        const tipo = opzione.dataset.tipo;
        const select = tipo ? box.querySelector(`[data-riferimento="${tipo}"] select`) : null;
        const scelte = select ? [...select.selectedOptions] : [null];
        scelte.forEach((s) => {
            const valore = opzione.value + (s ? ':' + s.value : '');
            if ([...lista.querySelectorAll('input')].some((i) => i.value === valore)) return;
            const li = document.createElement('li');
            const input = Object.assign(document.createElement('input'), { type: 'hidden', name: 'destinatari[]', value: valore });
            const testo = document.createElement('span');
            testo.textContent = opzione.textContent.trim() + (s ? ': ' + s.textContent.trim() : '');
            const togli = Object.assign(document.createElement('button'), { type: 'button', className: 'btn btn-link btn-xs', textContent: 'Rimuovi' });
            togli.dataset.rimuovi = '';
            li.append(input, testo, togli);
            lista.append(li);
        });
    });
    lista.addEventListener('click', (e) => { if (e.target.closest('[data-rimuovi]')) e.target.closest('li').remove(); });
});


// Finestre: data-modale apre, data-dati compila modulo, titolo ed elenchi.
const riempi = (modale, dati) => {
    const modulo = modale.querySelector('.modal-body form');
    if (dati.azione) {
        modulo.action = dati.azione;
        modulo.elements._azione.value = dati.azione;
        modale.querySelectorAll('[data-stessa-azione]').forEach((f) => { f.action = dati.azione; });
    }
    if (dati.titolo) {
        modale.querySelector('[data-titolo]').textContent = dati.titolo;
        modulo.elements._titolo.value = dati.titolo;
    }
    Object.entries(dati.testi ?? {}).forEach(([n, t]) => modale.querySelectorAll(`[data-testo="${n}"]`).forEach((el) => { el.textContent = t; }));
    Object.entries(dati.opzioni ?? {}).forEach(([n, voci]) => {
        const select = modulo.elements[n];
        [...select.options].filter((o) => o.value !== '').forEach((o) => o.remove());
        Object.entries(voci).sort((a, b) => a[0] - b[0]).forEach(([k, t]) => select.add(new Option(t, k)));
    });
    if (dati.alunni) modale.querySelector('[data-alunni]').replaceChildren(...dati.alunni.map((value) => Object.assign(document.createElement('input'), { type: 'hidden', name: 'alunni[]', value })));
    Object.entries(dati.campi ?? {}).forEach(([n, v]) => {
        const campo = modulo.elements[n];
        if (!campo) return;
        if (Array.isArray(v)) { [campo].flatMap((c) => (c instanceof RadioNodeList ? [...c] : [c])).forEach((c) => { c.checked = v.includes(c.value); }); return; }
        if (campo.type === 'checkbox') campo.checked = Boolean(v);
        else {
            // Un voto scritto con decimali insoliti non sta nell'elenco: si aggiunge.
            if (campo.tagName === 'SELECT' && v != null && ![...campo.options].some((o) => o.value === String(v))) campo.add(new Option(v, v));
            campo.value = v ?? '';
        }
        campo.dispatchEvent?.(new CustomEvent('riempito'));
        if (campo.id) window.tinymce?.get(campo.id)?.setContent(v ?? '');
    });
};
const apri = (modale) => window.bootstrap.Modal.getOrCreateInstance(modale).show();
document.addEventListener('click', (e) => {
    const giorno = e.target.closest('[data-giorno]');
    // Nel calendario vale tutta la casella, tranne gli eventi già presenti.
    const comando = e.target.closest('[data-modale]') ?? (giorno && !e.target.closest('details, a, button') ? giorno.querySelector('[data-modale]') : null);
    const modale = comando && document.querySelector(comando.dataset.modale);
    if (!modale || e.ctrlKey || e.metaKey) return;
    e.preventDefault();
    modale.querySelector('.modal-body .alert-danger')?.remove();
    riempi(modale, JSON.parse(comando.dataset.dati ?? '{}'));
    apri(modale);
});
document.querySelectorAll('.modal[data-apri]').forEach(apri);

// Immagini: caricamento dall'editor e scelta dalla raccolta a quadratini.
const inviaImmagine = async (campo, url, dati) => {
    const r = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': campo.form.elements._token.value, Accept: 'application/json' }, body: dati }).catch(() => null);
    const esito = await r?.json().catch(() => ({})) ?? {};
    if (!r?.ok) throw new Error(esito.message || 'Immagine non caricata.');
    return esito.location;
};
const scegliImmagine = (url) => new Promise((ok) => {
    const finestra = Object.assign(document.createElement('dialog'), { className: 'raccolta' });
    finestra.setAttribute('aria-label', 'Scegli un\'immagine');
    finestra.innerHTML = '<div class="d-flex gap-2 align-items-center mb-3"><input type="search" class="form-control" placeholder="Cerca per nome o parola chiave" aria-label="Cerca per nome o parola chiave"><button type="button" class="btn btn-outline-primary btn-sm" data-fine>Chiudi</button></div><p role="status"></p><ul class="quadratini"></ul><button type="button" class="btn btn-outline-primary btn-sm" data-altre hidden>Mostra altre</button>';
    const [cerca, lista, altre, stato] = ['input', 'ul', '[data-altre]', 'p'].map((s) => finestra.querySelector(s));
    let pagina = 1, attesa = null, giro = 0;
    const mostra = async (nuova) => {
        pagina = nuova ? 1 : pagina + 1;
        const mio = ++giro;
        const r = await fetch(`${url}?${new URLSearchParams({ q: cerca.value, page: pagina })}`, { headers: { Accept: 'application/json' } }).then((x) => (x.ok ? x.json() : null)).catch(() => null);
        if (mio !== giro) return;
        if (nuova) lista.replaceChildren();
        (r?.immagini ?? []).forEach((i) => {
            const b = Object.assign(document.createElement('button'), { type: 'button' });
            b.append(Object.assign(document.createElement('img'), { src: i.miniatura, alt: '', loading: 'lazy' }), Object.assign(document.createElement('span'), { textContent: i.nome }));
            b.addEventListener('click', () => { ok(i); finestra.close(); });
            const li = document.createElement('li');
            li.append(b);
            lista.append(li);
        });
        altre.hidden = !r?.altre;
        stato.textContent = !r ? 'Elenco non disponibile: riprova.' : lista.children.length ? '' : 'Nessuna immagine trovata.';
    };
    cerca.addEventListener('input', () => { clearTimeout(attesa); attesa = setTimeout(() => mostra(true), 250); });
    altre.addEventListener('click', () => mostra(false));
    finestra.addEventListener('click', (e) => { if (e.target === finestra || e.target.closest('[data-fine]')) finestra.close(); });
    finestra.addEventListener('close', () => { finestra.remove(); ok(null); });
    document.body.append(finestra);
    finestra.showModal();
    mostra(true);
});
document.querySelectorAll('[data-scegli]').forEach((box) => {
    const valore = box.querySelector('input[type=hidden]');
    const anteprima = box.querySelector('img');
    const togli = box.querySelector('[data-togli]');
    const mostra = () => {
        anteprima.hidden = togli.hidden = !valore.value;
        if (valore.value) anteprima.src = box.dataset.miniature + valore.value; else anteprima.removeAttribute('src');
        valore.dispatchEvent(new Event('change', { bubbles: true }));
    };
    valore.addEventListener('riempito', mostra);
    togli.addEventListener('click', () => { valore.value = ''; mostra(); });
    box.querySelector('[data-apri]').addEventListener('click', async () => {
        const img = await scegliImmagine(box.dataset.scegli);
        if (img) { valore.value = img.id; mostra(); }
    });
});

// Immagini arrivate incollando un testo: quelle di altri siti si fanno scaricare e controllare dal registro, quelle di Word si leggono dagli appunti.
const immaginiWord = (rtf) => {
    const trovate = [];
    for (let da = rtf.indexOf('{\\pict'); da >= 0; da = rtf.indexOf('{\\pict', da + 1)) {
        let livello = 0, fine = da, testo = '';
        for (; fine < rtf.length; fine++) {
            const c = rtf[fine];
            if (c === '{') livello++;
            else if (c === '}') { if (--livello === 0) break; testo += ' '; } else if (livello === 1) testo += c;
        }
        const tipo = /\\(png|jpeg)blip/.exec(testo)?.[1];
        const cifre = /\s([\da-fA-F\s]{40,})$/.exec(testo)?.[1].replace(/\s/g, '');
        if (tipo && cifre) trovate.push(new Blob([Uint8Array.from(cifre.match(/../g), (x) => parseInt(x, 16))], { type: `image/${tipo}` }));
        da = fine;
    }
    return trovate;
};
const daIncollare = (src) => /^(https?:)?\/\//i.test(src) && !new URL(src, location.href).href.startsWith(`${location.origin}/`);
const portaDentro = async (ed, campo, diWord = []) => {
    const fuori = ed.dom.select('img').filter((i) => !i.dataset.arrivo && (daIncollare(i.getAttribute('src') ?? '') || /^file:/i.test(i.getAttribute('src') ?? '')));
    if (!fuori.length) return;
    fuori.forEach((i) => { i.dataset.arrivo = '1'; });
    ed.setProgressState(true);
    const errori = [];
    for (const img of fuori) {
        try {
            let dati;
            if (/^file:/i.test(img.getAttribute('src'))) {
                dati = diWord.shift();
                if (!dati) throw new Error('Un\'immagine del documento non è arrivata con il testo: copiala da sola, oppure usa il pulsante Immagine.');
            } else {
                const r = await fetch(campo.dataset.scarica, { method: 'POST', headers: { 'X-CSRF-TOKEN': campo.form.elements._token.value, Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ url: new URL(img.getAttribute('src'), location.href).href }) }).catch(() => null);
                if (!r?.ok) throw new Error((await r?.json().catch(() => null))?.message || 'Immagine non scaricata.');
                dati = await r.blob();
            }
            const testo = await new Promise((ok) => { const l = new FileReader(); l.onload = () => ok(l.result); l.readAsDataURL(dati); });
            const id = `incollata${Date.now()}${Math.random().toString(36).slice(2)}`;
            const blob = ed.editorUpload.blobCache.create(id, dati, testo.split(',')[1]);
            ed.editorUpload.blobCache.add(blob);
            ed.dom.setAttribs(img, { src: blob.blobUri(), 'data-mce-src': null, srcset: null, 'data-arrivo': null });
        } catch (e) { errori.push(e.message); ed.dom.remove(img); }
    }
    await ed.uploadImages();
    ed.setProgressState(false);
    ed.save();
    if (errori.length) window.avvisa(`${errori.length === 1 ? 'Un\'immagine non è stata inserita.' : `${errori.length} immagini non sono state inserite.`} ${[...new Set(errori)].join(' ')}`);
};

// Editor per circolari, verbali e comunicazioni. Senza JavaScript resta un normale campo di testo.
const campiEditor = document.querySelectorAll('textarea[data-editor]');
if (campiEditor.length) {
    const base = new URL('../', document.querySelector('script[src*="js/registro.js"]').src).href;
    const carica = (src) => new Promise((ok, no) => document.head.append(Object.assign(document.createElement('script'), { src: base + src, onload: ok, onerror: no })));
    carica('vendor/tinymce/tinymce.min.js').then(() => carica('js/editor-it.js')).then(() => {
        campiEditor.forEach((campo) => {
            const breve = campo.dataset.editor === 'breve';
            // Nel sito della scuola si inseriscono anche immagini, file e collegamenti ad altre pagine.
            const sito = campo.dataset.editor === 'sito';
            const immagini = Boolean(campo.dataset.carica) && campo.form;
            const pulsanti = immagini ? ` | image${campo.dataset.raccolta ? ' raccolta' : ''}` : '';
            const elenco = (cosa) => (ok) => fetch(`${campo.dataset.elenchi}/${cosa}`, { headers: { Accept: 'application/json' } }).then((r) => r.json()).then(ok).catch(() => ok([]));
            const bloccato = campo.matches(':disabled');
            const inserti = JSON.parse(campo.dataset.inserisci ?? '[]');
            campo.removeAttribute('required');
            window.tinymce.init({
                target: campo,
                license_key: 'gpl',
                base_url: base + 'vendor/tinymce',
                suffix: '.min',
                language: 'it',
                language_load: false,
                height: breve ? 220 : 480,
                menubar: false,
                promotion: false,
                disabled: bloccato,
                plugins: `lists link table wordcount${immagini ? ' image' : ''}${sito ? ' code' : ''}`,
                toolbar: breve ? `bold italic underline | bullist numlist | link${pulsanti} | removeformat`
                    : `undo redo | blocks | bold italic underline${pulsanti} | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | table link | removeformat${sito ? ' code' : ''}${inserti.length ? ' | delibere' : ''}${campo.dataset.anteprima ? ' | anteprima' : ''}`,
                block_formats: 'Paragrafo=p; Titolo=h2; Sottotitolo=h3',
                table_use_colgroups: false,
                table_sizing_mode: 'relative',
                table_default_attributes: {},
                table_default_styles: { width: '100%' },
                table_advtab: false, table_cell_advtab: false, table_row_advtab: false,
                table_toolbar: 'tableinsertrowafter tableinsertcolafter | tabledeleterow tabledeletecol | tabledelete',
                link_target_list: false,
                ...(sito ? {
                    link_list: elenco('collegamenti'),
                    link_class_list: [{ title: 'Collegamento', value: '' }, { title: 'Pulsante', value: 'btn btn-primary' }, { title: 'Pulsante chiaro', value: 'btn btn-outline-primary' }],
                } : {}),
                paste_data_images: Boolean(immagini),
                ...(immagini ? {
                    image_description: true,
                    images_file_types: 'jpg,jpeg,png,gif,webp',
                    images_upload_handler: (blob) => {
                        const dati = new FormData();
                        dati.append('file', blob.blob(), blob.filename());
                        // Se il caricamento non riesce l'immagine si toglie: nel testo non deve restare una copia inutilizzabile.
                        return inviaImmagine(campo, campo.dataset.carica, dati).catch((e) => { throw { message: e.message, remove: true }; });
                    },
                } : {}),
                convert_urls: false,
                content_style: 'body{font-family:"Titillium Web",Arial,sans-serif;font-size:16px;line-height:1.5;margin:12px} table{border-collapse:collapse} td,th{border:1px solid #888;padding:4px 6px} img{max-width:100%;height:auto}',
                setup: (ed) => {
                    ed.on('change input undo redo', () => ed.save());
                    if (immagini) {
                        let diWord = [];
                        ed.on('paste', (e) => { diWord = immaginiWord(e.clipboardData?.getData('text/rtf') ?? ''); });
                        // Vale per testo incollato, trascinato o immagine indicata con il suo indirizzo.
                        ed.on('SetContent ExecCommand', () => { campo.arrivi = (campo.arrivi ?? Promise.resolve()).then(() => portaDentro(ed, campo, diWord)).catch(() => ed.setProgressState(false)); });
                    }
                    ed.ui.registry.addButton('raccolta', { icon: 'gallery', tooltip: 'Scegli dalla raccolta', onAction: async () => {
                        const img = await scegliImmagine(campo.dataset.raccolta);
                        if (!img) return;
                        try {
                            const dati = new FormData();
                            dati.append('id', img.id);
                            const src = campo.dataset.copia ? await inviaImmagine(campo, campo.dataset.copia, dati) : img.url;
                            ed.insertContent(ed.dom.createHTML('img', { src, alt: img.alt }));
                        } catch (e) { window.avvisa(e.message); }
                    } });
                    // PDF con dati inventati in una nuova scheda, dal testo di adesso anche se non è salvato.
                    ed.ui.registry.addButton('anteprima', { icon: 'preview', text: 'Anteprima PDF', tooltip: 'Apri il PDF con dati inventati', onAction: () => {
                        const modulo = Object.assign(document.createElement('form'), { method: 'post', action: campo.dataset.anteprima, target: '_blank', hidden: true });
                        Object.entries({ _token: campo.form.elements._token.value, testo: ed.getContent() }).forEach(([name, value]) => modulo.append(Object.assign(document.createElement('textarea'), { name, value })));
                        document.body.append(modulo);
                        modulo.submit();
                        modulo.remove();
                    } });
                    // Delibere già registrate, da inserire dove si trova il cursore.
                    ed.ui.registry.addMenuButton('delibere', { text: 'Inserisci delibera', fetch: (ok) => ok(inserti.map(([text, html]) => ({ type: 'menuitem', text, onAction: () => ed.insertContent(html) }))) });
                },
            });
        });
    }).catch(() => {});
    // Chi salva subito dopo aver incollato una foto aspetta che sia caricata.
    document.addEventListener('submit', (e) => {
        const editor = [...e.target.querySelectorAll('textarea[data-editor]')].map((t) => window.tinymce?.get(t.id)).filter((ed) => ed && [...ed.getBody().querySelectorAll('img')].some((i) => /^(blob|data|file):/.test(i.src) || i.dataset.arrivo || daIncollare(i.getAttribute('src') ?? '')));
        if (!editor.length) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        Promise.all(editor.map(async (ed) => { await ed.getElement().arrivi; await ed.uploadImages(); ed.dom.remove(ed.dom.select('img[src^="blob:"],img[src^="data:"],img[src^="file:"]').concat(ed.dom.select('img').filter((i) => daIncollare(i.getAttribute('src') ?? '')))); ed.save(); })).then(() => e.target.requestSubmit(e.submitter));
    }, true);
    // Le finestre dell'editor stanno fuori dalla modale: senza questo il cursore non ci entra.
    document.addEventListener('focusin', (e) => { if (e.target.closest('.tox-tinymce-aux, .tox-dialog, .raccolta')) e.stopImmediatePropagation(); }, true);
}

// Classe: solo gli indirizzi validi per ordine e anno di corso, con le ore del quadro.
document.querySelectorAll('[data-indirizzi]').forEach((select) => {
    const { anno, ordine, ore_settimanali: ore } = select.form.elements;
    const aggiorna = () => {
        const coorte = Number(select.dataset.indirizzi) - Number(anno.value || 1) + 1;
        [...select.options].filter((o) => o.value).forEach((o) => {
            const d = o.dataset;
            const vale = d.ordine === ordine.value && (!d.da || coorte >= Number(d.da)) && (!d.a || coorte <= Number(d.a)) && Number(anno.value || 1) <= d.ore.split(' ').length;
            o.hidden = o.disabled = !vale;
        });
        select.querySelectorAll('optgroup').forEach((g) => { g.hidden = [...g.children].every((o) => o.hidden); });
        if (select.selectedOptions[0]?.disabled) select.value = '';
    };
    const proponi = () => {
        const valore = select.selectedOptions[0]?.dataset.ore?.split(' ')[Number(anno.value) - 1];
        // Le ore della classe sono quelle del primo indirizzo.
        if (valore && select.name === 'indirizzo_id') ore.value = valore;
    };
    [anno, ordine].forEach((c) => c.addEventListener('change', () => { aggiorna(); proponi(); }));
    select.addEventListener('change', proponi);
    aggiorna();
});

// Cattedre: le materie dipendono dal quadro orario delle classi scelte.
document.querySelectorAll('[data-quadri]').forEach((select) => {
    const quadri = JSON.parse(select.dataset.quadri);
    const { tipo, ore_settimanali: ore } = select.form.elements;
    const classi = select.form.elements['classi[]'];
    const nota = select.form.querySelector('[data-ammesse]');
    const scelte = () => [...classi.selectedOptions].map((o) => quadri[o.value]).filter(Boolean);
    const dettaglio = () => {
        const riga = scelte().map((q) => q[select.selectedOptions[0]?.dataset.nome]).find(Boolean);
        nota.textContent = riga ? `Classi di concorso ammesse: ${riga[1].join(', ')}.` : '';
        if (riga) ore.value = riga[0];
    };
    const aggiorna = () => {
        const libera = ['potenziamento', 'sostegno'].includes(tipo.value);
        [...select.options].forEach((o) => {
            o.hidden = o.disabled = !(libera || ['civica', 'sostegno', 'alternativa', 'studio'].includes(o.dataset.tipo) || scelte().every((q) => q[o.dataset.nome]));
        });
        if (select.selectedOptions[0]?.disabled) select.value = [...select.options].find((o) => !o.disabled)?.value ?? '';
        dettaglio();
    };
    [classi, tipo].forEach((c) => c.addEventListener('change', aggiorna));
    select.addEventListener('change', dettaglio);
    aggiorna();
});

// Orario: colore delle ore non disponibili e scambio di due ore nella bozza.
document.querySelectorAll('.disponibilita').forEach((s) => s.addEventListener('change', () => { s.dataset.stato = s.value; }));
document.querySelectorAll('[data-scambio]').forEach((tabella) => {
    const modulo = document.getElementById('scambio');
    const pulsanti = [...tabella.querySelectorAll('[data-cella]')];
    const testo = (scelto) => pulsanti.forEach((b) => {
        b.setAttribute('aria-pressed', String(b === scelto));
        b.closest('td').classList.toggle('scelta', b === scelto);
        b.firstElementChild.textContent = scelto ? (b === scelto ? 'Annulla' : 'Metti qui') : 'Sposta';
    });
    let primo = null;
    tabella.addEventListener('click', (e) => {
        const b = e.target.closest('[data-cella]');
        if (!b) return;
        if (primo && primo !== b) {
            modulo.elements.da.value = primo.dataset.cella;
            modulo.elements.a.value = b.dataset.cella;
            modulo.submit();
            return;
        }
        primo = primo === b ? null : b;
        testo(primo);
    });
});

// Operazioni lunghe: il pulsante mostra che il lavoro è in corso.
document.addEventListener('submit', (e) => {
    const attesa = e.target.dataset.attesa;
    if (!attesa || e.defaultPrevented) return;
    const b = e.target.querySelector('button:not([type=button])');
    setTimeout(() => { b.disabled = true; b.textContent = `${attesa}…`; }, 0);
});

// Elenchi di caselle: "Tutti" seleziona o deseleziona il gruppo.
document.addEventListener('click', (e) => {
    const gruppo = e.target.closest('[data-tutti]')?.closest('[data-gruppo-caselle]');
    if (!gruppo) return;
    const caselle = [...gruppo.querySelectorAll('input[type=checkbox]')];
    const segna = caselle.some((c) => !c.checked);
    caselle.forEach((c) => { c.checked = segna; });
});

// Nuova riunione: classi o materie secondo il tipo, con il suo ordine del giorno.
document.querySelectorAll('[data-riunione]').forEach((modulo) => {
    const tipi = JSON.parse(modulo.dataset.riunione);
    const { tipo_id: tipo, odg } = modulo.elements;
    let proposto = '';
    const aggiorna = () => {
        const t = tipi[tipo.value];
        modulo.querySelectorAll('[data-ambito]').forEach((b) => { b.hidden = b.dataset.ambito !== t?.ambito; });
        modulo.querySelectorAll('[data-solo-scrutinio]').forEach((b) => { b.hidden = !t?.scrutinio; });
        if (odg.value === proposto) odg.value = proposto = t?.odg ?? '';
    };
    tipo.addEventListener('change', aggiorna);
    aggiorna();
});

// Riunione in corso: votazioni aggiornate senza ricaricare, tranne mentre si sta scegliendo una risposta.
document.querySelectorAll('[data-aggiorna]').forEach((riquadro) => {
    setInterval(async () => {
        if (document.hidden || riquadro.contains(document.activeElement) || riquadro.querySelector('input[type=radio]:checked')) return;
        const r = await fetch(riquadro.dataset.aggiorna, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).catch(() => null);
        if (r?.ok && !r.redirected) riquadro.innerHTML = await r.text();
    }, 5000);
});

document.addEventListener('click', (e) => {
    if (e.target.closest('[data-tutti-presenti]')) {
        e.target.closest('form').querySelectorAll('[data-presenza]').forEach((s) => { if (!s.value) s.value = 'presente'; });
    }
});

// Convocazione: il messaggio pronto compila oggetto e testo.
document.querySelectorAll('[data-messaggio]').forEach((s) => s.addEventListener('change', () => {
    const [oggetto, testo] = JSON.parse(s.dataset.testi)[s.value] ?? ['', ''];
    s.form.elements.oggetto.value = oggetto;
    s.form.elements.messaggio.value = testo;
}));

// Delibera: riporta i voti della votazione collegata.
document.querySelectorAll('[data-votazione]').forEach((s) => s.addEventListener('change', () => {
    const esito = JSON.parse(s.dataset.esiti)[s.value];
    if (esito) ['favorevoli', 'contrari', 'astenuti'].forEach((n, i) => { s.form.elements[n].value = esito[i] ?? 0; });
}));

// Firma disegnata, inviata come immagine JPEG su fondo bianco.
document.querySelectorAll('[data-firma]').forEach((modulo) => {
    const tela = modulo.querySelector('canvas');
    const c = tela.getContext('2d');
    let segni = 0;
    let premuto = false;
    const pulisci = () => { c.fillStyle = '#fff'; c.fillRect(0, 0, tela.width, tela.height); segni = 0; modulo.elements.immagine.value = ''; };
    const punto = (e) => { const r = tela.getBoundingClientRect(); return [(e.clientX - r.left) * tela.width / r.width, (e.clientY - r.top) * tela.height / r.height]; };
    pulisci();
    Object.assign(c, { lineWidth: 3, lineCap: 'round', lineJoin: 'round', strokeStyle: '#13274f' });
    tela.addEventListener('pointerdown', (e) => { premuto = true; tela.setPointerCapture(e.pointerId); c.beginPath(); c.moveTo(...punto(e)); });
    tela.addEventListener('pointermove', (e) => { if (!premuto) return; c.lineTo(...punto(e)); c.stroke(); segni += 1; });
    tela.addEventListener('pointerup', () => { premuto = false; if (segni > 5) modulo.elements.immagine.value = tela.toDataURL('image/jpeg', 0.8); });
    modulo.querySelector('[data-pulisci]').addEventListener('click', pulisci);
});

// Moduli per le famiglie: domande da aggiungere, ordinare e togliere. L'ordine è quello delle righe inviate.
document.querySelectorAll('[data-costruttore]').forEach((box) => {
    const lista = box.querySelector('[data-righe]');
    const modello = box.querySelector('template');
    let prossima = Date.now();
    const adatta = (riga) => {
        const tipo = riga.querySelector('[data-tipo-campo]')?.value;
        const opzioni = riga.querySelector('[data-opzioni]');
        if (!opzioni) return;
        const scala = tipo.startsWith('scala');
        opzioni.hidden = !scala && !['scelta', 'multipla'].includes(tipo);
        opzioni.querySelector('[data-per="scelta"]').hidden = scala;
        opzioni.querySelector('[data-per="scala"]').hidden = !scala;
    };
    const aggiungi = () => {
        const riga = document.createElement('div');
        prossima += 1;
        riga.innerHTML = modello.innerHTML.replaceAll('__n__', prossima);
        const nuova = riga.querySelector('[data-riga]');
        lista.append(nuova);
        adatta(nuova);
        return nuova;
    };
    lista.querySelectorAll('[data-riga]').forEach(adatta);
    if (!lista.children.length) aggiungi();
    box.querySelector('[data-aggiungi-riga]').addEventListener('click', () => aggiungi().querySelector('input:not([type=hidden])').focus());
    lista.addEventListener('change', (e) => { if (e.target.matches('[data-tipo-campo]')) adatta(e.target.closest('[data-riga]')); });
    lista.addEventListener('click', (e) => {
        const riga = e.target.closest('[data-riga]');
        const verso = e.target.closest('[data-sposta]')?.dataset.sposta;
        if (verso === 'su') riga.previousElementSibling?.before(riga);
        if (verso === 'giu') riga.nextElementSibling?.after(riga);
        if (verso) e.target.focus();
        if (e.target.closest('[data-togli-riga]')) riga.remove();
    });
});

// Archivio dei registri: crea i documenti a gruppi e mostra a che punto è.
document.querySelectorAll('form[data-archivia]').forEach((modulo) => {
    const pulsante = modulo.querySelector('button');
    const stato = modulo.querySelector('[data-stato]');
    const barra = modulo.querySelector('progress');
    modulo.addEventListener('submit', async (e) => {
        e.preventDefault();
        pulsante.disabled = true;
        barra.hidden = false;
        let restano = barra.max;
        while (restano > 0) {
            const r = await fetch(modulo.action, { method: 'POST', headers: { 'X-CSRF-TOKEN': modulo.elements._token.value, Accept: 'application/json' } }).then((x) => (x.ok ? x.json() : null)).catch(() => null);
            if (!r) {
                stato.textContent = 'Il lavoro si è interrotto. Premi di nuovo il pulsante: riprende da dove era arrivato.';
                pulsante.disabled = false;
                return;
            }
            restano = r.restano;
            barra.value = barra.max - restano;
            stato.textContent = restano ? `Ne restano ${restano}. Lascia aperta questa pagina.` : 'Finito.';
        }
        location.reload();
    });
});

// Copia del vecchio sito: la pagina aperta chiede un passo dopo l'altro.
document.querySelectorAll('[data-importazione]').forEach(async (box) => {
    const stato = box.querySelector('[data-stato]');
    const barra = box.querySelector('progress');
    const titolo = box.closest('section')?.querySelector('h2');
    let errori = 0;
    for (;;) {
        const r = await fetch(box.dataset.importazione, { method: 'POST', headers: { 'X-CSRF-TOKEN': box.dataset.token, Accept: 'application/json' } }).then((x) => (x.ok ? x.json() : null)).catch(() => null);
        if (!r) {
            errori += 1;
            if (errori > 3) {
                stato.textContent = 'Il lavoro si è interrotto. Ricarica la pagina: riprende da dove era arrivato.';
                return;
            }
        } else {
            errori = 0;
            if (!r.inCorso) break;
            if (titolo) titolo.textContent = r.stato;
            if (r.totale) {
                barra.max = r.totale;
                barra.value = r.fatte;
                stato.textContent = `${r.fatte} di ${r.totale}${r.ultima ? `: ${r.ultima}` : ''}`;
            } else if (r.testo) stato.textContent = r.testo;
            else stato.textContent = `${r.trovate} contenuti trovati finora`;
        }
        // Si aspetta solo dopo un errore o se sta già lavorando il comando automatico.
        if (!r || r.aspetta) await new Promise((ok) => setTimeout(ok, 5000));
    }
    location.reload();
});

// Protocollo: ricerca dei fascicoli e scelta di tutte le righe.
document.querySelectorAll('[data-fascicoli]').forEach((box) => {
    const campo = box.querySelector('input[type=search]');
    const esiti = box.querySelector('[data-esiti]');
    const scelti = box.querySelector('[data-scelti]');
    let attesa;
    let ultima = '';
    const cerca = async () => {
        const q = campo.value.trim();
        ultima = q;
        const trovati = q.length < 2 ? [] : await fetch(`${box.dataset.fascicoli}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : [])).catch(() => []);
        if (q !== ultima) return;
        esiti.replaceChildren(...trovati.map((f) => {
            const li = document.createElement('li');
            const b = Object.assign(document.createElement('button'), { type: 'button', textContent: f.nome });
            b.append(Object.assign(document.createElement('small'), { textContent: f.nota }));
            b.addEventListener('click', () => {
                if (![...scelti.querySelectorAll('input')].some((i) => i.value === f.valore)) {
                    const riga = document.createElement('li');
                    const togli = Object.assign(document.createElement('button'), { type: 'button', className: 'btn btn-link btn-xs', textContent: 'Togli' });
                    togli.setAttribute('aria-label', `Togli ${f.nome}`);
                    togli.addEventListener('click', () => riga.remove());
                    riga.append(Object.assign(document.createElement('input'), { type: 'hidden', name: 'fascicoli[]', value: f.valore }), f.nome, togli);
                    scelti.append(riga);
                }
                campo.value = '';
                esiti.replaceChildren();
                campo.focus();
            });
            li.append(b);
            return li;
        }));
        if (q.length > 1 && !trovati.length) esiti.append(Object.assign(document.createElement('li'), { className: 'text-secondary', textContent: 'Nessun fascicolo trovato.' }));
    };
    campo.addEventListener('input', () => { clearTimeout(attesa); attesa = setTimeout(cerca, 250); });
    campo.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); cerca(); } });
});
document.querySelectorAll('[data-spunta-tutti]').forEach((b) => b.addEventListener('click', () => {
    const caselle = document.querySelectorAll(`input[type=checkbox][form="${b.dataset.spuntaTutti}"]`);
    const tutte = [...caselle].every((c) => c.checked);
    caselle.forEach((c) => { c.checked = !tutte; });
}));

// Timbro di protocollo: l'esempio segue le scelte. Le misure sono in millimetri, come sul foglio.
document.querySelectorAll('[data-timbro]').forEach((modulo) => {
    const foglio = modulo.querySelector('[data-foglio]');
    const testo = foglio.querySelector('[data-testo-timbro]');
    const cornice = foglio.querySelector('[data-cornice]');
    const [W, H] = [210, 297];
    const disegna = () => {
        const c = modulo.elements;
        const verticale = ['sinistra', 'destra'].includes(c.posizione.value);
        const d = Number(c.distanza.value) || 0;
        let corpo = Math.min(16, Math.max(6, Number(c.corpo.value) || 9)) * 0.3528;
        testo.style.fontSize = `${corpo}px`;
        const spazio = (verticale ? H : W) - 20;
        const naturale = testo.getComputedTextLength();
        if (naturale > spazio) { corpo *= spazio / naturale; testo.style.fontSize = `${corpo}px`; }
        const larga = testo.getComputedTextLength() + 5;
        const alta = corpo * 1.7;
        const [x, y, gira] = {
            sinistra: [d + alta / 2, H / 2, -90], destra: [W - d - alta / 2, H / 2, 90],
            'alto-sinistra': [d + larga / 2, d + alta / 2, 0], 'alto-centro': [W / 2, d + alta / 2, 0], 'alto-destra': [W - d - larga / 2, d + alta / 2, 0],
        }[c.posizione.value];
        foglio.querySelector('[data-gruppo-timbro]').setAttribute('transform', `translate(${x} ${y}) rotate(${gira})`);
        Object.entries({ x: -larga / 2, y: -alta / 2, width: larga, height: alta }).forEach(([k, v]) => cornice.setAttribute(k, v));
        testo.setAttribute('fill', c.colore.value);
        cornice.setAttribute('stroke', c.cornice.checked ? c.colore.value : 'none');
        const codici = c.contrassegno.checked;
        foglio.querySelector('[data-codici]').toggleAttribute('hidden', !codici);
        const f = (H - 28) / H;
        foglio.querySelector('[data-pagina]').setAttribute('transform', codici ? `translate(${W * (1 - f) / 2} 0) scale(${f})` : '');
    };
    modulo.addEventListener('input', disegna);
    modulo.addEventListener('change', disegna);
    document.fonts.ready.then(disegna);
});

// Griglia delle valutazioni: una casella vuota apre un voto, il numero della colonna quelli di tutta la classe.
document.querySelector('.griglia-voti')?.addEventListener('click', (e) => {
    const cella = e.target.closest('[data-cella]');
    const colonna = e.target.closest('[data-colonna]');
    const riga = cella?.closest('tr');
    if (cella) {
        const [alunno, tipo, numero, data] = cella.dataset.cella.split('|');
        const prova = JSON.parse([...document.querySelectorAll('[data-colonna]')].map((b) => b.dataset.colonna).find((j) => { const p = JSON.parse(j); return p.tipo === tipo && p.colonna === Number(numero) && p.min <= data && data <= p.max; }) ?? '{}');
        const modale = document.querySelector('#modale-nuovo-voto');
        modale.querySelector('.modal-body .alert-danger')?.remove();
        riempi(modale, { titolo: riga.querySelector('.chi span:nth-child(2)').firstChild.textContent.trim(), testi: { prova: `${prova.nome}, colonna ${numero}` }, campi: { alunno_id: alunno, tipo, colonna: numero, data: prova.data ?? data, voto: '', senza_voto: false, descrizione: prova.descrizione ?? '', peso: prova.peso ?? 100, commento: '', nota_interna: '' } });
        apri(modale);
    } else if (colonna) {
        const p = JSON.parse(colonna.dataset.colonna);
        const modale = document.querySelector('#modale-colonna');
        modale.querySelector('.modal-body .alert-danger')?.remove();
        riempi(modale, { titolo: `${p.nome}, colonna ${p.colonna}`, campi: { tipo: p.tipo, colonna: p.colonna, data: p.data, descrizione: p.descrizione, peso: p.peso } });
        modale.querySelectorAll('[data-alunno]').forEach((r) => {
            const gia = p.voti[r.dataset.alunno];
            const [voto, nota, testo] = [r.querySelector('select'), r.querySelector('input'), r.querySelector('[data-gia]')];
            voto.value = nota.value = '';
            voto.hidden = voto.disabled = nota.disabled = testo.hidden = false;
            if (gia) { voto.hidden = voto.disabled = nota.disabled = true; testo.textContent = gia; } else testo.hidden = true;
        });
        apri(modale);
    }
});
document.querySelectorAll('[data-filtra]').forEach((campo) => campo.addEventListener('input', () => {
    const cerca = campo.value.trim().toLowerCase();
    document.querySelectorAll(`${campo.dataset.filtra} [data-nome]`).forEach((r) => { r.hidden = !r.dataset.nome.includes(cerca); });
}));
// Elezioni: ricerca di persone, spunte in blocco e scheda di voto.
document.querySelectorAll('[data-persone]:has([data-scelti])').forEach((box) => {
    const campo = box.querySelector('input[type=search]');
    const esiti = box.querySelector('[data-esiti]');
    const scelti = box.querySelector('[data-scelti]');
    const massimo = Number(box.dataset.massimo);
    const ruoli = box.dataset.ruoli ? JSON.parse(box.dataset.ruoli) : null;
    let attesa;
    let ultima = '';
    const aggiungi = (p) => {
        if (scelti.querySelector(`[data-persona="${p.valore}"]`)) return;
        if (massimo === 1) scelti.replaceChildren();
        if (scelti.children.length >= massimo) return;
        const riga = document.createElement('li');
        riga.dataset.persona = p.valore;
        riga.append(Object.assign(document.createElement('span'), { textContent: p.nome }));
        if (ruoli) {
            const scelta = Object.assign(document.createElement('select'), { name: `${box.dataset.nome}[${p.valore}]` });
            scelta.setAttribute('aria-label', `Ruolo di ${p.nome}`);
            Object.entries(ruoli).forEach(([k, n]) => scelta.append(new Option(n, k)));
            scelta.value = p.ruolo ?? 'membro';
            riga.append(scelta);
        } else riga.append(Object.assign(document.createElement('input'), { type: 'hidden', name: box.dataset.nome, value: p.valore }));
        const togli = Object.assign(document.createElement('button'), { type: 'button', className: 'btn btn-link btn-xs', textContent: 'Togli' });
        togli.setAttribute('aria-label', `Togli ${p.nome}`);
        togli.addEventListener('click', () => { riga.remove(); campo.focus(); });
        riga.append(togli);
        scelti.append(riga);
    };
    JSON.parse(scelti.dataset.iniziali || '[]').forEach(aggiungi);
    const cerca = async () => {
        const q = campo.value.trim();
        ultima = q;
        const trovati = q.length < 2 ? [] : await fetch(`${box.dataset.persone}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : [])).catch(() => []);
        if (q !== ultima) return;
        esiti.replaceChildren(...trovati.map((p) => {
            const li = document.createElement('li');
            const b = Object.assign(document.createElement('button'), { type: 'button', textContent: p.nome });
            b.append(Object.assign(document.createElement('small'), { textContent: p.nota ?? '' }));
            b.addEventListener('click', () => { aggiungi(p); campo.value = ''; esiti.replaceChildren(); campo.focus(); });
            li.append(b);
            return li;
        }));
        if (q.length > 1 && !trovati.length) esiti.append(Object.assign(document.createElement('li'), { className: 'text-secondary', textContent: 'Nessuna persona trovata.' }));
    };
    campo.addEventListener('input', () => { clearTimeout(attesa); attesa = setTimeout(cerca, 250); });
    campo.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); cerca(); } });
});
document.querySelectorAll('[data-spunta-elenco]').forEach((b) => b.addEventListener('click', () => {
    const caselle = document.querySelectorAll(`${b.dataset.spuntaElenco} input[type=checkbox]`);
    const tutte = [...caselle].every((c) => c.checked);
    caselle.forEach((c) => { c.checked = !tutte; });
}));
document.querySelectorAll('form[data-voto]').forEach((modulo) => {
    const massimo = Number(modulo.dataset.voto);
    const bianca = modulo.querySelector('[name=bianca]');
    const preferenze = [...modulo.querySelectorAll('[name="preferenze[]"]')];
    modulo.addEventListener('change', (e) => {
        const c = e.target;
        if (c === bianca) {
            if (bianca.checked) modulo.querySelectorAll('[name=lista], [name="preferenze[]"]').forEach((x) => { x.checked = false; });
        } else if (c.checked) {
            bianca.checked = false;
            if (c.name === 'lista') preferenze.forEach((x) => { if (x.dataset.lista !== c.value) x.checked = false; });
            if (c.dataset.lista) {
                modulo.querySelector(`[name=lista][value="${c.dataset.lista}"]`).checked = true;
                preferenze.forEach((x) => { if (x.dataset.lista !== c.dataset.lista) x.checked = false; });
            }
        }
        // Raggiunto il numero di preferenze le altre si spengono; con una sola, la nuova scelta sostituisce la vecchia.
        if (massimo === 1 && c.name === 'preferenze[]' && c.checked) preferenze.forEach((x) => { if (x !== c) x.checked = false; });
        const lista = modulo.querySelector('[name=lista]:checked')?.value;
        const pieno = massimo > 1 && preferenze.filter((x) => x.checked).length >= massimo;
        preferenze.forEach((x) => { x.disabled = pieno && !x.checked && (!x.dataset.lista || x.dataset.lista === lista); });
    });
    const filtro = modulo.querySelector('[data-filtra-voto]');
    filtro?.addEventListener('input', () => preferenze.forEach((x) => { x.closest('label').hidden = !x.checked && !x.closest('label').textContent.toLowerCase().includes(filtro.value.trim().toLowerCase()); }));
    filtro?.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
});

// Scheda dello studente nel registro di classe: i dati si chiedono solo quando servono.
document.addEventListener('click', async (e) => {
    const nome = e.target.closest('[data-scheda]');
    const modale = nome && document.querySelector(nome.dataset.scheda);
    if (!modale || e.ctrlKey || e.metaKey) return;
    e.preventDefault();
    const corpo = modale.querySelector('.modal-body');
    modale.querySelector('[data-titolo]').textContent = nome.textContent;
    corpo.textContent = 'Un momento...';
    modale.dataset.url = nome.href;
    apri(modale);
    try {
        const r = await fetch(nome.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (!r.ok || r.redirected) throw new Error();
        const html = await r.text();
        if (modale.dataset.url === nome.href) corpo.innerHTML = html;
    } catch { corpo.textContent = 'Non è stato possibile leggere i dati. Riprova.'; }
});

// Classe virtuale: parti del modulo che servono solo con una certa scelta.
document.querySelectorAll('[data-svela]').forEach((box) => {
    const aggiorna = () => {
        const scelto = box.querySelector(':scope > label input:checked')?.value;
        box.querySelectorAll('[data-se]').forEach((p) => { p.hidden = p.dataset.se !== scelto; });
    };
    box.addEventListener('change', aggiorna);
    aggiorna();
});
// Una spunta che mostra o nasconde i campi collegati, e una scelta che mostra solo i suoi.
document.querySelectorAll('[data-accende]').forEach((spunta) => {
    const campi = document.querySelector(spunta.dataset.accende);
    const scelta = campi.querySelector('select[name$="[modo]"]');
    const aggiorna = () => {
        campi.hidden = !spunta.checked;
        campi.querySelectorAll('[data-se]').forEach((p) => { p.hidden = p.dataset.se !== (scelta?.value ?? 'smtp'); });
    };
    spunta.addEventListener('change', aggiorna);
    scelta?.addEventListener('change', aggiorna);
    aggiorna();
});
// "Aggiungi annuncio" apre il riquadro anche se la pagina è già aperta.
const apriAnnuncio = () => {
    const nuovo = window.location.hash === '#nuovo-annuncio' && document.querySelector('#nuovo-annuncio');
    if (nuovo) { nuovo.open = true; nuovo.scrollIntoView({ block: 'start' }); }
};
window.addEventListener('hashchange', apriAnnuncio);
document.addEventListener('click', (e) => { if (e.target.closest('a[href$="#nuovo-annuncio"]')) setTimeout(apriAnnuncio, 0); });
apriAnnuncio();
// Scelta singola: una sola risposta giusta.
document.addEventListener('change', (e) => {
    if (e.target.matches('[data-unica]') && e.target.checked) e.target.closest('[data-righe]').querySelectorAll('[data-unica]').forEach((c) => { c.checked = c === e.target; });
});
// Correzione: il voto proposto dalla griglia, da accettare con un clic.
document.querySelectorAll('[data-proposta]').forEach((proposta) => {
    const voto = document.querySelector('select[name=voto]');
    const griglia = document.querySelector('[data-griglia]');
    proposta.addEventListener('click', () => { voto.value = proposta.dataset.proposta; });
    griglia?.addEventListener('change', () => {
        const { livelli, giudizio } = JSON.parse(griglia.dataset.griglia);
        const criteri = [...griglia.querySelectorAll('fieldset')].map((f) => f.querySelector('input:checked'));
        if (criteri.includes(null)) return;
        const v = Math.max(1, Math.min(10, Math.round(40 * criteri.reduce((s, c) => s + livelli[c.value], 0) / (Math.max(...livelli) * criteri.length)) / 4));
        const intero = Math.floor(v);
        const valore = giudizio ? String(Math.max(5, Math.floor(v + .5))) : { 0: `${intero}`, .25: `${intero}+`, .5: `${intero}½`, .75: `${intero + 1}-` }[v - intero];
        proposta.dataset.proposta = valore;
        proposta.textContent = [...voto.options].find((o) => o.value === valore)?.textContent ?? valore;
        proposta.closest('p').hidden = false;
    });
});
// Quiz: le risposte si salvano da sole; il tempo vero lo tiene il server, qui si mostra soltanto.
document.querySelectorAll('form[data-quiz]').forEach((modulo) => {
    const stato = modulo.querySelector('[data-salvataggio]');
    const tempo = modulo.querySelector('[data-tempo]');
    let attesa = null, inviato = false, inCorso = false, daRifare = false, fine = modulo.dataset.secondi === undefined ? null : performance.now() + modulo.dataset.secondi * 1000;
    const conta = () => {
        modulo.querySelector('[data-fatte]').textContent = [...modulo.querySelectorAll('[data-domanda]')].filter((d) => [...d.querySelectorAll('input,textarea,select')].some((c) => (/radio|checkbox/.test(c.type) ? c.checked : c.value.trim() !== ''))).length;
    };
    const consegna = () => { if (inviato) return; modulo.dataset.confermato = '1'; modulo.requestSubmit(); };
    const salva = async () => {
        clearTimeout(attesa);
        if (inviato) return;
        // Un salvataggio alla volta: una risposta vecchia non deve arrivare dopo quella nuova.
        if (inCorso) { daRifare = true; return; }
        inCorso = true;
        stato.textContent = 'Salvataggio…';
        const dati = new FormData(modulo);
        dati.append('_method', 'PUT');
        const r = await fetch(modulo.dataset.quiz, { method: 'POST', body: dati, headers: { Accept: 'application/json' } }).catch(() => null);
        inCorso = false;
        const esito = await r?.json().catch(() => null);
        if (r?.ok && esito) {
            stato.textContent = 'Risposte salvate';
            if (esito.secondi !== null) fine = performance.now() + esito.secondi * 1000;
        } else if (r?.status === 409) { consegna(); return; } else {
            stato.textContent = r?.status === 419 || r?.status === 401 ? 'Sessione scaduta: ricarica la pagina' : 'Non salvato: riprovo';
            attesa = setTimeout(salva, 5000);
        }
        if (daRifare) { daRifare = false; salva(); }
    };
    modulo.addEventListener('input', () => { conta(); clearTimeout(attesa); attesa = setTimeout(salva, 900); });
    modulo.addEventListener('submit', (e) => { if (!e.defaultPrevented) { inviato = true; clearTimeout(attesa); } });
    window.addEventListener('beforeunload', (e) => { if (!inviato && (inCorso || /Non salvato|Salvataggio/.test(stato.textContent))) e.preventDefault(); });
    if (fine !== null) {
        const orologio = setInterval(() => {
            const s = Math.max(0, Math.ceil((fine - performance.now()) / 1000));
            tempo.textContent = `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
            tempo.closest('.quiz-barra').classList.toggle('quasi', s <= 60);
            if (s === 0) { clearInterval(orologio); consegna(); }
        }, 500);
    }
    conta();
});

// Libri di testo: si cerca nel catalogo e nei libri adottati nella regione, la scelta compila il modulo.
document.querySelectorAll('[data-cerca-libro]').forEach((riquadro) => {
    const campo = riquadro.querySelector('input');
    const elenco = riquadro.querySelector('.trovati');
    const stato = riquadro.querySelector('[role=status]');
    const aiuto = stato.textContent;
    let attesa;
    let turno = 0;
    const cerca = async (ovunque = false) => {
        const q = campo.value.trim();
        const mio = ++turno;
        if (q.length < 3) { elenco.replaceChildren(); stato.textContent = aiuto; return; }
        stato.textContent = ovunque ? 'Ricerca nel catalogo delle biblioteche…' : 'Ricerca in corso…';
        const libri = await fetch(`${riquadro.dataset.cercaLibro}?${new URLSearchParams(ovunque ? { q, ovunque: 1 } : { q })}`, { headers: { Accept: 'application/json' } }).then((r) => (r.ok ? r.json() : null)).catch(() => null);
        if (mio !== turno) return;
        stato.textContent = libri === null ? 'La ricerca non è riuscita: riprova.' : libri.length ? `Risultati: ${libri.length}. Scegli il libro.` : 'Nessun libro trovato: scrivi i dati qui sotto.';
        elenco.replaceChildren(...(libri ?? []).map((l) => {
            const b = Object.assign(document.createElement('button'), { type: 'button', textContent: (l.titolo || 'Titolo da scrivere') + (l.volume && l.volume !== 'U' ? ` vol. ${l.volume}` : '') });
            b.append(Object.assign(document.createElement('small'), { textContent: [l.autori, l.editore, l.uscita, l.isbn, l.prezzo == null ? null : `${Number(l.prezzo).toFixed(2).replace('.', ',')} €`].filter(Boolean).join(', ') }));
            b.addEventListener('click', () => {
                ['titolo', 'sottotitolo', 'autori', 'volume', 'editore', 'isbn', 'prezzo', 'versione'].forEach((n) => { campo.form.elements[n].value = l[n] ?? ''; });
                elenco.replaceChildren();
                stato.textContent = l.da === 'catalogo' ? 'Dati compilati.' : l.da === 'repertorio' ? 'Dati compilati. Controlla il prezzo: può essere cambiato.' : 'Dati compilati da un catalogo in rete. Controllali e aggiungi il prezzo.';
                campo.form.elements[l.titolo ? 'materia_id' : 'titolo'].focus();
            });
            const li = document.createElement('li');
            li.append(b);
            return li;
        }));
        // I risultati sono della scuola o del Ministero: se il libro non è fra questi, si cerca fuori.
        if (!ovunque && riquadro.dataset.ovunque && libri?.length && libri.every((l) => ['catalogo', 'repertorio'].includes(l.da))) {
            const altro = Object.assign(document.createElement('button'), { type: 'button', className: 'altrove', textContent: 'Non è fra questi? Cerca nel catalogo nazionale delle biblioteche' });
            altro.addEventListener('click', () => cerca(true));
            const li = document.createElement('li');
            li.append(altro);
            elenco.append(li);
        }
    };
    campo.addEventListener('input', () => { clearTimeout(attesa); attesa = setTimeout(() => cerca(), 350); });
    campo.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(attesa); cerca(); } });
});

// Tagliando per stampanti termiche: la pagina è larga quanto la carta e lunga quanto il testo.
const stampaTagliando = (modello) => {
    document.querySelector('iframe.tagliando')?.remove();
    const carta = Number(modello.dataset.carta) || 58, k = Math.min(1.5, carta / 58);
    const f = document.createElement('iframe');
    f.className = 'tagliando';
    f.title = 'Tagliando da stampare';
    f.setAttribute('aria-hidden', 'true');
    f.style.cssText = `position:fixed;left:-9999px;top:0;width:${carta}mm;height:100mm;border:0`;
    f.addEventListener('load', () => {
        const d = f.contentDocument, foglio = d.querySelector('main'), codice = d.querySelector('.codice span');
        // Il codice occupa tutta la riga, fino a un massimo.
        const mm = 96 / 25.4, largo = foglio.clientWidth - 10 * mm;
        const corpo = parseFloat(f.contentWindow.getComputedStyle(codice).fontSize);
        codice.style.fontSize = `${Math.min(9 * k * mm, corpo * largo / codice.offsetWidth * .98)}px`;
        // Mai più corta che larga: alcune stampanti la girerebbero.
        const alto = Math.max(Math.ceil(foglio.offsetHeight / mm) + 2, carta + 1);
        d.head.append(Object.assign(d.createElement('style'), { textContent: `@page { size: ${carta}mm ${alto}mm; margin: 0 }` }));
        f.contentWindow.focus();
        f.contentWindow.print();
    }, { once: true });
    f.srcdoc = `<!DOCTYPE html><html lang="it"><head><title>Codice per votare</title><style>
        * { margin: 0; box-sizing: border-box } body { font-family: Arial, sans-serif; color: #000; background: #fff }
        main { width: ${carta}mm; padding: 3mm 5mm 5mm; text-align: center; font-size: ${2.9 * k}mm; line-height: 1.3 }
        h1 { font-size: ${5.2 * k}mm; line-height: 1.15 } h1 span, .codice span { white-space: nowrap }
        .votazione { font-size: ${3.4 * k}mm; margin: ${1.5 * k}mm 0 ${2 * k}mm }
        .codice { font-weight: 700; line-height: 1.2; margin: ${2.5 * k}mm 0 } .codice span { display: inline-block; font-size: ${4 * k}mm }
    </style></head><body><main>${modello.innerHTML}</main></body></html>`;
    document.body.append(f);
};
document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-stampa-tagliando]');
    if (b) stampaTagliando(document.querySelector(b.dataset.stampaTagliando));
});
window.addEventListener('load', () => {
    const t = document.querySelector('template[data-carta][data-subito]');
    if (t) stampaTagliando(t);
});

// Seggio: il lettore di codici a barre scrive il codice fiscale come una tastiera, dovunque sia il cursore.
const seggio = document.querySelector('form[data-tessera]');
if (seggio) {
    const casella = seggio.elements.fiscale;
    const forma = /[A-Z]{6}[\dLMNP-V]{2}[A-Z][\dLMNP-V]{2}[A-Z][\dLMNP-V]{3}[A-Z]$/;
    let attesa;
    seggio.addEventListener('input', (e) => {
        clearTimeout(attesa);
        const letto = e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, '').match(forma);
        if (!letto) return;
        for (const c of [seggio.elements.cognome, seggio.elements.nome]) c.value = '';
        casella.value = letto[0];
        // Molti lettori premono anche Invio: si aspetta un attimo per non cercare due volte.
        attesa = setTimeout(() => seggio.requestSubmit(), 200);
    });
    seggio.addEventListener('submit', () => clearTimeout(attesa));
    document.addEventListener('keydown', (e) => {
        if (e.key.length === 1 && !e.ctrlKey && !e.altKey && !e.metaKey && document.activeElement === document.body) casella.focus();
    });
}

// Seggio: con "Altro documento" va scritto anche quale.
const documento = document.querySelector('select[data-documento]');
if (documento) {
    const altro = documento.form.querySelector('[data-altro-documento]');
    const aggiorna = () => {
        altro.hidden = documento.value !== 'altro';
        altro.querySelector('input').required = !altro.hidden;
    };
    documento.addEventListener('change', aggiorna);
    documento.addEventListener('riempito', aggiorna);
    aggiorna();
}
// Commenti: dopo la chiocciola si sceglie una persona del corso, con il mouse o con le frecce.
document.querySelectorAll('textarea[data-nomina]').forEach((campo, n) => {
    const nomi = [...(document.querySelector(campo.dataset.nomina)?.options ?? [])].map((o) => o.value);
    if (!nomi.length) return;
    const semplice = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const lista = Object.assign(document.createElement('ul'), { className: 'nomina', id: `nomina-${n}`, hidden: true });
    lista.setAttribute('role', 'listbox');
    lista.setAttribute('aria-label', 'Persone del corso');
    campo.after(lista);
    Object.entries({ role: 'combobox', 'aria-autocomplete': 'list', 'aria-controls': lista.id, 'aria-expanded': 'false' }).forEach(([k, v]) => campo.setAttribute(k, v));
    let scelta = 0;
    const cercato = () => campo.value.slice(0, campo.selectionStart).match(/(?:^|[^\p{L}\p{N}])@([\p{L}' ]{0,40})$/u)?.[1];
    const chiudi = () => { lista.hidden = true; campo.setAttribute('aria-expanded', 'false'); campo.removeAttribute('aria-activedescendant'); };
    const evidenzia = (i) => {
        const voci = [...lista.children];
        scelta = (i + voci.length) % voci.length;
        voci.forEach((v, k) => v.setAttribute('aria-selected', String(k === scelta)));
        voci[scelta].scrollIntoView({ block: 'nearest' });
        campo.setAttribute('aria-activedescendant', voci[scelta].id);
    };
    const inserisci = (nome) => {
        const fine = campo.selectionStart;
        const inizio = fine - cercato().length;
        campo.setRangeText(`${nome} `, inizio, fine, 'end');
        chiudi();
        campo.focus();
    };
    const mostra = () => {
        const testo = cercato();
        const parole = testo === undefined ? [] : semplice(testo).split(' ').filter(Boolean);
        const trovati = testo === undefined || nomi.some((x) => testo.startsWith(`${x} `)) ? [] : nomi.filter((x) => {
            const parti = semplice(x).split(/[ ']/);
            return parole.every((p) => semplice(x).startsWith(p) || parti.some((q) => q.startsWith(p)));
        });
        if (!trovati.length) { chiudi(); return; }
        lista.replaceChildren(...trovati.map((x, i) => {
            const v = Object.assign(document.createElement('li'), { id: `${lista.id}-${i}`, textContent: x });
            v.setAttribute('role', 'option');
            return v;
        }));
        lista.hidden = false;
        campo.setAttribute('aria-expanded', 'true');
        evidenzia(0);
    };
    campo.addEventListener('input', mostra);
    campo.addEventListener('click', mostra);
    campo.addEventListener('blur', () => setTimeout(chiudi, 150));
    lista.addEventListener('mousedown', (e) => { e.preventDefault(); const v = e.target.closest('li'); if (v) inserisci(v.textContent); });
    campo.addEventListener('keydown', (e) => {
        if (lista.hidden) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') evidenzia(scelta + (e.key === 'ArrowDown' ? 1 : -1));
        else if (e.key === 'Enter' || e.key === 'Tab') inserisci(lista.children[scelta].textContent);
        else if (e.key === 'Escape') chiudi();
        else return;
        e.preventDefault();
        e.stopPropagation();
    });
});
document.addEventListener('toggle', (e) => { if (e.target.matches?.('.rispondi[open]')) e.target.querySelector('textarea').focus(); }, true);

/* ---------- Caricamento dei file: riquadro dove trascinare o premere ---------- */
{
    const FILE = '<svg viewBox="0 0 48 48" aria-hidden="true"><path d="M12 5h16l10 10v26a2 2 0 0 1-2 2H12a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/><path d="M28 5v10h10"/><path d="M24 36V23m-5.5 5.5L24 23l5.5 5.5"/></svg>';
    const peso = (n) => (n < 1048576 ? `${Math.max(1, Math.round(n / 1024))} KB` : `${(n / 1048576).toFixed(1).replace('.', ',')} MB`);
    const conFile = (e) => [...(e.dataTransfer?.types ?? [])].includes('Files');

    // Trascinando non vale il filtro della finestra di scelta: i tipi ammessi si controllano qui.
    const ammesso = (file, tipi) => !tipi.length || tipi.some((t) => {
        if (t.startsWith('.')) return file.name.toLowerCase().endsWith(t);
        return t.endsWith('/*') ? file.type.startsWith(t.slice(0, -1)) : file.type === t;
    });

    const prepara = (campo) => {
        if (campo.closest('.caricamento')) return;
        const molti = campo.multiple;
        const tipi = campo.accept.toLowerCase().split(',').map((t) => t.trim()).filter(Boolean);
        const immagini = tipi.length > 0 && tipi.every((t) => t.startsWith('image/'));
        const cosa = immagini ? (molti ? 'le immagini' : "l'immagine") : (molti ? 'i file' : 'il file');
        const box = document.createElement('div');
        box.className = 'caricamento';
        box.innerHTML = `<div class="caricamento-area">${FILE}<span><strong>Trascina qui ${cosa}</strong> oppure premi per scegliere</span></div><p class="caricamento-errore" role="alert" hidden></p><ul class="caricamento-elenco" aria-live="polite"></ul>`;
        const [area, errore, elenco] = box.children;
        campo.before(box);
        area.append(campo);
        let scelti = [];

        const mostra = () => {
            const dati = new DataTransfer();
            scelti.forEach((f) => dati.items.add(f));
            campo.files = dati.files;
            area.classList.toggle('pieno', scelti.length > 0);
            elenco.replaceChildren(...scelti.map((f) => {
                const riga = document.createElement('li');
                if (/^image\/(png|jpeg|gif|webp)$/.test(f.type)) {
                    const img = new Image();
                    img.alt = '';
                    img.onload = img.onerror = () => URL.revokeObjectURL(img.src);
                    img.src = URL.createObjectURL(f);
                    riga.append(img);
                } else {
                    riga.insertAdjacentHTML('beforeend', FILE);
                }
                const nome = document.createElement('span');
                nome.textContent = f.name;
                const quanto = document.createElement('small');
                quanto.textContent = peso(f.size);
                const togli = document.createElement('button');
                togli.type = 'button';
                togli.className = 'btn-close';
                togli.setAttribute('aria-label', `Togli ${f.name}`);
                togli.addEventListener('click', () => {
                    scelti = scelti.filter((x) => x !== f);
                    mostra();
                    campo.focus();
                    campo.dispatchEvent(new CustomEvent('change', { bubbles: true, detail: 'tolto' }));
                });
                riga.append(nome, quanto, togli);
                return riga;
            }));
        };
        // Con più file, quelli nuovi si aggiungono ai precedenti.
        const accogli = (nuovi) => {
            const buoni = nuovi.filter((f) => ammesso(f, tipi));
            const no = nuovi.length - buoni.length;
            const troppi = !molti && buoni.length > 1;
            errore.textContent = no ? `${no === 1 ? 'Un file non è' : `${no} file non sono`} del tipo richiesto.` : (troppi ? 'Qui si carica un solo file: ho tenuto il primo.' : '');
            errore.hidden = !errore.textContent;
            if (molti) {
                const uguale = (a, b) => a.name === b.name && a.size === b.size && a.lastModified === b.lastModified;
                scelti = [...scelti, ...buoni.filter((f) => !scelti.some((x) => uguale(x, f)))];
            } else if (buoni.length) {
                scelti = [buoni[0]];
            }
            mostra();
        };
        campo.addEventListener('change', (e) => { if (e.detail !== 'tolto' && e.detail !== 'trascinato') accogli([...campo.files]); });
        let sopra = 0;
        const segna = (n) => { sopra = Math.max(0, n); area.classList.toggle('sopra', sopra > 0); };
        area.addEventListener('dragenter', (e) => { if (conFile(e)) { e.preventDefault(); segna(sopra + 1); } });
        area.addEventListener('dragleave', (e) => { if (conFile(e)) segna(sopra - 1); });
        area.addEventListener('dragover', (e) => { if (conFile(e)) { e.preventDefault(); e.dataTransfer.dropEffect = campo.disabled ? 'none' : 'copy'; } });
        area.addEventListener('drop', (e) => {
            if (!conFile(e)) return;
            e.preventDefault();
            segna(0);
            if (campo.disabled) return;
            // Le cartelle non hanno contenuto da caricare: si saltano.
            const voci = [...e.dataTransfer.items].filter((i) => i.kind === 'file' && !i.webkitGetAsEntry?.()?.isDirectory);
            accogli(voci.map((i) => i.getAsFile()).filter(Boolean));
            campo.dispatchEvent(new CustomEvent('change', { bubbles: true, detail: 'trascinato' }));
        });
        campo.form?.addEventListener('reset', () => { scelti = []; errore.hidden = true; setTimeout(mostra); });
    };
    document.querySelectorAll('input[type=file]').forEach(prepara);
    document.addEventListener('contenuto-nuovo', (e) => e.target.querySelectorAll('input[type=file]').forEach(prepara));

    // Un file lasciato fuori dal riquadro non deve far uscire dalla pagina.
    for (const tipo of ['dragover', 'drop']) document.addEventListener(tipo, (e) => { if (conFile(e) && !e.defaultPrevented) { e.preventDefault(); e.dataTransfer.dropEffect = 'none'; } });
}

/* ---------- Menu in alto: se non entra nello schermo, l'elenco più lungo si divide in colonne ---------- */
{
    const menu = document.getElementById('menu');
    const largo = window.matchMedia('(min-width: 1200px)');
    const adatta = (tendina) => {
        const elenchi = [...tendina.querySelectorAll('.testa-colonne ul')];
        elenchi.forEach((ul) => { ul.classList.remove('divisa'); ul.style.removeProperty('--righe'); });
        tendina.style.maxHeight = '';
        tendina.classList.remove('larga');
        if (!largo.matches) return;
        // Troppi gruppi affiancati: vanno a capo su più righe.
        if (tendina.scrollWidth > tendina.clientWidth + 1) tendina.classList.add('larga');
        const spazio = window.innerHeight - tendina.getBoundingClientRect().top - 12;
        for (let colonne = 2; colonne <= 3 && tendina.offsetHeight > spazio; colonne++) {
            for (const ul of elenchi) {
                const voci = ul.children.length;
                const altezza = voci * ul.children[0].offsetHeight;
                if (altezza <= spazio - 70) continue;
                ul.style.setProperty('--righe', Math.ceil(voci / colonne));
                ul.classList.add('divisa');
            }
        }
        // Su schermi bassissimi il resto si raggiunge scorrendo.
        if (tendina.offsetHeight > spazio) tendina.style.maxHeight = `${Math.max(160, spazio)}px`;
    };
    const aggiorna = (bottone) => {
        adatta(bottone.parentElement.querySelector('.dropdown-menu'));
        window.bootstrap?.Dropdown?.getInstance(bottone)?.update();
    };
    menu?.addEventListener('shown.bs.dropdown', (e) => aggiorna(e.target.closest('.dropdown').querySelector('[data-bs-toggle]')));
    window.addEventListener('resize', () => {
        const aperto = menu?.querySelector('[data-bs-toggle=dropdown].show');
        if (aperto) aggiorna(aperto);
    });
}

// Firma con la tessera: quando il programma sul computer ha finito si torna all'elenco.
document.querySelectorAll('[data-attendi-firme]').forEach((e) => {
    const guarda = () => fetch(e.dataset.attendiFirme, { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((r) => { if (r.mancano === 0) location.href = e.dataset.poi; }).catch(() => {});
    setInterval(guarda, 3000);
});

/* ---------- Richiesta di assemblea: chi ha lezione nelle ore scelte ---------- */
document.querySelectorAll('form[data-assemblea]').forEach((form) => {
    const orario = JSON.parse(form.dataset.assemblea);
    const { per, data, ora, durata, consenso } = form.elements;
    const aggiorna = () => {
        const istituto = per.value === 'istituto';
        form.querySelector('[data-solo-istituto]').hidden = !istituto;
        form.querySelector(`label[for="${consenso.id}"]`).textContent = istituto ? consenso.dataset.istituto : consenso.dataset.classe;
        [...durata.options].forEach((o) => { o.hidden = o.disabled = !istituto && Number(o.value) > 2; });
        if (durata.selectedOptions[0]?.disabled) durata.value = '2';
        const testo = form.querySelector('[data-docenti]');
        testo.textContent = '';
        const giorni = orario[per.value];
        if (istituto || !data.value || !ora.value || !giorni || !Object.keys(giorni).length) return;
        const giorno = new Date(`${data.value}T12:00`).getDay() || 7;
        const nomi = new Set();
        for (let n = 0; n < Number(durata.value); n++) (giorni[giorno]?.[Number(ora.value) + n] ?? []).forEach((x) => nomi.add(x));
        testo.textContent = nomi.size ? `In quelle ore: ${[...nomi].join(', ')}.` : 'In quelle ore la classe non ha lezione.';
    };
    form.addEventListener('change', aggiorna);
    aggiorna();
});

// Codice fiscale: sesso, data e luogo di nascita si ricavano mentre si scrive.
const ricavati = new WeakMap();
document.addEventListener('input', (e) => {
    const campo = e.target.closest?.('[data-cf]');
    if (!campo) return;
    clearTimeout(ricavati.get(campo));
    const nota = campo.closest('.form-group').querySelector('.form-text');
    const cf = campo.value.replace(/\s+/g, '').toUpperCase();
    campo.classList.remove('is-invalid');
    if (cf.length !== 16 && !/^\d{11}$/.test(cf)) return;
    ricavati.set(campo, setTimeout(async () => {
        const f = campo.form.elements;
        const r = await fetch(campo.dataset.cf, {
            method: 'POST', headers: { 'X-CSRF-TOKEN': f._token.value, Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ codice_fiscale: cf, cognome: f.cognome?.value, nome: f.nome?.value, adulto: campo.dataset.adulto === '1' }),
        }).then((x) => (x.ok ? x.json() : null)).catch(() => null);
        if (!r || campo.value.replace(/\s+/g, '').toUpperCase() !== cf) return;
        campo.classList.toggle('is-invalid', !r.valido);
        nota.setAttribute('role', 'status');
        nota.textContent = r.messaggio;
        Object.entries(r.dati ?? {}).forEach(([n, v]) => { if (f[n]) f[n].value = v; });
    }, 250));
});

// Anagrafica completa: si apre in una finestra e si salva senza lasciare la pagina.
document.addEventListener('click', async (e) => {
    const link = e.target.closest('[data-anagrafica]');
    const modale = link && document.querySelector('#anagrafica');
    if (!modale || e.ctrlKey || e.metaKey) return;
    e.preventDefault();
    const corpo = modale.querySelector('.modal-content');
    const avviso = (testo) => {
        corpo.innerHTML = '<div class="modal-header"><h2 class="modal-title h5" id="anagrafica-titolo">Anagrafica</h2></div><div class="modal-body"></div><div class="modal-footer"><button type="button" class="btn btn-outline-primary btn-sm" data-bs-dismiss="modal">Chiudi</button></div>';
        corpo.querySelector('.modal-body').textContent = testo;
    };
    avviso('Un momento...');
    modale.dataset.url = link.href;
    apri(modale);
    const html = await fetch(link.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then((r) => (r.ok && !r.redirected ? r.text() : null)).catch(() => null);
    if (modale.dataset.url !== link.href) return;
    if (html) {
        corpo.innerHTML = html;
        corpo.dispatchEvent(new CustomEvent('contenuto-nuovo', { bubbles: true }));
    }
    else avviso('Non è stato possibile leggere i dati. Riprova.');
});
document.addEventListener('click', (e) => {
    const modifica = e.target.closest('[data-anagrafica-modifica]');
    if (!modifica) return;
    const box = modifica.closest('.modal-content');
    box.querySelector('[data-vista]').hidden = true;
    box.querySelector('[data-anagrafica-modulo]').hidden = false;
    box.querySelector('[data-anagrafica-salva]').hidden = false;
    modifica.hidden = true;
    box.querySelector('[name="cognome"]').focus();
});
document.addEventListener('submit', async (e) => {
    const modulo = e.target.closest('[data-anagrafica-modulo]');
    if (!modulo) return;
    e.preventDefault();
    const box = modulo.closest('.modal-content');
    const salva = box.querySelector('[data-anagrafica-salva]');
    const errori = modulo.querySelector('[data-errori]');
    salva.disabled = true;
    modulo.querySelectorAll('.is-invalid').forEach((c) => c.classList.remove('is-invalid'));
    const r = await fetch(modulo.action, { method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(modulo) }).catch(() => null);
    if (r?.ok) { location.reload(); return; }
    const d = r?.status === 422 ? await r.json().catch(() => null) : null;
    errori.replaceChildren(...(d ? Object.values(d.errors ?? {}).flat() : ['Dati non salvati. Controlla la connessione e riprova.']).map((t) => Object.assign(document.createElement('p'), { textContent: t, className: 'mb-1' })));
    Object.keys(d?.errors ?? {}).forEach((n) => modulo.elements[n.replace(/\.(\w+)/g, '[$1]')]?.classList?.add('is-invalid'));
    errori.hidden = false;
    errori.scrollIntoView({ block: 'nearest' });
    salva.disabled = false;
});

// Mensa: "tutta la classe" spunta o toglie tutti gli alunni.
document.querySelectorAll('[data-mensa-scelta]').forEach((modulo) => {
    modulo.querySelector('[data-mensa-tutti]')?.addEventListener('change', (e) => modulo.querySelectorAll('input[name="alunni[]"]').forEach((s) => { s.checked = e.target.checked; }));
});

/* ---------- Copia di un indirizzo e passaggio di un file a un'altra app ---------- */
document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-copia]');
    if (!b) return;
    const campo = document.querySelector(b.dataset.copia);
    campo.select();
    // Senza https il browser non dà gli appunti: resta il comando di una volta.
    const fatto = await navigator.clipboard?.writeText(campo.value).then(() => true, () => false) || document.execCommand('copy');
    b.textContent = fatto ? 'Copiato' : 'Premi Ctrl+C';
});
document.querySelectorAll('[data-condividi]').forEach(async (b) => {
    const prova = new File([''], b.dataset.nome, { type: 'application/pdf' });
    if (!navigator.canShare?.({ files: [prova] })) return;
    // Il file si prepara prima: la condivisione deve partire subito dopo il tocco.
    const r = await fetch(b.dataset.condividi).catch(() => null);
    if (!r?.ok || r.redirected) return;
    const file = new File([await r.blob()], b.dataset.nome, { type: 'application/pdf' });
    b.hidden = false;
    document.querySelector('[data-aiuto-condividi]').hidden = false;
    b.addEventListener('click', () => navigator.share({ files: [file] }).catch(() => {}));
});

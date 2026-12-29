// Preparazione di un gioco del minisito: a sinistra i dati, a destra il gioco come lo vedono i lettori.
(() => {
    const casa = document.getElementById('crea-gioco');
    if (!casa) return;
    const gioco = JSON.parse(casa.dataset.gioco);
    const percorsi = JSON.parse(casa.dataset.percorsi);
    const d = gioco.dati;
    gioco.immagini = Array.isArray(gioco.immagini) ? {} : gioco.immagini;
    let versione = gioco.versione;
    let manca = gioco.manca;
    const $ = (id) => document.getElementById(id);
    const el = (tag, dati = {}, ...figli) => {
        const e = document.createElement(tag);
        Object.entries(dati).forEach(([k, v]) => { if (k.startsWith('on')) e.addEventListener(k.slice(2), v); else if (k in e && !k.includes('-') && k !== 'list') e[k] = v; else if (v !== null && v !== false) e.setAttribute(k, v); });
        e.append(...figli.flat().filter(Boolean));
        return e;
    };
    const chiama = async (url, opzioni = {}) => {
        const r = await fetch(url, { ...opzioni, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': casa.dataset.segno, ...(typeof opzioni.body === 'string' ? { 'Content-Type': 'application/json' } : {}) } });
        const esito = await r.json().catch(() => ({}));
        if (!r.ok) throw Object.assign(new Error(r.status === 419 || r.status === 401 ? 'La sessione è scaduta: accedi di nuovo in un\'altra scheda, poi riprova.' : esito.message || 'Operazione non riuscita.'), { codice: r.status });
        return esito;
    };

    // --- Salvataggio automatico e prova
    let attesa = null;
    let inCorso = false;
    let fermo = false;
    const scrivi = (t, errore = false) => { $('cg-stato').textContent = t; $('cg-stato').classList.toggle('errore', errore); };
    const mostraProva = () => {
        const prova = $('cg-prova');
        if (manca) { prova.gioco?.(); prova.replaceChildren(el('p', { className: 'mb-0', textContent: manca })); return; }
        window.apriGioco(prova, structuredClone(gioco), { prova: true });
    };
    const salva = async () => {
        clearTimeout(attesa);
        attesa = null;
        if (inCorso || fermo) { if (!fermo) attesa = setTimeout(salva, 300); return; }
        inCorso = true;
        scrivi('Salvo...');
        try {
            const r = await chiama(percorsi.salva, { method: 'PUT', body: JSON.stringify({ titolo: gioco.titolo, istruzioni: gioco.istruzioni, copertina_id: gioco.copertina_id, versione, dati: d }) });
            ({ versione, manca } = r);
            if (!attesa) scrivi('Salvato');
            mostraProva();
        } catch (e) {
            fermo = e.codice === 409;
            scrivi(e.message, true);
        }
        inCorso = false;
    };
    const cambiato = () => { if (fermo) return; scrivi('Modifiche da salvare'); clearTimeout(attesa); attesa = setTimeout(salva, 900); };
    addEventListener('beforeunload', (e) => { if (attesa || inCorso) e.preventDefault(); });
    // PDF e pubblicazione partono da quello che è salvato.
    const pronto = async () => { while (attesa || inCorso) { if (attesa && !inCorso) await salva(); else await new Promise((r) => { setTimeout(r, 100); }); if ($('cg-stato').classList.contains('errore')) return false; } return !fermo; };
    document.querySelectorAll('form[data-dopo-salvo]').forEach((f) => f.addEventListener('submit', async (e) => { if (!attesa && !inCorso) return; e.preventDefault(); e.stopImmediatePropagation(); if (await pronto()) f.submit(); }));
    $('cg-pdf').addEventListener('click', async (e) => { if (!attesa && !inCorso) return; e.preventDefault(); const f = window.open('', '_blank'); if (await pronto()) f.location = $('cg-pdf').href; else f.close(); });

    // --- Campi
    let conta = 0;
    const campo = (etichetta, controllo, { spunta = false, aiuto = null } = {}) => {
        controllo.id = `cg-c${++conta}`;
        const nota = aiuto && el('small', { id: `${controllo.id}-n`, textContent: aiuto });
        if (nota) controllo.setAttribute('aria-describedby', nota.id);
        const l = el('label', { htmlFor: controllo.id });
        if (spunta) { l.append(controllo, el('span', { textContent: etichetta })); return el('div', { className: 'cg-campo spunta' }, l, nota); }
        l.textContent = etichetta;
        return el('div', { className: 'cg-campo' }, l, controllo, nota);
    };
    const testo = (o, k, n, max, altro = {}) => campo(n, el('input', { type: 'text', value: o[k] ?? '', maxLength: max, oninput: (e) => { o[k] = e.target.value; cambiato(); } }), altro);
    const area = (o, k, n, max, altro = {}) => campo(n, el('textarea', { rows: altro.righe ?? 2, value: o[k] ?? '', maxLength: max, oninput: (e) => { o[k] = e.target.value; cambiato(); } }), altro);
    const numero = (o, k, n, min, max, altro = {}) => campo(n, el('input', { type: 'number', min, max, value: o[k] ?? '', oninput: (e) => { if (e.target.value !== '' && e.target.validity.valid) { o[k] = Number(e.target.value); cambiato(); } } }), altro);
    const spunta = (o, k, n, dopo = () => {}) => campo(n, el('input', { type: 'checkbox', checked: Boolean(o[k]), onchange: (e) => { o[k] = e.target.checked; cambiato(); dopo(); } }), { spunta: true });
    const scelta = (o, k, n, voci, dopo = () => {}) => campo(n, el('select', { onchange: (e) => { o[k] = e.target.value; cambiato(); dopo(); } }, Object.entries(voci).map(([value, textContent]) => el('option', { value, textContent, selected: String(o[k] ?? '') === value }))));
    const pulsante = (textContent, onclick, classe = 'btn-outline-primary', altro = {}) => el('button', { type: 'button', className: `btn ${classe} btn-xs`, textContent, onclick, ...altro });
    const gruppo = (titolo, ...cosa) => el('fieldset', { className: 'cg-gruppo' }, el('legend', { textContent: titolo }), ...cosa);
    const due = (...cosa) => el('div', { className: 'cg-due' }, ...cosa);

    const immagine = (o, k, etichetta, dopo = () => {}) => {
        const box = el('div', { className: 'cg-foto', role: 'group', 'aria-label': etichetta });
        const metti = (i) => { o[k] = i ? i.id : null; if (i) gioco.immagini[i.id] = { url: i.url, alt: i.alt ?? '' }; cambiato(); mostra(); dopo(); };
        const file = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/gif,image/webp', hidden: true, onchange: async () => {
            const f = file.files[0];
            if (!f) return;
            const dati = new FormData();
            dati.append('file', f);
            scrivi('Carico la foto...');
            try { const { location } = await chiama(percorsi.carica, { method: 'POST', body: dati }); metti({ id: Number(location.match(/\/file\/(\d+)\//)[1]), url: location, alt: '' }); } catch (e) { scrivi('Salvato'); window.avvisa(e.message); }
        } });
        const mostra = () => box.replaceChildren(...[
            el('span', { className: 'cg-nome', textContent: etichetta }), o[k] && gioco.immagini[o[k]] && el('img', { src: gioco.immagini[o[k]].url, alt: gioco.immagini[o[k]].alt || 'Immagine scelta' }),
            pulsante(o[k] ? 'Cambia' : 'Scegli', async () => { const i = await scegliImmagine(percorsi.immagini); if (i) metti(i); }), pulsante('Carica', () => file.click()), o[k] && pulsante('Togli', () => metti(null), 'btn-outline-danger'), file].filter(Boolean));
        mostra();
        return box;
    };

    // Elenco di voci da aggiungere, togliere e riordinare.
    const elenco = (chiave, massimo, nuova, disegna, { aggiungi, nome }) => {
        d[chiave] ??= [];
        const lista = el('ol', { className: 'cg-elenco' });
        const mostra = (fuoco = null) => {
            lista.replaceChildren(...d[chiave].map((r, n) => el('li', {}, el('div', { className: 'cg-voce' }, disegna(r, n, mostra)), el('div', { className: 'cg-ordine' },
                pulsante('↑', () => sposta(n, -1), 'btn-outline-primary', { disabled: n === 0, 'aria-label': `Sposta su: ${nome} ${n + 1}` }), pulsante('↓', () => sposta(n, 1), 'btn-outline-primary', { disabled: n === d[chiave].length - 1, 'aria-label': `Sposta giù: ${nome} ${n + 1}` }),
                pulsante('Togli', () => { d[chiave].splice(n, 1); cambiato(); mostra(); piu.focus(); }, 'btn-outline-danger', { 'aria-label': `Togli: ${nome} ${n + 1}` })))));
            if (fuoco !== null) lista.children[fuoco]?.querySelector('input, textarea, button')?.focus();
        };
        const sposta = (n, passo) => { const a = d[chiave]; [a[n], a[n + passo]] = [a[n + passo], a[n]]; cambiato(); mostra(n + passo); };
        const piu = pulsante(aggiungi, () => { if (d[chiave].length >= massimo) { window.avvisa(`Al massimo ${massimo}.`); return; } d[chiave].push(nuova()); mostra(d[chiave].length - 1); });
        mostra();
        return el('div', {}, lista, piu);
    };

    const pulita = (t) => (t ?? '').normalize('NFD').toUpperCase().replace(/[^A-Z]/g, '');
    const parole = ({ definizione = false, massimo = 40 } = {}) => {
        const righe = elenco('righe', massimo, () => ({ p: '', d: '' }), (r, n) => {
            const p = el('input', { type: 'text', value: r.p, maxLength: 60, placeholder: 'Parola', 'aria-label': `Parola ${n + 1}`, oninput: () => { r.p = p.value; cambiato(); } });
            const s = definizione && el('input', { type: 'text', value: r.d ?? '', maxLength: 200, placeholder: 'Definizione', 'aria-label': `Definizione ${n + 1}`, oninput: () => {
                r.d = s.value;
                // La definizione si corregge anche a schema già fatto.
                if (gioco.tipo === 'cruciverba') d.schema?.parole.filter((x) => x.p === pulita(r.p)).forEach((x) => { x.d = r.d; });
                cambiato();
            } });
            return el('div', { className: definizione ? 'cg-parola' : '' }, p, s);
        }, { aggiungi: 'Aggiungi una parola', nome: 'parola' });
        const molte = el('textarea', { rows: 5, 'aria-label': 'Elenco di parole', placeholder: definizione ? 'luna: gira intorno alla Terra\nsole: la nostra stella' : 'luna\nsole' });
        return el('div', {}, righe, el('details', { className: 'cg-molte' }, el('summary', { textContent: 'Incolla un elenco' }), el('p', { className: 'small mb-1', textContent: definizione ? 'Una parola per riga, poi due punti e la definizione.' : 'Una parola per riga.' }), molte, pulsante('Aggiungi all\'elenco', () => {
            const nuove = molte.value.split('\n').map((r) => r.trim()).filter(Boolean).map((r) => { const [, p, s] = /^([^:=;\t]+)[:=;\t]?\s*(.*)$/.exec(r) ?? [null, r, '']; return { p: p.trim(), d: s }; });
            d.righe = [...d.righe.filter((r) => r.p), ...nuove].slice(0, massimo);
            cambiato();
            pannello();
        })));
    };
    const crea = (nome = 'Crea lo schema') => el('div', { className: 'cg-crea' }, pulsante(d.schema ? 'Crea un altro schema' : nome, async () => {
        try {
            const r = await chiama(percorsi.genera, { method: 'POST', body: JSON.stringify({ tipo: gioco.tipo, ...d, schema: null }) });
            d.schema = r.schema;
            cambiato();
            pannello();
            if (r.fuori.length) window.avvisa(`Restano fuori: ${r.fuori.join(', ')}. Riprova, oppure cambia qualche parola.`);
        } catch (e) { window.avvisa(e.message); }
    }, 'btn-primary'), el('p', { className: 'small mb-0', textContent: 'Dopo aver cambiato parole o opzioni dello schema, crealo di nuovo.' }));
    const errori = () => scelta(d, 'errori', 'Errori', { controlla: 'Con il pulsante "Controlla"', subito: 'Segnati mentre si scrive', mai: 'Solo a schema pieno' });
    const livello = (o = {}) => scelta(d, 'livello', 'Difficoltà', { facile: 'Facile', medio: 'Medio', difficile: 'Difficile', ...o });

    const PANNELLI = {
        cruciverba: () => [gruppo('Parole e definizioni', parole({ definizione: true }), crea()), gruppo('Regole', errori())],
        parole: () => [gruppo('Parole', parole({ definizione: true }), due(numero(d, 'lato', 'Lato della griglia', 0, 20, { aiuto: '0 per lasciarlo scegliere' }), scelta(d, 'direzioni', 'Direzioni', { facili: 'Orizzontali e verticali', normali: 'Anche oblique', tutte: 'Anche al contrario' })), crea()), gruppo('Regole', scelta(d, 'elenco', 'Accanto alla griglia', { parole: 'Le parole da trovare', definizioni: 'Solo le definizioni', niente: 'Solo quante lettere hanno' }))],
        sudoku: () => [gruppo('Schema', due(scelta(d, 'lato', 'Misura', { 9: 'Classico, 9 per 9', 6: 'Mini, 6 per 6' }), livello()), testo(d, 'segni', 'Lettere al posto dei numeri', 9, { aiuto: 'Facoltativo: 9 lettere diverse, 6 per il mini. Per esempio il nome della scuola.' }), crea()), gruppo('Regole', errori())],
        crucinumero: () => [gruppo('Schema', due(livello(), scelta(d, 'operazioni', 'Operazioni', { '+-': 'Più e meno', '+-x': 'Più, meno e per', '+-x:': 'Tutte e quattro' })), crea()), gruppo('Regole', errori())],
        alveare: () => {
            const molte = el('textarea', { rows: 8, value: d.righe.map((r) => r.p).join('\n'), oninput: () => { d.righe = molte.value.split('\n').map((p) => ({ p: p.trim(), d: '' })).filter((r) => r.p).slice(0, 200); cambiato(); } });
            return [gruppo('Parole', campo('Parole valide, una per riga', molte, { aiuto: 'Il gioco accetta solo queste. Sceglie da solo le sette lettere che ne contengono di più.' }), due(testo(d, 'centro', 'Lettera al centro', 1, { aiuto: 'Vuota per lasciarla scegliere' }), numero(d, 'minime', 'Lettere minime', 2, 6)), crea('Scegli le lettere'), d.schema && el('p', { className: 'small mt-2 mb-0', textContent: `Al centro ${d.schema.c}, intorno ${[...d.schema.l].join(' ')}. Parole da trovare: ${d.schema.parole.join(', ')}.` }))];
        },
        nascosta: () => [gruppo('Parola', due(testo(d, 'parola', 'Parola da indovinare', 12, { aiuto: 'Da 3 a 12 lettere, senza spazi' }), numero(d, 'tentativi', 'Tentativi', 3, 10)), testo(d, 'indizio', 'Indizio, se vuoi darlo', 200))],
        coppie: () => [gruppo('Coppie', el('p', { className: 'small', textContent: 'In ogni riga le due cose che vanno insieme. Con una foto e una parola si abbinano fra loro; con una cosa sola escono due carte uguali.' }), elenco('righe', 18, () => ({ p: '', d: '', file: null }), (r, n) => el('div', {}, el('div', { className: 'cg-parola pari' }, ...['p', 'd'].map((k, i) => el('input', { type: 'text', value: r[k] ?? '', maxLength: k === 'p' ? 60 : 200, placeholder: i ? 'Va con' : 'Parola', 'aria-label': `Coppia ${n + 1}, ${i ? 'seconda' : 'prima'} parola`, oninput: (e) => { r[k] = e.target.value; cambiato(); } }))), immagine(r, 'file', `Foto ${n + 1}`)), { aggiungi: 'Aggiungi una coppia', nome: 'coppia' })), gruppo('Regole', scelta(d, 'modo', 'Come si gioca', { memoria: 'Carte coperte da girare', collega: 'Due colonne da collegare' }))],
        differenze: () => {
            const quadro = el('div', { className: 'cg-punti' });
            const mostra = () => {
                const f = gioco.immagini[d.file2];
                if (!f) { quadro.replaceChildren(el('p', { className: 'small mb-0', textContent: 'Scegli le due immagini, poi segna qui le differenze.' })); return; }
                const img = el('img', { src: f.url, alt: 'Seconda immagine: premi dove è diversa dalla prima', onclick: (e) => { const r = img.getBoundingClientRect(); if (d.punti.length >= 20) { window.avvisa('Al massimo 20 differenze.'); return; } d.punti.push({ x: Math.round((e.clientX - r.left) / r.width * 1000) / 10, y: Math.round((e.clientY - r.top) / r.height * 1000) / 10, r: 6 }); cambiato(); mostra(); } });
                quadro.replaceChildren(el('div', { className: 'cg-tela' }, img, d.punti.map((p, n) => el('span', { className: 'cerchio', style: `left:${p.x}%;top:${p.y}%;width:${p.r * 2}%` }, String(n + 1)))),
                    el('ul', { className: 'cg-elenco' }, d.punti.map((p, n) => el('li', { className: 'cg-punto' }, el('span', { textContent: `Differenza ${n + 1}` }), ...[['x', 'Da sinistra', 0, 100], ['y', 'Dall\'alto', 0, 100], ['r', 'Grandezza', 2, 25]].map(([k, nome, min, max]) => el('label', {}, nome, el('input', { type: 'number', min, max, step: k === 'r' ? 1 : 0.1, value: p[k], onchange: (e) => { if (!e.target.validity.valid || e.target.value === '') return; p[k] = Number(e.target.value); cambiato(); mostra(); } }))), pulsante('Togli', () => { d.punti.splice(n, 1); cambiato(); mostra(); }, 'btn-outline-danger', { 'aria-label': `Togli la differenza ${n + 1}` })))),
                    pulsante('Aggiungi al centro', () => { if (d.punti.length < 20) { d.punti.push({ x: 50, y: 50, r: 6 }); cambiato(); mostra(); } }));
            };
            mostra();
            return [gruppo('Immagini', el('p', { className: 'small', textContent: 'Devono avere la stessa misura: parti da una foto, ritocca la copia e carica tutte e due.' }), due(immagine(d, 'file', 'Prima', mostra), immagine(d, 'file2', 'Seconda, con le differenze', mostra))), gruppo('Differenze', quadro), gruppo('Regole', numero(d, 'errori', 'Errori permessi', 0, 50, { aiuto: '0 per non avere limiti' }))];
        },
        quiz: () => {
            const profili = d.genere === 'profili';
            const nomi = () => d.profili.map((p, i) => [String(i), p.nome || `Profilo ${i + 1}`]);
            return [
                gruppo('Tipo di quiz', scelta(d, 'genere', 'Alla fine si vede', { giuste: 'Quante risposte sono giuste', profili: 'Un profilo, come nei test di personalità' }, () => { if (d.genere === 'profili' && !d.profili.length) d.profili.push({ nome: '', testo: '', file: null }, { nome: '', testo: '', file: null }); pannello(); })),
                profili && gruppo('Profili', elenco('profili', 8, () => ({ nome: '', testo: '', file: null }), (p) => el('div', {}, testo(p, 'nome', 'Nome', 80), area(p, 'testo', 'Descrizione', 500), immagine(p, 'file', 'Foto')), { aggiungi: 'Aggiungi un profilo', nome: 'profilo' }), pulsante('Aggiorna i nomi nelle domande', () => pannello())),
                gruppo('Domande', elenco('domande', 40, () => ({ testo: '', file: null, spiega: '', risposte: [0, 1, 2].map(() => ({ t: '', v: 0 })) }), (q, n, rifai) => el('div', {}, area(q, 'testo', `Domanda ${n + 1}`, 400), immagine(q, 'file', 'Foto'),
                    el('div', { className: 'cg-risposte' }, el('span', { className: 'cg-nome', textContent: profili ? 'Risposte e profilo a cui portano' : 'Risposte: segna quelle giuste' }), q.risposte.map((r, i) => el('div', {},
                        profili ? el('select', { 'aria-label': `Profilo della risposta ${i + 1}`, onchange: (e) => { r.v = Number(e.target.value); cambiato(); } }, nomi().map(([value, textContent]) => el('option', { value, textContent, selected: String(r.v) === value }))) : el('input', { type: 'checkbox', checked: r.v > 0, 'aria-label': `La risposta ${i + 1} è giusta`, onchange: (e) => { r.v = e.target.checked ? 1 : 0; cambiato(); } }),
                        el('input', { type: 'text', value: r.t, maxLength: 200, 'aria-label': `Risposta ${i + 1} della domanda ${n + 1}`, oninput: (e) => { r.t = e.target.value; cambiato(); } }), pulsante('✕', () => { q.risposte.splice(i, 1); cambiato(); rifai(n); }, 'btn-outline-danger', { 'aria-label': `Togli la risposta ${i + 1}` }))), q.risposte.length < 6 && pulsante('Aggiungi una risposta', () => { q.risposte.push({ t: '', v: 0 }); rifai(n); })),
                    !profili && testo(q, 'spiega', 'Spiegazione dopo la risposta', 500)), { aggiungi: 'Aggiungi una domanda', nome: 'domanda' })),
                !profili && gruppo('Giudizi', el('p', { className: 'small', textContent: 'Una frase diversa secondo quante risposte sono giuste.' }), elenco('giudizi', 8, () => ({ da: 0, testo: '' }), (g) => due(numero(g, 'da', 'Dal ... per cento', 0, 100), testo(g, 'testo', 'Frase', 300)), { aggiungi: 'Aggiungi un giudizio', nome: 'giudizio' })),
                gruppo('Regole', !profili && scelta(d, 'quando', 'La risposta giusta si vede', { subito: 'Dopo ogni domanda', fine: 'Solo alla fine' }), numero(d, 'secondi', 'Secondi per domanda', 0, 300, { aiuto: '0 per non avere fretta' }), spunta(d, 'mescola', 'Domande in ordine casuale'), spunta(d, 'mescola_risposte', 'Risposte in ordine casuale')),
            ];
        },
    };

    const pannello = () => {
        const colore = el('input', { type: 'color', value: d.colore ?? '#0066cc', oninput: (e) => { d.colore = e.target.value; cambiato(); via.disabled = false; } });
        const via = pulsante('Come il minisito', () => { d.colore = null; via.disabled = true; cambiato(); }, 'btn-outline-primary', { disabled: !d.colore });
        const haAiuti = gioco.tipo !== 'quiz';
        const aperti = [...$('cg-dati').querySelectorAll('details')].map((x) => x.open);
        $('cg-dati').replaceChildren(...[
            gruppo('Presentazione', testo(gioco, 'titolo', 'Titolo', 150), area(gioco, 'istruzioni', 'Istruzioni', 500, { aiuto: `Vuote per usare: "${gioco.predefinite}"` }), immagine(gioco, 'copertina_id', 'Copertina')),
            ...PANNELLI[gioco.tipo]().filter(Boolean),
            gruppo('Tempo, aiuti e finale', gioco.tipo !== 'quiz' && due(spunta(d, 'cronometro', 'Mostra il cronometro'), numero(d, 'limite', 'Secondi per finire', 0, 3600, { aiuto: '0 per non avere limite' })), haAiuti && spunta(d, 'aiuti', 'Pulsante "Aiuto"'), haAiuti && spunta(d, 'soluzione', 'Pulsante "Mostra la soluzione"'), spunta(d, 'condividi', 'Pulsante per condividere il risultato'), area(d, 'finale', 'Messaggio per chi finisce', 300), campo('Colore', colore), via),
        ].filter(Boolean));
        [...$('cg-dati').querySelectorAll('details')].forEach((x, i) => { x.open = aperti[i] ?? false; });
    };
    pannello();
    mostraProva();
})();

// Impaginatore del giornalino. Il server compone il testo e restituisce i segni da disegnare:
// qui si spostano i riquadri, si cambiano le opzioni e si disegna quello che arriva.
(() => {
    const casa = document.getElementById('impaginatore');
    if (!casa) return;
    const leggi = (k) => JSON.parse(casa.dataset[k]);
    const stato = leggi('stato');
    const modelli = leggi('modelli');
    const percorsi = leggi('percorsi');
    const numero = leggi('numero');
    const [L, A] = leggi('foglio');
    const MARGINE = 12;
    const $ = (id) => document.getElementById(id);
    const foglio = $('gi-foglio');
    const tavolo = $('gi-tavolo');

    let doc = stato.documento;
    let versione = stato.versione;
    let composte = new Map();
    let immagini = {};
    let qui = 0; // pagina aperta
    let scelto = null; // riquadro scelto
    let zoom = 1;
    let copiato = null;

    const TIPI = {
        articolo: ['Articolo', '<path d="M3 4h18M3 8h18M3 12h8M3 16h8M3 20h8M13 12h8v8h-8z"/>'],
        testo: ['Testo', '<path d="M5 6V4h14v2M12 4v16M9 20h6"/>'],
        immagine: ['Immagine o logo', '<path d="M3 4h18v16H3zM3 17l6-6 4 4 3-3 5 5"/><circle cx="16" cy="8.5" r="1.5"/>'],
        testata: ['Testata', '<path d="M3 5h18M3 19h18M6 15V9l3 4 3-4v6M15 9h4M17 9v6"/>'],
        sommario: ['Sommario', '<path d="M3 6h2M8 6h13M3 12h2M8 12h13M3 18h2M8 18h13"/>'],
        forma: ['Riquadro o linea', '<path d="M4 5h16v10H4zM4 20h16"/>'],
        cruciverba: ['Cruciverba', '<path d="M3 3h18v18H3zM9 3v18M15 3v18M3 9h18M3 15h18"/>'],
        parole: ['Parole nascoste', '<path d="M3 3h18v18H3z"/><path d="M7 7l10 10M7 12h4M13 7h4"/>'],
        sudoku: ['Sudoku', '<path d="M3 3h18v18H3zM9 3v18M15 3v18M3 9h18M3 15h18"/><path d="M5.5 5v3M12 11v3M18 17v3"/>'],
        gioco: ['Gioco', ''],
        soluzioni: ['Soluzioni', '<path d="M4 12l5 5L20 6"/>'],
        seguito: ['Continua', ''],
    };
    const MISURE = { articolo: [186, 110], testo: [90, 40], immagine: [90, 60], testata: [186, 46], sommario: [90, 60], forma: [90, 40], cruciverba: [186, 200], parole: [186, 150], sudoku: [90, 100], gioco: [186, 150], soluzioni: [186, 90] };
    const DATI = {
        testata: { titolo: '{giornale}', sx: '{numero}', dx: '{data}', corpo: 60 }, articolo: { colonne: 3, grande: 22, corpo: 9.5, alta: 55, posto: 'sotto', allinea: 'sinistra' }, testo: { testo: '<p>Scrivi qui.</p>', corpo: 10, colonne: 1, allinea: 'sinistra' },
        immagine: { adatta: 'riempi', fx: 50, fy: 50 }, forma: { forma: 'riquadro', spesso: 0.4 }, sommario: { titolo: 'In questo numero', corpo: 10 }, cruciverba: { titolo: 'Cruciverba', colonne: 2, corpo: 9, righe: [] },
        parole: { titolo: 'Parole nascoste', colonne: 4, corpo: 9, righe: [] }, sudoku: { titolo: 'Sudoku', corpo: 9 }, soluzioni: { titolo: 'Soluzioni', corpo: 9 }, seguito: { colonne: 3 },
    };

    // --- Strumenti
    const nuovoId = () => `b${Math.random().toString(36).slice(2, 10)}`;
    const copia = (x) => JSON.parse(JSON.stringify(x));
    const tondo = (v) => Math.round(v * 10) / 10;
    const fra = (v, min, max) => Math.max(min, Math.min(max, v));
    const pagina = () => doc.pagine[qui];
    const blocco = (id) => pagina().blocchi.find((b) => b.id === id);
    const senzaTag = (h) => { const d = new DOMParser().parseFromString(h ?? '', 'text/html'); return d.body.textContent.trim(); };
    const nome = (b) => { const t = (b.titolo || (b.testo && senzaTag(b.testo)) || b.dida || b.etichetta || '').slice(0, 50); return b.tipo === 'seguito' && t ? t : TIPI[b.tipo][0] + (t ? `: ${t}` : ''); };
    const el = (tag, dati = {}, ...figli) => {
        const e = document.createElement(tag);
        Object.entries(dati).forEach(([k, v]) => { if (k.startsWith('on')) e.addEventListener(k.slice(2), v); else if (k in e && k !== 'list') e[k] = v; else e.setAttribute(k, v); });
        e.append(...figli);
        return e;
    };
    const svg = (tag, dati = {}, testo = null) => {
        const e = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.entries(dati).forEach(([k, v]) => e.setAttribute(k, v));
        if (testo !== null) e.textContent = testo;
        return e;
    };
    const chiama = async (url, opzioni = {}) => {
        const r = await fetch(url, { ...opzioni, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': casa.dataset.segno, ...(typeof opzioni.body === 'string' ? { 'Content-Type': 'application/json' } : {}) } });
        const esito = await r.json().catch(() => ({}));
        if (!r.ok) throw Object.assign(new Error(r.status === 419 || r.status === 401 ? 'La sessione è scaduta: accedi di nuovo in un\'altra scheda, poi riprova.' : esito.message || 'Operazione non riuscita.'), { codice: r.status });
        return esito;
    };

    // --- Disegno
    let ritagli = 0;
    const disegna = (segni, dove) => segni.forEach((s) => {
        const [tipo, ...d] = s;
        if (tipo === 't') {
            const [fam, stile = ''] = d[3].split('-');
            const t = svg('text', { x: d[0], y: d[1], 'font-family': `gio-${fam}`, 'font-size': d[4] * 0.352778, fill: d[5], ...(stile.includes('b') ? { 'font-weight': 700 } : {}), ...(stile.includes('i') ? { 'font-style': 'italic' } : {}), ...(d[6] > 0 && d[2].length > 1 ? { textLength: d[6] } : {}) }, d[2]);
            t.style.cssText = 'white-space:pre;font-kerning:none;font-variant-ligatures:none';
            dove.append(t);
        } else if (tipo === 'r') dove.append(svg('rect', { x: d[0], y: d[1], width: d[2], height: d[3], fill: d[4] }));
        else if (tipo === 'b') dove.append(svg('rect', { x: d[0], y: d[1], width: d[2], height: d[3], fill: 'none', stroke: d[4], 'stroke-width': d[5] }));
        else if (tipo === 'l') dove.append(svg('line', { x1: d[0], y1: d[1], x2: d[2], y2: d[3], stroke: d[4], 'stroke-width': d[5] }));
        else if (immagini[d[0]]) {
            const id = `gi-r${++ritagli}`;
            const c = svg('clipPath', { id });
            c.append(svg('rect', { x: d[1], y: d[2], width: d[3], height: d[4] }));
            dove.append(c, svg('image', { href: immagini[d[0]], x: d[5], y: d[6], width: d[7], height: d[8], preserveAspectRatio: 'none', 'clip-path': `url(#${id})` }));
        }
    });
    const accogli = (r) => {
        immagini = r.immagini;
        composte = new Map(r.pagine.map((p) => [p.id, { ...p, blocchi: new Map(p.blocchi.map((b) => [b.id, b])) }]));
    };

    const vuoto = (b) => ({ articolo: 'Articolo vuoto: scegli un articolo o scrivi il testo', immagine: 'Scegli un\'immagine', cruciverba: 'Scrivi le parole e crea lo schema', parole: 'Scrivi le parole e crea lo schema', sudoku: 'Crea lo schema', seguito: 'Qui prosegue il testo', testo: 'Testo vuoto', sommario: 'Il sommario elenca gli articoli', soluzioni: 'Qui compaiono le soluzioni dei giochi' }[b.tipo] ?? TIPI[b.tipo][0]);

    const mostraFoglio = (fuoco = false) => {
        const p = pagina();
        const c = composte.get(p.id);
        foglio.setAttribute('viewBox', `0 0 ${L} ${A}`);
        foglio.setAttribute('width', Math.round(L * scala()));
        foglio.setAttribute('height', Math.round(A * scala()));
        foglio.setAttribute('aria-label', `Pagina ${qui + 1} di ${doc.pagine.length}`);
        foglio.replaceChildren(svg('rect', { width: L, height: A, fill: p.sfondo ?? '#ffffff', 'data-fondo': '' }));
        p.blocchi.forEach((b) => {
            const f = c?.blocchi.get(b.id);
            const g = svg('g', { class: `gi-b${b.id === scelto ? ' scelto' : ''}`, 'data-id': b.id, tabindex: 0, role: 'button', 'aria-pressed': b.id === scelto, 'aria-label': nome(b) + (f?.avanza ? ', il testo non entra tutto' : '') });
            const dentro = svg('g', f ? { transform: `translate(${b.x - f.x} ${b.y - f.y})` } : {});
            const solo = f && f.segni.some((s) => 'til'.includes(s[0]) || b.tipo === 'forma');
            if (!solo) {
                g.append(svg('rect', { class: 'vuoto', x: b.x, y: b.y, width: b.w, height: b.h }));
                const t = svg('text', { x: b.x + b.w / 2, y: b.y + b.h / 2, 'text-anchor': 'middle', 'font-size': Math.min(4, b.w / vuoto(b).length * 1.9), fill: '#455b71', 'font-family': 'gio-titillium' }, vuoto(b));
                g.append(t);
            }
            if (f) disegna(f.segni, dentro);
            g.append(dentro, svg('rect', { class: 'presa', x: b.x, y: b.y, width: b.w, height: b.h }));
            if (f?.avanza) {
                g.append(svg('rect', { x: b.x + b.w - 5, y: b.y + b.h - 5, width: 5, height: 5, fill: '#b3132b' }), svg('path', { d: `M${b.x + b.w - 4} ${b.y + b.h - 2.5}h3m-1.5-1.5v3`, stroke: '#fff', 'stroke-width': 0.7 }));
            }
            foglio.append(g);
        });
        const fisse = svg('g', { style: 'pointer-events:none' });
        if (c && p.fisse) disegna(c.fisse, fisse);
        foglio.append(fisse);
        if ($('gi-guide').checked) foglio.append(svg('rect', { class: 'gi-margini', x: MARGINE, y: MARGINE, width: L - 2 * MARGINE, height: A - 2 * MARGINE }));
        const b = scelto && blocco(scelto);
        if (b) {
            const lato = 9 / scala();
            [[0, 0, 'nwse'], [0.5, 0, 'ns'], [1, 0, 'nesw'], [0, 0.5, 'ew'], [1, 0.5, 'ew'], [0, 1, 'nesw'], [0.5, 1, 'ns'], [1, 1, 'nwse']].forEach(([mx, my, cursore]) => foglio.append(svg('rect', { class: 'gi-manico', 'data-m': `${mx},${my}`, x: b.x + b.w * mx - lato / 2, y: b.y + b.h * my - lato / 2, width: lato, height: lato, style: `cursor:${cursore}-resize` })));
        }
        if (fuoco && scelto) foglio.querySelector(`[data-id="${scelto}"]`)?.focus({ preventScroll: true });
    };
    const scala = () => zoom * Math.max(0.6, (tavolo.clientWidth - 40) / L);

    const mostraPagine = () => {
        const attiva = document.activeElement?.closest?.('#gi-pagine button')?.dataset.f;
        $('gi-pagine').replaceChildren(...doc.pagine.map((p, n) => {
            const s = svg('svg', { viewBox: `0 0 ${L} ${A}`, 'aria-hidden': 'true' });
            s.append(svg('rect', { width: L, height: A, fill: p.sfondo ?? '#fff' }));
            const c = composte.get(p.id);
            c?.blocchi.forEach((b) => disegna(b.segni, s));
            if (c) disegna(c.fisse, s);
            const f = el('button', { type: 'button', className: 'gi-foglietto', 'data-f': `v${n}`, 'aria-label': `Pagina ${n + 1}`, onclick: () => vai(n) });
            if (n === qui) f.setAttribute('aria-current', 'page');
            f.append(s);
            const b = (testo, etichetta, fai, spento = false) => el('button', { type: 'button', textContent: testo, title: etichetta, 'aria-label': `${etichetta}, pagina ${n + 1}`, disabled: spento, 'data-f': `${testo}${n}`, onclick: fai });
            return el('li', { draggable: true, ondragstart: (e) => e.dataTransfer.setData('text/x-pagina', n), ondragover: (e) => { if (e.dataTransfer.types.includes('text/x-pagina')) e.preventDefault(); }, ondrop: (e) => { const da = e.dataTransfer.getData('text/x-pagina'); if (da !== '') { e.preventDefault(); spostaPagina(Number(da), n); } } },
                f, el('div', { className: 'gi-sotto' }, el('span', { textContent: n + 1 }), el('span', {}, b('↑', 'Sposta su', () => spostaPagina(n, n - 1), n === 0), b('↓', 'Sposta giù', () => spostaPagina(n, n + 1), n === doc.pagine.length - 1), b('⧉', 'Duplica', () => duplicaPagina(n)), b('✕', 'Elimina', () => togliPagina(n), doc.pagine.length === 1))));
        }));
        if (attiva) $('gi-pagine').querySelector(`[data-f="${attiva}"]`)?.focus();
        const resto = doc.pagine.length % 4;
        $('gi-libretto').textContent = resto ? `Per piegarlo a libretto servono pagine a gruppi di 4: ${resto === 3 ? 'ne manca una' : `ne mancano ${4 - resto}`}.` : '';
    };

    // --- Salvataggio automatico e storia
    let storia = [JSON.stringify(doc)];
    let punto = 0;
    let attesa = null;
    let inCorso = false;
    let ancora = false;
    let fermo = false;
    const scrivi = (testo, errore = false) => { $('gi-stato').textContent = testo; $('gi-stato').classList.toggle('errore', errore); };
    const salva = async () => {
        clearTimeout(attesa);
        attesa = null;
        if (fermo) return;
        if (inCorso) { ancora = true; return; }
        inCorso = true;
        try {
            const r = await chiama(percorsi.salva, { method: 'PUT', body: JSON.stringify({ ...numero, versione, documento: doc }) });
            versione = r.versione;
            accogli(r);
            if (!trascina) mostraFoglio(foglio.contains(document.activeElement));
            mostraPagine();
            avvisi();
            scrivi(ancora || attesa ? 'Salvataggio...' : 'Salvato');
        } catch (e) {
            if (e.codice === 409) {
                fermo = true;
                scrivi('Non salvato', true);
                window.avvisa(`${e.message} Ricarica la pagina per vedere la versione più recente: le tue ultime modifiche non sono salvate.`);
            } else {
                scrivi(`Non salvato: ${e.message}`, true);
                attesa = setTimeout(salva, 8000);
            }
        }
        inCorso = false;
        if (ancora) { ancora = false; salva(); }
    };
    // Le modifiche ravvicinate allo stesso campo contano come una sola da annullare.
    let ultimo = '';
    let quando = 0;
    const cambiato = (chiave = '') => {
        const ora = Date.now();
        const insieme = chiave && chiave === ultimo && ora - quando < 1500;
        [ultimo, quando] = [chiave, ora];
        storia = storia.slice(0, insieme ? punto : punto + 1).concat(JSON.stringify(doc)).slice(-60);
        punto = storia.length - 1;
        comandi();
        scrivi('Salvataggio...');
        clearTimeout(attesa);
        attesa = setTimeout(salva, 350);
        mostraFoglio(foglio.contains(document.activeElement));
    };
    const comandi = () => { casa.querySelector('[data-c=annulla]').disabled = punto === 0; casa.querySelector('[data-c=ripeti]').disabled = punto === storia.length - 1; };
    const viaggia = (passo) => {
        if (!storia[punto + passo]) return;
        punto += passo;
        ultimo = '';
        doc = JSON.parse(storia[punto]);
        qui = Math.min(qui, doc.pagine.length - 1);
        if (scelto && !blocco(scelto)) scelto = null;
        comandi();
        scrivi('Salvataggio...');
        mostraFoglio();
        mostraPagine();
        opzioni();
        opzioniNumero();
        salva();
    };
    addEventListener('beforeunload', (e) => { if (!fermo && (attesa || inCorso)) e.preventDefault(); });

    // --- Pagine
    const vai = (n) => { qui = n; scelto = null; mostraFoglio(); mostraPagine(); opzioni(); opzioniNumero(); tavolo.scrollTop = 0; };
    // Dopo una copia i "continua" devono seguire i riquadri copiati, non quelli di partenza.
    const rinnova = (blocchi) => { const nuovi = new Map(blocchi.map((b) => [b.id, nuovoId()])); return blocchi.map((b) => ({ ...copia(b), id: nuovi.get(b.id), ...(b.da ? { da: nuovi.get(b.da) ?? b.da } : {}) })); };
    const mettiPagina = (p, dove) => {
        if (doc.pagine.length >= 40) { window.avvisa('Un numero ha al massimo 40 pagine.'); return; }
        doc.pagine.splice(dove, 0, { ...copia(p), id: nuovoId(), blocchi: rinnova(p.blocchi) });
        vai(dove);
        cambiato();
    };
    const duplicaPagina = (n) => mettiPagina(doc.pagine[n], n + 1);
    const spostaPagina = (da, a) => {
        if (a < 0 || a >= doc.pagine.length || da === a) return;
        const aperta = pagina().id;
        doc.pagine.splice(a, 0, ...doc.pagine.splice(da, 1));
        qui = doc.pagine.findIndex((p) => p.id === aperta);
        mostraPagine();
        cambiato();
    };
    const togliPagina = async (n) => {
        if (doc.pagine[n].blocchi.length && !await window.chiedi(`Eliminare la pagina ${n + 1}? Puoi rimediare con Annulla.`, { ok: 'Elimina', pericolo: true })) return;
        doc.pagine.splice(n, 1);
        vai(Math.min(qui > n ? qui - 1 : qui, doc.pagine.length - 1));
        cambiato();
    };

    // --- Riquadri
    const scegli = (id, apri = true) => {
        scelto = id;
        mostraFoglio(foglio.contains(document.activeElement));
        opzioni();
        if (apri && id) scheda('riquadro');
    };
    // Il primo spazio libero sotto ai riquadri già presenti, altrimenti in alto.
    const posto = (w, h) => {
        const fondo = pagina().blocchi.reduce((m, b) => Math.max(m, b.y + b.h), 0);
        const su = pagina().fisse ? 16 : MARGINE;
        const y = fondo ? fondo + 5 : su;
        const resta = A - 16 - y;
        return resta >= Math.min(h, 35) ? { x: MARGINE, y, h: Math.min(h, resta) } : { x: MARGINE + pagina().blocchi.length % 6 * 4, y: su + pagina().blocchi.length % 6 * 4, h };
    };
    const aggiungi = (tipo, altro = {}, dove = null) => {
        if (pagina().blocchi.length >= 40) { window.avvisa('Una pagina ha al massimo 40 riquadri.'); return null; }
        const k = L / 210;
        const w = MISURE[tipo] ? MISURE[tipo][0] * k : 90;
        const h = MISURE[tipo] ? MISURE[tipo][1] * k : 60;
        const p = dove ? { x: fra(dove.x - w / 2, MARGINE, Math.max(MARGINE, L - MARGINE - w)), y: fra(dove.y - 5, 0, A - 20), h: Math.min(h, Math.max(20, A - 12 - dove.y)) } : posto(w, h);
        const b = { id: nuovoId(), tipo, x: tondo(p.x), y: tondo(p.y), w: tondo(w), h: tondo(p.h), ...copia(DATI[tipo] ?? {}), ...altro };
        pagina().blocchi.push(b);
        cambiato();
        scegli(b.id);
        foglio.querySelector(`[data-id="${b.id}"]`)?.scrollIntoView({ block: 'nearest' });
        return b;
    };
    const togli = (id) => { pagina().blocchi = pagina().blocchi.filter((b) => b.id !== id); scelto = null; cambiato(); opzioni(); };
    const duplica = (b, scarto = 5) => {
        const [n] = rinnova([b]);
        Object.assign(n, { x: tondo(fra(b.x + scarto, 0, L - 10)), y: tondo(fra(b.y + scarto, 0, A - 10)) });
        pagina().blocchi.push(n);
        cambiato();
        scegli(n.id);
    };
    const livello = (id, verso) => {
        const l = pagina().blocchi;
        const n = l.findIndex((b) => b.id === id);
        const a = verso > 0 ? l.length - 1 : 0;
        l.splice(a, 0, ...l.splice(n, 1));
        cambiato();
    };
    // Il testo che avanza prosegue in un riquadro nuovo: qui sotto se c'è posto, altrimenti nella pagina dopo.
    const continua = (b) => {
        const dati = { da: b.id, etichetta: b.tipo === 'seguito' ? b.etichetta : (b.titolo ? `Continua: ${b.titolo}`.slice(0, 120) : ''), colonne: b.colonne, colore: b.colore, sfondo: b.sfondo, bordo: b.bordo };
        const fondo = pagina().blocchi.reduce((m, x) => Math.max(m, x.y + x.h), 0) + 5;
        if (A - 16 - fondo < 35) {
            if (qui === doc.pagine.length - 1) doc.pagine.push({ id: nuovoId(), fisse: true, sfondo: null, blocchi: [] });
            vai(qui + 1);
        }
        const p = posto(b.w, A);
        aggiungi('seguito', { ...dati, w: b.w, x: b.x, y: tondo(p.y), h: tondo(Math.min(p.h, A - 16 - p.y)) });
    };

    // --- Trascinamento e misure, con aggancio a margini, centro e altri riquadri
    let trascina = null;
    const puntoSu = (e) => { const r = foglio.getBoundingClientRect(); return { x: (e.clientX - r.left) / r.width * L, y: (e.clientY - r.top) / r.height * A }; };
    const linee = (id) => {
        const x = [0, MARGINE, L / 2, L - MARGINE, L];
        const y = [0, MARGINE, A / 2, A - MARGINE, A];
        pagina().blocchi.filter((b) => b.id !== id).forEach((b) => { x.push(b.x, b.x + b.w, b.x + b.w + 5, b.x - 5); y.push(b.y, b.y + b.h, b.y + b.h + 5, b.y - 5); });
        return { x, y };
    };
    const aggancia = (valori, guide) => {
        let migliore = null;
        valori.forEach((v) => guide.forEach((g) => { const d = g - v; if (Math.abs(d) < 5 / scala() && (!migliore || Math.abs(d) < Math.abs(migliore.d))) migliore = { d, g }; }));
        return migliore;
    };
    foglio.addEventListener('pointerdown', (e) => {
        if (e.button) return;
        const manico = e.target.closest('[data-m]');
        const g = e.target.closest('[data-id]');
        if (!manico && !g) { if (scelto) scegli(null, false); return; }
        if (!manico && g.dataset.id !== scelto) scegli(g.dataset.id);
        const b = blocco(scelto);
        trascina = { da: puntoSu(e), b, prima: { x: b.x, y: b.y, w: b.w, h: b.h }, m: manico?.dataset.m.split(',').map(Number), linee: linee(b.id), mosso: false };
        foglio.setPointerCapture(e.pointerId);
        foglio.querySelector(`[data-id="${b.id}"]`)?.focus({ preventScroll: true });
        e.preventDefault();
    });
    foglio.addEventListener('pointermove', (e) => {
        if (!trascina) return;
        const { da, b, prima, m, linee: guide } = trascina;
        const p = puntoSu(e);
        const [dx, dy] = [p.x - da.x, p.y - da.y];
        if (!trascina.mosso && Math.hypot(dx, dy) * scala() < 3) return;
        trascina.mosso = true;
        const libero = e.altKey;
        const segni = [];
        const prova = (asse, valori, applica) => {
            const a = libero ? null : aggancia(valori, guide[asse]);
            if (a) { applica(a.d); segni.push(asse === 'x' ? { x1: a.g, x2: a.g, y1: 0, y2: A } : { y1: a.g, y2: a.g, x1: 0, x2: L }); }
        };
        if (!m) {
            b.x = prima.x + dx; b.y = prima.y + dy;
            prova('x', [b.x, b.x + b.w / 2, b.x + b.w], (d) => { b.x += d; });
            prova('y', [b.y, b.y + b.h / 2, b.y + b.h], (d) => { b.y += d; });
            b.x = fra(b.x, 5 - b.w, L - 5); b.y = fra(b.y, 5 - b.h, A - 5);
        } else {
            const minimo = b.tipo === 'forma' ? 1 : 8;
            let [x1, y1, x2, y2] = [prima.x, prima.y, prima.x + prima.w, prima.y + prima.h];
            if (m[0] === 0) { x1 += dx; prova('x', [x1], (d) => { x1 += d; }); x1 = Math.min(x1, x2 - Math.max(5, minimo)); }
            if (m[0] === 1) { x2 += dx; prova('x', [x2], (d) => { x2 += d; }); x2 = Math.max(x2, x1 + Math.max(5, minimo)); }
            if (m[1] === 0) { y1 += dy; prova('y', [y1], (d) => { y1 += d; }); y1 = Math.min(y1, y2 - minimo); }
            if (m[1] === 1) { y2 += dy; prova('y', [y2], (d) => { y2 += d; }); y2 = Math.max(y2, y1 + minimo); }
            Object.assign(b, { x: x1, y: y1, w: x2 - x1, h: y2 - y1 });
        }
        ['x', 'y', 'w', 'h'].forEach((k) => { b[k] = tondo(b[k]); });
        mostraFoglio(true);
        segni.forEach((s) => foglio.append(svg('line', { class: 'gi-aggancio', ...s })));
    });
    const lascia = () => { if (!trascina) return; const mosso = trascina.mosso; trascina = null; if (mosso) { cambiato(); opzioni(); } };
    foglio.addEventListener('pointerup', lascia);
    foglio.addEventListener('pointercancel', lascia);
    foglio.addEventListener('dblclick', (e) => { const p = puntoSu(e); const b = pagina().blocchi.findLast((x) => p.x >= x.x && p.x <= x.x + x.w && p.y >= x.y && p.y <= x.y + x.h); if (b && 'testo' in b) scriviTesto(b); else if (b?.tipo === 'immagine') cambiaImmagine(b, 'file'); });

    // Trascinare sulla pagina un articolo dell'elenco o una foto dal computer.
    foglio.addEventListener('dragover', (e) => { if (e.dataTransfer.types.includes('text/x-articolo') || e.dataTransfer.types.includes('Files')) e.preventDefault(); });
    foglio.addEventListener('drop', async (e) => {
        const id = e.dataTransfer.getData('text/x-articolo');
        const dove = puntoSu(e);
        if (!id && !e.dataTransfer.files.length) return;
        e.preventDefault();
        if (id) { mettiArticolo(id, dove); return; }
        for (const f of [...e.dataTransfer.files].slice(0, 10)) {
            const n = await caricaFoto(f);
            if (n) aggiungi('immagine', { file: n }, dove);
        }
    });
    const caricaFoto = async (f) => {
        const d = new FormData();
        d.append('file', f);
        try {
            scrivi('Carico la foto...');
            const { location } = await chiama(percorsi.carica, { method: 'POST', body: d });
            return Number(location.match(/\/file\/(\d+)\//)?.[1]);
        } catch (x) { scrivi('Salvato'); window.avvisa(x.message); return null; }
    };
    const mettiArticolo = async (id, dove = null) => {
        try { aggiungi('articolo', await chiama(`${percorsi.articoli}?id=${id}`), dove); } catch (e) { window.avvisa(e.message); }
    };

    // --- Tastiera
    foglio.addEventListener('focusin', (e) => { const id = e.target.dataset?.id; if (id && id !== scelto && !trascina) scegli(id, false); });
    foglio.addEventListener('keydown', (e) => {
        const b = scelto && blocco(scelto);
        if (!b) return;
        const passo = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];
        if (passo) {
            e.preventDefault();
            const [dx, dy] = passo.map((v) => v * (e.ctrlKey ? 10 : 1));
            if (e.shiftKey) { b.w = tondo(Math.max(5, b.w + dx)); b.h = tondo(Math.max(1, b.h + dy)); } else { b.x = tondo(fra(b.x + dx, 5 - b.w, L - 5)); b.y = tondo(fra(b.y + dy, 5 - b.h, A - 5)); }
            cambiato(`tasti-${b.id}`);
            opzioni();
        } else if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); togli(b.id); } else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); scheda('riquadro'); $('gi-riquadro').querySelector('button, input, select, textarea')?.focus(); } else if (e.key === 'Escape') { scegli(null, false); }
    });
    document.addEventListener('keydown', (e) => {
        if (!(e.ctrlKey || e.metaKey) || e.target.closest('input, textarea, select, dialog, .modal, [contenteditable]')) return;
        const t = e.key.toLowerCase();
        const b = scelto && blocco(scelto);
        if (t === 'z') { e.preventDefault(); viaggia(e.shiftKey ? 1 : -1); } else if (t === 'y') { e.preventDefault(); viaggia(1); } else if (t === 'c' && b && !String(getSelection())) { copiato = { b: copia(b), pagina: pagina().id }; } else if (t === 'v' && copiato) { e.preventDefault(); duplica(copiato.b, copiato.pagina === pagina().id ? 5 : 0); }
    });

    // --- Pannelli
    const scheda = (quale) => ['aggiungi', 'riquadro', 'numero'].forEach((s) => {
        const t = $(`gi-t-${s}`);
        t.setAttribute('aria-selected', s === quale);
        t.tabIndex = s === quale ? 0 : -1;
        $(`gi-${s}`).hidden = s !== quale;
    });
    casa.querySelector('.gi-schede').addEventListener('click', (e) => { const t = e.target.closest('[role=tab]'); if (t) scheda(t.id.slice(5)); });
    casa.querySelector('.gi-schede').addEventListener('keydown', (e) => {
        const tutte = [...casa.querySelectorAll('.gi-schede [role=tab]')];
        const n = tutte.indexOf(e.target) + ({ ArrowRight: 1, ArrowLeft: -1 }[e.key] ?? 0);
        if (e.key.startsWith('Arrow') && tutte[n]) { tutte[n].focus(); scheda(tutte[n].id.slice(5)); }
    });

    let conta = 0;
    const campo = (etichetta, controllo, classe = '') => {
        const id = `gi-c${++conta}`;
        controllo.id = id;
        const l = el('label', { htmlFor: id });
        if (classe === 'spunta') { l.append(controllo, etichetta); return el('div', { className: 'gi-campo spunta' }, l); }
        l.textContent = etichetta;
        return el('div', { className: 'gi-campo' }, l, controllo);
    };
    // Campi legati a un oggetto: scrivono il valore e chiedono di ricomporre.
    const fabbrica = (o, chiave, dopo = () => {}) => {
        const messo = (k, v) => { o[k] = v; cambiato(`${chiave}-${k}`); dopo(k); };
        return {
            testo: (k, n, dati = {}) => campo(n, el('input', { type: 'text', value: o[k] ?? '', ...dati, oninput: (e) => messo(k, e.target.value) })),
            area: (k, n) => campo(n, el('textarea', { rows: 2, value: o[k] ?? '', oninput: (e) => messo(k, e.target.value) })),
            numero: (k, n, min, max, step = 1) => campo(n, el('input', { type: 'number', min, max, step, value: o[k] ?? '', oninput: (e) => { if (e.target.value !== '' && e.target.validity.valid) messo(k, Number(e.target.value)); } })),
            scelta: (k, n, voci) => campo(n, el('select', { onchange: (e) => messo(k, e.target.value) }, ...Object.entries(voci).map(([v, t]) => el('option', { value: v, textContent: t, selected: String(o[k] ?? '') === v })))),
            spunta: (k, n) => campo(n, el('input', { type: 'checkbox', checked: Boolean(o[k]), onchange: (e) => messo(k, e.target.checked) }), 'spunta'),
            colore: (k, n, predefinito, vuotoNome = 'Automatico') => {
                const c = el('input', { type: 'color', value: o[k] ?? predefinito, 'aria-label': n, oninput: (e) => { messo(k, e.target.value); via.disabled = false; } });
                const via = el('button', { type: 'button', className: 'btn btn-outline-primary btn-xs', textContent: vuotoNome, 'aria-label': `${n}: ${vuotoNome.toLowerCase()}`, disabled: !o[k], onclick: () => { messo(k, null); c.value = predefinito; via.disabled = true; } });
                return el('div', { className: 'gi-campo' }, el('span', { className: 'gi-nome', textContent: n }), el('div', { className: 'gi-colore' }, c, via));
            },
        };
    };
    const pulsante = (testo, fai, classe = 'btn-outline-primary') => el('button', { type: 'button', className: `btn ${classe} btn-xs`, textContent: testo, onclick: fai });
    const gruppo = (titolo, ...cosa) => el('details', {}, el('summary', { textContent: titolo }), ...cosa);
    const due = (...cosa) => el('div', { className: 'gi-due' }, ...cosa);
    const FONT = { lora: 'Lora, con le grazie', titillium: 'Titillium, senza grazie', mono: 'Roboto Mono' };

    const cambiaImmagine = async (b, k) => {
        // scegliImmagine è la raccolta a quadratini di registro.js.
        const i = await scegliImmagine(percorsi.immagini);
        if (!i) return;
        b[k] = i.id;
        cambiato();
        opzioni();
    };
    const sceltaImmagine = (b, k, etichetta) => {
        const file = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/gif,image/webp', className: 'visually-hidden', tabIndex: -1, 'aria-hidden': 'true', onchange: async (e) => { const n = e.target.files[0] && await caricaFoto(e.target.files[0]); if (n) { b[k] = n; cambiato(); opzioni(); } } });
        return el('div', { className: 'gi-campo' }, el('span', { className: 'gi-nome', textContent: etichetta }), el('div', { className: 'gi-azioni' }, pulsante(b[k] ? 'Cambia' : 'Scegli', () => cambiaImmagine(b, k)), pulsante('Carica', () => file.click()), ...(b[k] ? [pulsante('Togli', () => { b[k] = null; cambiato(); opzioni(); }, 'btn-outline-danger')] : [])), file);
    };

    // --- Testo formattato, con TinyMCE in una finestra
    let caricato = null;
    const scriviTesto = async (b) => {
        const base = casa.dataset.editor;
        const prendi = (src) => new Promise((ok, no) => { document.head.append(el('script', { src, onload: ok, onerror: no })); });
        const area = el('textarea', { id: 'gi-scrivi', value: b.testo ?? '' });
        const d = el('dialog', { className: 'gi-testo', 'aria-label': 'Testo del riquadro' }, area, el('div', { className: 'd-flex gap-2 justify-content-end mt-3' }, pulsante('Annulla', () => d.close()), pulsante('Fatto', () => {
            b.testo = window.tinymce?.get('gi-scrivi')?.getContent() ?? area.value;
            d.close();
            cambiato();
        }, 'btn-primary')));
        d.addEventListener('close', () => { window.tinymce?.get('gi-scrivi')?.remove(); d.remove(); });
        document.body.append(d);
        d.showModal();
        try {
            if (!window.tinymce) await (caricato ??= prendi(`${base}/tinymce.min.js`));
            if (!window.tinymce.i18n.getCode?.().startsWith('it')) await prendi(new URL('../../js/editor-it.js', `${base}/`).href);
            window.tinymce.init({ target: area, license_key: 'gpl', base_url: base, suffix: '.min', language: 'it', language_load: false, height: Math.min(520, innerHeight - 180), menubar: false, promotion: false, statusbar: false, plugins: 'lists', toolbar: 'undo redo | bold italic | titoletto blockquote | bullist numlist | removeformat', toolbar_mode: 'wrap', valid_elements: 'p,br,strong/b,em/i,h3,blockquote,ul,ol,li', setup: (ed) => ed.ui.registry.addToggleButton('titoletto', { text: 'Titoletto', onAction: () => ed.execCommand('mceToggleFormat', false, 'h3'), onSetup: (b) => ed.selection.selectorChanged('h3', (si) => b.setActive(si)).unbind }), auto_focus: 'gi-scrivi', content_style: 'body{font-family:Georgia,serif;font-size:16px;line-height:1.5;margin:12px}' });
        } catch { caricato = null; }
    };

    // --- Opzioni del riquadro scelto
    const righeGioco = (b, conDefinizione) => {
        b.righe ??= [];
        const lista = el('div');
        const mostra = () => lista.replaceChildren(...b.righe.map((r, n) => el('div', { className: `gi-parola${conDefinizione ? '' : ' sola'}` },
            el('input', { type: 'text', value: r.p ?? '', maxLength: 20, placeholder: 'Parola', 'aria-label': `Parola ${n + 1}`, oninput: (e) => { r.p = e.target.value; cambiato(`${b.id}-p${n}`); } }),
            ...(conDefinizione ? [el('input', { type: 'text', value: r.d ?? '', maxLength: 200, placeholder: 'Definizione', 'aria-label': `Definizione ${n + 1}`, oninput: (e) => {
                r.d = e.target.value;
                // La definizione si corregge anche a schema già fatto.
                const p = (r.p ?? '').normalize('NFD').toUpperCase().replace(/[^A-Z]/g, '');
                b.schema?.parole.filter((x) => x.p === p).forEach((x) => { x.d = r.d; });
                cambiato(`${b.id}-d${n}`);
            } })] : []),
            el('button', { type: 'button', textContent: '✕', 'aria-label': `Togli la parola ${n + 1}`, onclick: () => { b.righe.splice(n, 1); cambiato(); mostra(); } }))));
        mostra();
        return el('div', { className: 'gi-campo' }, el('span', { className: 'gi-nome', textContent: 'Parole' }), lista, pulsante('Aggiungi una parola', () => { if (b.righe.length >= 40) return; b.righe.push({ p: '', d: '' }); mostra(); lista.lastElementChild.querySelector('input').focus(); }));
    };
    const creaGioco = (b, livello) => async () => {
        try {
            const r = await chiama(percorsi.gioco, { method: 'POST', body: JSON.stringify({ tipo: b.tipo, righe: b.righe ?? [], ...(livello ? { livello: livello(), lato: b.schema?.g.length === 36 ? 6 : 9, segni: b.schema?.c ?? '' } : {}) }) });
            b.schema = r.schema;
            cambiato();
            opzioni();
            if (r.fuori.length) window.avvisa(`Non trovano posto: ${r.fuori.join(', ')}. Riprova, oppure cambia qualche parola.`);
        } catch (e) { window.avvisa(e.message); }
    };
    const crea = (b, livello = null) => el('div', { className: 'gi-azioni' }, pulsante(b.schema ? 'Crea un altro schema' : 'Crea lo schema', creaGioco(b, livello), 'btn-primary'));

    const avvisi = () => {
        const b = scelto && blocco(scelto);
        const dove = $('gi-riquadro').querySelector('[data-avviso]');
        if (!b || !dove) return;
        const f = composte.get(pagina().id)?.blocchi.get(b.id);
        const mostra = Boolean(f?.avanza);
        if (mostra === !dove.hidden) return;
        dove.hidden = !mostra;
        dove.replaceChildren(...(mostra ? [el('p', { className: 'small mb-2', textContent: 'Non entra tutto: allarga il riquadro o riduci il carattere.' }), ...(['articolo', 'testo', 'seguito'].includes(b.tipo) ? [pulsante('Continua altrove', () => continua(b), 'btn-primary')] : [])] : []));
    };
    const opzioni = () => {
        const dove = $('gi-riquadro');
        const b = scelto && blocco(scelto);
        const attivo = dove.contains(document.activeElement) ? document.activeElement.dataset.k : null;
        if (!b) { dove.replaceChildren(el('p', { textContent: 'Premi un riquadro della pagina per cambiarlo.' })); return; }
        const c = fabbrica(b, b.id);
        const misura = (k, n) => el('div', {}, el('label', { htmlFor: `gi-m-${k}`, textContent: n }), el('input', { type: 'number', id: `gi-m-${k}`, 'data-k': k, step: 1, value: b[k], onchange: (e) => { if (e.target.value === '') return; b[k] = Math.max(k === 'w' ? 5 : k === 'h' ? 1 : -400, Number(e.target.value)); cambiato(); } }));
        const colonne = () => c.scelta('colonne', 'Colonne', { 1: '1', 2: '2', 3: '3', 4: '4' });
        const aspetto = (nomeColore = 'Colore') => gruppo('Colori e bordo', due(c.colore('colore', nomeColore, doc.colore), c.colore('sfondo', 'Sfondo', '#f3ead7', 'Nessuno')), c.spunta('bordo', 'Bordo'));
        const corpo = (min = 6, max = 24) => c.numero('corpo', 'Carattere del testo', min, max, 0.5);
        const parti = {
            testata: () => [c.testo('titolo', 'Nome del giornale'), c.testo('sotto', 'Frase sotto il nome'), c.testo('sx', 'A sinistra'), c.testo('ce', 'Al centro'), c.testo('dx', 'A destra'), sceltaImmagine(b, 'logo', 'Logo'), c.numero('corpo', 'Grandezza del nome', 12, 150), c.scelta('font', 'Carattere', { '': 'Come i titoli', ...FONT }), aspetto('Colore delle scritte')],
            articolo: () => [el('div', { className: 'gi-azioni' }, pulsante('Modifica il testo', () => scriviTesto(b), 'btn-primary'), ...(b.articolo ? [pulsante('Riprendi dal sito', async () => { if (!await window.chiedi('Sostituire titolo, testo e foto con quelli dell\'articolo sul minisito?', { ok: 'Sostituisci' })) return; try { Object.assign(b, await chiama(`${percorsi.articoli}?id=${b.articolo}`)); cambiato(); opzioni(); } catch (e) { window.avvisa(e.codice === 404 ? 'L\'articolo non c\'è più.' : e.message); } })] : [])),
                c.area('titolo', 'Titolo'), c.area('sommario', 'Sommario'), due(c.testo('etichetta', 'Rubrica'), c.testo('firma', 'Firma')), due(colonne(), corpo()), due(c.numero('grande', 'Carattere del titolo', 8, 90), c.scelta('allinea', 'Testo', { sinistra: 'A sinistra', giustificato: 'Giustificato' })),
                gruppo('Foto', sceltaImmagine(b, 'file', 'Foto'), c.scelta('posto', 'Posizione', { sotto: 'Sotto il titolo', sopra: 'Sopra il titolo', colonna: 'Nella prima colonna' }), c.numero('alta', 'Altezza in mm', 10, 300), c.testo('dida', 'Didascalia')), aspetto('Colore della rubrica')],
            seguito: () => [el('p', { className: 'small', textContent: 'Prosegue il testo di un altro riquadro: si riempie da solo.' }), c.testo('etichetta', 'Scritta in alto'), colonne(), aspetto('Colore della scritta')],
            testo: () => [el('div', { className: 'gi-azioni' }, pulsante('Modifica il testo', () => scriviTesto(b), 'btn-primary')), due(corpo(6, 120), colonne()), c.scelta('allinea', 'Testo', { sinistra: 'A sinistra', centro: 'Al centro', destra: 'A destra', giustificato: 'Giustificato' }), c.scelta('font', 'Carattere', { '': 'Come i testi', ...FONT }), aspetto('Colore del testo')],
            immagine: () => [sceltaImmagine(b, 'file', 'Immagine'), c.scelta('adatta', 'Adatta', { riempi: 'Riempi il riquadro', intera: 'Mostra tutta, come i loghi' }), due(c.numero('fx', 'Sposta di lato %', 0, 100, 5), c.numero('fy', 'Sposta in alto %', 0, 100, 5)), c.testo('dida', 'Didascalia'), c.spunta('bordo', 'Bordo')],
            forma: () => [c.scelta('forma', 'Forma', { riquadro: 'Riquadro', linea: 'Linea' }), c.numero('spesso', 'Spessore in mm', 0, 5, 0.1), due(c.colore('colore', 'Colore', '#1a1a1a'), c.colore('sfondo', 'Fondo', '#f3ead7', 'Nessuno'))],
            sommario: () => [c.testo('titolo', 'Titolo'), corpo(), aspetto('Colore dei numeri')],
            cruciverba: () => [c.testo('titolo', 'Titolo'), c.area('istruzioni', 'Istruzioni'), righeGioco(b, true), crea(b), due(colonne(), corpo(6, 16)), aspetto()],
            parole: () => [c.testo('titolo', 'Titolo'), c.area('istruzioni', 'Istruzioni'), righeGioco(b, b.elenco === 'definizioni'), c.scelta('elenco', 'Sotto la griglia', { parole: 'Le parole', definizioni: 'Le definizioni', niente: 'Niente' }), crea(b), due(colonne(), corpo(6, 16)), aspetto()],
            sudoku: () => { const l = el('select', {}, ...Object.entries({ facile: 'Facile', medio: 'Medio', difficile: 'Difficile' }).map(([value, textContent]) => el('option', { value, textContent }))); return [c.testo('titolo', 'Titolo'), c.area('istruzioni', 'Istruzioni'), campo('Difficoltà', l), crea(b, () => l.value), aspetto()]; },
            gioco: () => [c.testo('titolo', 'Titolo'), c.area('istruzioni', 'Istruzioni'), el('p', { className: 'small', textContent: 'Domande e parole si cambiano nella scheda Giochi del minisito: poi rimetti il gioco in pagina.' }), ...(b.genere === 'quiz' ? [due(c.numero('da', 'Dalla domanda', 1, 40), c.numero('a', 'Alla domanda', 1, 40))] : []), ...(b.genere === 'quiz' ? [due(colonne(), corpo(6, 16))] : [corpo(6, 16)]), aspetto()],
            soluzioni: () => [el('p', { className: 'small', textContent: 'Raccoglie da solo le soluzioni di tutti i giochi del numero.' }), c.testo('titolo', 'Titolo'), aspetto()],
        }[b.tipo]();
        const altrove = el('select', { 'aria-label': 'Sposta in un\'altra pagina', onchange: (e) => { const n = Number(e.target.value); pagina().blocchi = pagina().blocchi.filter((x) => x !== b); doc.pagine[n].blocchi.push(b); vai(n); cambiato(); scegli(b.id); } }, ...doc.pagine.map((p, n) => el('option', { value: n, textContent: `Pagina ${n + 1}`, selected: n === qui })));
        dove.replaceChildren(el('p', { className: 'fw-bold mb-2', textContent: TIPI[b.tipo][0] }), el('div', { 'data-avviso': '', hidden: true, className: 'alert alert-warning p-2 mb-3' }), ...parti,
            gruppo('Posizione', el('div', { className: 'gi-misure' }, misura('x', 'Sin.'), misura('y', 'Alto'), misura('w', 'Largo'), misura('h', 'Lungo')), campo('Pagina', altrove), el('div', { className: 'gi-azioni' }, pulsante('Porta davanti', () => livello(b.id, 1)), pulsante('Porta dietro', () => livello(b.id, -1)))),
            el('div', { className: 'gi-azioni mt-2' }, pulsante('Duplica', () => duplica(b)), pulsante('Elimina', () => togli(b.id), 'btn-outline-danger')));
        if (attivo) { const m = dove.querySelector(`[data-k="${attivo}"]`); m?.closest('details').setAttribute('open', ''); m?.focus(); }
        avvisi();
    };

    // --- Opzioni del numero e della pagina
    const opzioniNumero = () => {
        const p = fabbrica(pagina(), `p${qui}`, mostraPagine);
        const n = fabbrica(numero, 'numero');
        const d = fabbrica(doc, 'doc');
        const fissa = (k, nomeGruppo) => { const f = fabbrica(doc[k], k); return gruppo(nomeGruppo, f.testo('sx', 'A sinistra'), f.testo('ce', 'Al centro'), f.testo('dx', 'A destra'), f.spunta('riga', 'Linea')); };
        const [aperta, titolo] = [el('div', {}, el('p', { className: 'fw-bold mb-2', textContent: `Pagina ${qui + 1}` }), p.spunta('fisse', 'Mostra testatina e piè di pagina'), p.colore('sfondo', 'Sfondo della pagina', '#f3ead7', 'Bianco')), el('p', { className: 'fw-bold mb-2 mt-3', textContent: 'Tutto il numero' })];
        const data = el('input', { type: 'date', value: numero.data ?? '', onchange: (e) => { numero.data = e.target.value || null; cambiato(); } });
        $('gi-numero').replaceChildren(aperta, titolo, n.testo('titolo', 'Nome del numero', { maxLength: 200 }), campo('Data', data), due(d.scelta('titoli', 'Titoli', FONT), d.scelta('testi', 'Testi', FONT)), el('div', { className: 'gi-campo' }, campo('Colore del giornale', el('input', { type: 'color', value: doc.colore, className: 'gi-solo-colore', oninput: (e) => { doc.colore = e.target.value; cambiato('doc-colore'); } }))), fissa('sopra', 'Testatina'), fissa('sotto', 'Piè di pagina'),
            el('p', { className: 'small mt-2', textContent: 'Nelle scritte puoi usare {pagina}, {pagine}, {giornale}, {numero} e {data}: cambiano da soli.' }));
    };

    // --- Aggiunte ed elenco degli articoli
    Object.entries(TIPI).filter(([k]) => k !== 'seguito' && k !== 'gioco').forEach(([k, [n, i]]) => {
        const b = el('button', { type: 'button', onclick: () => aggiungi(k) });
        b.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true">${i}</svg>`;
        b.append(n);
        $('gi-tipi').append(b);
    });
    let giro = 0;
    const cercaArticoli = async () => {
        const mio = ++giro;
        const r = await chiama(`${percorsi.articoli}?${new URLSearchParams({ q: $('gi-cerca').value })}`).catch(() => null);
        if (mio !== giro) return;
        $('gi-articoli').replaceChildren(...(r?.length ? r.map((a) => el('li', { draggable: true, ondragstart: (e) => e.dataTransfer.setData('text/x-articolo', a.id) }, el('span', {}, a.titolo, el('small', { textContent: a.nota })), el('button', { type: 'button', className: 'btn btn-outline-primary btn-xs', textContent: 'Aggiungi', 'aria-label': `Aggiungi ${a.titolo}`, onclick: () => mettiArticolo(a.id) }))) : [el('li', { textContent: r ? 'Nessun articolo trovato.' : 'Elenco non disponibile.' })]));
    };
    let pausa = null;
    $('gi-cerca').addEventListener('input', () => { clearTimeout(pausa); pausa = setTimeout(cercaArticoli, 250); });

    // I giochi già pronti nel minisito.
    chiama(percorsi.giochi).then((r) => {
        $('gi-senza-giochi').hidden = r.length > 0;
        $('gi-giochi').replaceChildren(...r.map((g) => el('li', {}, el('span', {}, g.titolo, el('small', { textContent: g.nota })), el('button', { type: 'button', className: 'btn btn-outline-primary btn-xs', textContent: 'Aggiungi', 'aria-label': `Aggiungi il gioco ${g.titolo}`, onclick: async () => {
            try { const { tipo, ...dati } = await chiama(`${percorsi.giochi}?id=${g.id}`); aggiungi(tipo, dati); } catch (e) { window.avvisa(e.message); }
        } }))));
    }).catch(() => {});

    // --- Barra dei comandi
    $('gi-modello').append(...Object.entries(modelli).map(([value, m]) => el('option', { value, textContent: m.nome })));
    const ingrandisci = (v) => { zoom = fra(v, 0.4, 3); $('gi-zoom').textContent = `${Math.round(zoom * 100)}%`; mostraFoglio(); };
    casa.addEventListener('click', (e) => ({ annulla: () => viaggia(-1), ripeti: () => viaggia(1), meno: () => ingrandisci(zoom - 0.2), piu: () => ingrandisci(zoom + 0.2), pagina: () => mettiPagina(modelli[$('gi-modello').value].pagina, qui + 1) }[e.target.closest('[data-c]')?.dataset.c]?.()));
    $('gi-guide').addEventListener('change', () => mostraFoglio());
    addEventListener('resize', () => mostraFoglio());
    // PDF e pubblicazione partono solo da quello che è già salvato.
    const pronto = async () => { while (!fermo && (attesa || inCorso)) { if (attesa && !inCorso) await salva(); else await new Promise((r) => { setTimeout(r, 100); }); if ($('gi-stato').classList.contains('errore')) return false; } return !fermo; };
    $('gi-pdf').addEventListener('click', async (e) => {
        if (!attesa && !inCorso) return;
        e.preventDefault();
        const f = window.open('', '_blank');
        if (await pronto()) f.location = e.currentTarget?.href ?? $('gi-pdf').href; else f.close();
    });
    document.querySelector('form[action$="/pubblica"]')?.addEventListener('submit', async (e) => {
        if (!attesa && !inCorso) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        if (await pronto()) e.target.submit();
    });

    accogli(stato);
    comandi();
    mostraPagine();
    opzioni();
    opzioniNumero();
    cercaArticoli();
    ingrandisci(1);
    document.fonts?.ready.then(() => mostraFoglio());
})();

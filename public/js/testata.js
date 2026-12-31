// Editor della testata dei documenti. Misure in millimetri su una striscia larga 182, come un A4 in piedi.
(() => {
    const casa = document.getElementById('testata');
    if (!casa) return;
    const leggi = (k) => JSON.parse(casa.dataset[k]);
    const [modelli, dati, loghi, percorsi] = ['modelli', 'dati', 'loghi', 'percorsi'].map(leggi);
    const L = Number(casa.dataset.larga);
    const [BASSA, ALTA] = leggi('alta');
    const MANCA = casa.dataset.manca;
    const $ = (id) => document.getElementById(id);
    const [foglio, striscia, tavolo] = ['td-foglio', 'td-striscia', 'td-tavolo'].map($);
    const copia = (x) => JSON.parse(JSON.stringify(x));
    const tondo = (v) => Math.round(v * 10) / 10;
    const fra = (v, min, max) => Math.max(min, Math.min(max, v));
    const el = (tag, d = {}, ...figli) => {
        const e = document.createElement(tag);
        Object.entries(d).forEach(([k, v]) => { if (k.startsWith('on')) e.addEventListener(k.slice(2), v); else if (k in e && k !== 'list' && k !== 'style') e[k] = v; else e.setAttribute(k, v); });
        e.append(...figli);
        return e;
    };

    let n = 0;
    const conId = (d) => ({ ...d, blocchi: d.blocchi.map((b) => ({ ...b, id: `t${++n}` })) });
    let doc = conId(leggi('doc'));
    let versione = casa.dataset.versione;
    let scelto = null;
    let indietro = [];
    let avanti = [];
    let salvato = JSON.stringify(doc);
    const blocco = () => doc.blocchi.find((b) => b.id === scelto);
    const scala = () => foglio.clientWidth ? striscia.clientWidth / L : 3;

    // Come nel server: un pezzo fra due trattini sparisce se i suoi dati sono vuoti.
    const testo = (t) => (t ?? '').split('\n').map((riga) => {
        const pezzi = riga.split(' - ').filter((p) => {
            const noti = [...p.matchAll(/\{([a-z_]+)\}/g)].map((m) => m[1]).filter((k) => k in dati);
            return !noti.length || noti.some((k) => dati[k][1] !== '');
        });
        return pezzi.length ? pezzi.map((p) => p.replace(/\{([a-z_]+)\}/g, (tutto, k) => (k in dati ? dati[k][1] : tutto)).trim()).join(' - ') : null;
    }).filter((r) => r !== null).join('\n');
    const indirizzo = (b) => (b.tipo === 'raccolta' ? `${percorsi.loghi}/${b.nome}.${loghi[b.nome][1]}` : b.tipo === 'logo' ? percorsi.logo : b.file ? `${percorsi.immagini}/${b.file}` : null);
    const nome = (b) => ({ raccolta: () => loghi[b.nome][0], logo: () => 'Logo della scuola', immagine: () => 'Immagine', linea: () => 'Linea', testo: () => `Testo: ${testo(b.testo).slice(0, 50) || 'vuoto'}` })[b.tipo]();

    // --- Disegno
    const disegna = (b, s, dove) => {
        Object.assign(dove.style, { left: `${b.x * s}px`, top: `${b.y * s}px`, width: `${b.w * s}px`, height: `${b.h * s}px` });
        if (b.tipo === 'testo') {
            const t = el('div', { className: 'td-testo' }, testo(b.testo));
            Object.assign(t.style, { fontFamily: `td-${b.carattere || 'sans'}`, fontSize: `${(b.corpo || 9) * 0.352778 * s}px`, color: b.colore, textAlign: b.allinea, fontWeight: b.grassetto ? 700 : 400, fontStyle: b.corsivo ? 'italic' : 'normal' });
            dove.append(t);
        } else if (b.tipo === 'linea') {
            const spesso = `${Math.max(1, b.spesso * 0.352778 * s)}px solid ${b.colore}`;
            const l = el('div');
            Object.assign(l.style, b.w >= b.h ? { borderTop: spesso } : { borderLeft: spesso, height: '100%' });
            dove.append(l);
        } else if (indirizzo(b)) {
            if (b.tipo === 'raccolta' && loghi[b.nome][2]) {
                const t = el('div', { className: 'td-tinta' });
                t.style.setProperty('--m', `url("${indirizzo(b)}")`);
                t.style.background = b.colore || '#1a1a1a';
                dove.append(t);
            } else dove.append(el('img', { src: indirizzo(b), alt: '', draggable: false }));
        } else dove.append(el('div', { className: 'td-vuoto' }, b.tipo === 'logo' ? 'Logo della scuola: caricalo in Istituto' : 'Immagine'));
        return dove;
    };
    const MANICI = [[0, 0, 'nwse'], [0.5, 0, 'ns'], [1, 0, 'nesw'], [0, 0.5, 'ew'], [1, 0.5, 'ew'], [0, 1, 'nesw'], [0.5, 1, 'ns'], [1, 1, 'nwse']];
    const mostra = (fuoco = false) => {
        const largo = Math.max(300, tavolo.clientWidth - 40);
        foglio.style.width = `${largo}px`;
        foglio.style.padding = `${largo / 15}px`;
        const s = scala();
        striscia.style.height = `${doc.alta * s}px`;
        const pezzi = doc.blocchi.map((b) => disegna(b, s, el('div', { className: `td-b${b.id === scelto ? ' scelto' : ''}`, tabIndex: 0, role: 'button', 'data-id': b.id, 'aria-label': nome(b), 'aria-pressed': b.id === scelto })));
        const b = blocco();
        const manici = b ? MANICI.map(([mx, my, c]) => { const m = el('span', { className: 'td-m', 'data-m': `${mx},${my}` }); m.style.cssText = `left:${(b.x + b.w * mx) * s}px;top:${(b.y + b.h * my) * s}px;cursor:${c}-resize`; return m; }) : [];
        striscia.replaceChildren(...pezzi, ...manici, el('span', { className: 'td-bordo', title: 'Trascina per cambiare l\'altezza' }));
        controlla();
        $('td-alta').value = doc.alta;
        if (fuoco) striscia.querySelector('.scelto')?.focus({ preventScroll: true });
        const nuovo = JSON.stringify(doc) !== salvato;
        if (nuovo) dici('Da salvare');
        casa.querySelector('[data-c=annulla]').disabled = !indietro.length;
        casa.querySelector('[data-c=ripeti]').disabled = !avanti.length;
    };
    const lungo = (b) => { const t = striscia.querySelector(`[data-id="${b.id}"] .td-testo`); return t ? t.offsetHeight / scala() : b.h; };
    const controlla = () => {
        const avvisi = [];
        doc.blocchi.forEach((b) => {
            const stretto = b.tipo === 'testo' && lungo(b) > b.h + 0.6;
            const fuori = b.y + b.h > doc.alta + 0.2;
            striscia.querySelector(`[data-id="${b.id}"]`).classList.toggle('fuori', stretto || fuori);
            if (stretto) avvisi.push('Un testo non entra nel suo riquadro.');
            if (fuori) avvisi.push('Un elemento esce dalla testata.');
            if (b.tipo === 'testo' && b.testo.includes(MANCA)) avvisi.push(`Completa il testo dove c'è "${MANCA}".`);
        });
        const a = $('td-avviso');
        a.hidden = !avvisi.length;
        a.replaceChildren([...new Set(avvisi)].join(' '), ...(avvisi.some((x) => !x.startsWith('Completa')) ? [' ', el('button', { type: 'button', className: 'btn btn-outline-primary btn-xs', onclick: () => cambia(adatta) }, 'Sistema da solo')] : []));
    };
    // Allunga i testi che non entrano, sposta in giù quello che sta sotto e alza la testata.
    const adatta = () => {
        [...doc.blocchi].sort((a, b) => a.y - b.y).forEach((b) => {
            const manca = b.tipo === 'testo' ? tondo(lungo(b) - b.h) : 0;
            if (manca <= 0) return;
            const sotto = b.y + b.h - 0.5;
            doc.blocchi.forEach((x) => { if (x !== b && x.y >= sotto && x.x < b.x + b.w && b.x < x.x + x.w) x.y = tondo(x.y + manca); });
            b.h = tondo(b.h + manca);
        });
        doc.alta = fra(Math.ceil(Math.max(doc.alta, ...doc.blocchi.map((b) => b.y + b.h))), BASSA, ALTA);
    };
    const dici = (t, errore = false) => { const s = $('gi-stato'); s.textContent = t; s.classList.toggle('errore', errore); };

    // --- Modifiche, con annulla e ripeti
    let ultima = '';
    const segna = (chiave = '') => {
        if (!chiave || chiave !== ultima) indietro.push(JSON.stringify(doc));
        if (indietro.length > 100) indietro.shift();
        ultima = chiave;
        avanti = [];
    };
    const cambia = (fa, chiave = '', pannello = true) => { segna(chiave); fa(); mostra(); if (pannello) mostraElemento(); };
    const torna = (da, a) => {
        if (!da.length) return;
        a.push(JSON.stringify(doc));
        doc = JSON.parse(da.pop());
        ultima = '';
        if (!blocco()) scelto = null;
        mostra(); mostraElemento();
        if (JSON.stringify(doc) === salvato) dici('Nessuna modifica');
    };
    const scegli = (id, fuoco = false) => { scelto = id; mostra(fuoco); mostraElemento(); };
    const togli = () => { if (scelto) cambia(() => { doc.blocchi = doc.blocchi.filter((b) => b.id !== scelto); scelto = null; }); };
    // Il punto dove il nuovo elemento copre meno gli altri; a parità, quello più al centro.
    const ingombro = (b) => {
        const t = b.tipo === 'testo' && striscia.querySelector(`[data-id="${b.id}"] .td-testo`)?.firstChild;
        if (!t) return b;
        const zona = document.createRange();
        zona.selectNode(t);
        const r = zona.getBoundingClientRect();
        const s = striscia.getBoundingClientRect();
        return { x: (r.left - s.left) / scala(), y: (r.top - s.top) / scala(), w: r.width / scala(), h: r.height / scala() };
    };
    const libero = (w, h) => {
        let m = null;
        const altri = doc.blocchi.map(ingombro);
        for (let y = 0; y <= doc.alta - h + 0.01; y += Math.max(1, (doc.alta - h) / 8)) {
            for (let i = 0; i <= 12; i++) {
                const x = ((L - w) * i) / 12;
                const copre = altri.reduce((t, b) => t + Math.max(0, Math.min(x + w, b.x + b.w) - Math.max(x, b.x)) * Math.max(0, Math.min(y + h, b.y + b.h) - Math.max(y, b.y)), 0) + Math.abs(i - 6) / 100;
                if (!m || copre < m.copre) m = { copre, x, y };
            }
        }
        return m;
    };
    const aggiungi = (b, x = null, y = null) => {
        if (doc.blocchi.length >= 30) return window.avvisa('La testata può avere al massimo 30 elementi.');
        const w = Math.min(b.w, L);
        const h = Math.min(b.h, doc.alta);
        const posto = x === null ? libero(w, h) : { x: x - w / 2, y: y - h / 2 };
        cambia(() => {
            scelto = `t${++n}`;
            doc.blocchi.push({ ...b, id: scelto, w, h, x: tondo(fra(posto.x, 0, L - w)), y: tondo(fra(posto.y, 0, doc.alta - h)) });
        });
        apri('elemento');
    };

    // --- Aggiungi
    const TIPI = [
        ['Testo', '<path d="M5 6V4h14v2M12 4v16M9 20h6"/>', { tipo: 'testo', w: 90, h: 6, testo: 'Scrivi qui', corpo: 10, allinea: 'center', carattere: 'sans', colore: '#1a1a1a' }],
        ['Dati della scuola', '<path d="M3 21h18M5 21V9l7-5 7 5v12M10 21v-6h4v6"/>', { tipo: 'testo', w: 120, h: 12, testo: '{nome_scuola}\n{indirizzo} - {comune}\nTel. {telefono} - {email}', corpo: 8, allinea: 'center', carattere: 'sans', colore: '#1a1a1a' }],
        ['Logo della scuola', '<path d="M12 3l8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z"/>', { tipo: 'logo', w: 26, h: 26 }],
        ['Linea', '<path d="M3 12h18"/>', { tipo: 'linea', w: L, h: 1, spesso: 1.2, colore: '#333333' }],
        ['Linea verticale', '<path d="M12 3v18"/>', { tipo: 'linea', w: 1, h: 20, spesso: 1, colore: '#333333' }],
    ];
    TIPI.forEach(([titolo, icona, b]) => {
        const p = el('button', { type: 'button', onclick: () => aggiungi(copia(b)) });
        p.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true">${icona}</svg>`;
        p.append(titolo);
        $('td-tipi').append(p);
    });
    const proporzione = (i) => (i.naturalWidth && i.naturalHeight ? i.naturalWidth / i.naturalHeight : 1);
    const misura = (r) => { const h = Math.min(18, doc.alta - 1); return r * h > 60 ? { w: 60, h: tondo(60 / r) } : { w: tondo(h * r), h }; };
    Object.entries(loghi).forEach(([k, [titolo, tipo, tinta]]) => {
        const i = el('img', { src: `${percorsi.loghi}/${k}.${tipo}`, alt: '' });
        $('td-loghi').append(el('button', { type: 'button', onclick: () => aggiungi({ tipo: 'raccolta', nome: k, ...(tinta ? { colore: '#0b4a8f' } : {}), ...misura(proporzione(i)) }) }, i, titolo));
    });
    const carica = async (file, x = null, y = null) => {
        if (!file) return;
        dici('Carico l\'immagine…');
        const corpo = new FormData();
        corpo.append('file', file);
        try {
            const { file: f } = await chiama(percorsi.carica, { method: 'POST', body: corpo });
            const i = new Image();
            i.src = `${percorsi.immagini}/${f}`;
            await i.decode().catch(() => {});
            aggiungi({ tipo: 'immagine', file: f, ...misura(proporzione(i)) }, x, y);
        } catch (e) { dici('Immagine non caricata', true); window.avvisa(e.message); }
    };
    $('td-file').addEventListener('change', (e) => { carica(e.target.files[0]); e.target.value = ''; });
    ['dragenter', 'dragover'].forEach((k) => tavolo.addEventListener(k, (e) => { if (e.dataTransfer?.types.includes('Files')) { e.preventDefault(); striscia.classList.add('sopra'); } }));
    tavolo.addEventListener('dragleave', (e) => { if (!tavolo.contains(e.relatedTarget)) striscia.classList.remove('sopra'); });
    tavolo.addEventListener('drop', (e) => {
        if (!e.dataTransfer?.files.length) return;
        e.preventDefault();
        striscia.classList.remove('sopra');
        const r = striscia.getBoundingClientRect();
        carica(e.dataTransfer.files[0], (e.clientX - r.left) / scala(), (e.clientY - r.top) / scala());
    });
    $('td-alta').min = BASSA;
    $('td-alta').max = ALTA;
    $('td-alta').addEventListener('change', (e) => cambia(() => { doc.alta = fra(tondo(Number(e.target.value) || doc.alta), BASSA, ALTA); }));

    // --- Opzioni dell'elemento
    const campo = (titolo, controllo, spunta = false) => {
        controllo.id = `td-c${++n}`;
        const e = el('label', { htmlFor: controllo.id }, ...(spunta ? [controllo, titolo] : [titolo]));
        return el('div', { className: `gi-campo${spunta ? ' spunta' : ''}` }, e, ...(spunta ? [] : [controllo]));
    };
    const numero = (b, k, titolo, min, max, passo = 0.5) => campo(titolo, el('input', { type: 'number', min, max, step: passo, value: b[k], onchange: (e) => cambia(() => { b[k] = fra(tondo(Number(e.target.value) || 0), min, max); limita(b); }) }));
    const scelta = (b, k, titolo, voci) => { const s = el('select', { onchange: (e) => cambia(() => { b[k] = e.target.value; }) }, ...Object.entries(voci).map(([v, t]) => el('option', { value: v }, t))); s.value = b[k]; return campo(titolo, s); };
    const spunta = (b, k, titolo) => campo(titolo, el('input', { type: 'checkbox', checked: !!b[k], onchange: (e) => cambia(() => { b[k] = e.target.checked; }) }), true);
    const colore = (b) => el('div', { className: 'gi-colore' }, campo('Colore', el('input', { type: 'color', value: b.colore || '#1a1a1a', oninput: (e) => cambia(() => { b.colore = e.target.value; }, `colore${b.id}`, false) })));
    const limita = (b) => { b.w = fra(b.w, 1, L); b.h = fra(b.h, 1, doc.alta); b.x = tondo(fra(b.x, 0, L - b.w)); b.y = tondo(fra(b.y, 0, doc.alta - b.h)); };
    const mostraElemento = () => {
        const p = $('td-elemento');
        const b = blocco();
        if (!b) return p.replaceChildren(el('p', { className: 'small' }, 'Scegli un elemento della testata per cambiarlo.'));
        const parti = [el('p', { className: 'gi-nome' }, nome(b))];
        if (b.tipo === 'testo') {
            const area = el('textarea', { rows: 4, maxLength: 1000, value: b.testo, oninput: () => cambia(() => { b.testo = area.value; }, `testo${b.id}`, false) });
            const dato = el('select', { onchange: () => { if (!dato.value) return; area.setRangeText(`{${dato.value}}`, area.selectionStart, area.selectionEnd, 'end'); dato.value = ''; area.dispatchEvent(new Event('input')); area.focus(); } }, el('option', { value: '' }, 'Scegli…'), ...Object.entries(dati).map(([k, [t, v]]) => el('option', { value: k }, `${t}${v ? `: ${v}` : ' (vuoto)'}`)));
            parti.push(campo('Testo', area), campo('Inserisci un dato della scuola', dato), el('div', { className: 'gi-due' }, numero(b, 'corpo', 'Grandezza', 5, 40), scelta(b, 'allinea', 'Allinea', { left: 'Sinistra', center: 'Centro', right: 'Destra' })), el('div', { className: 'gi-due' }, spunta(b, 'grassetto', 'Grassetto'), spunta(b, 'corsivo', 'Corsivo')), scelta(b, 'carattere', 'Carattere', { sans: 'Lineare', serif: 'Con le grazie' }), colore(b));
        } else if (b.tipo === 'linea') parti.push(numero(b, 'spesso', 'Spessore', 0.3, 6, 0.1), colore(b));
        else if (b.tipo === 'raccolta' && loghi[b.nome][2]) parti.push(colore(b));
        parti.push(el('div', { className: 'gi-misure' }, numero(b, 'x', 'Sinistra', 0, L), numero(b, 'y', 'Alto', 0, ALTA), numero(b, 'w', 'Largo', 1, L), numero(b, 'h', 'Alto mm', 1, ALTA)));
        const tasto = (t, f, c = 'primary') => el('button', { type: 'button', className: `btn btn-outline-${c} btn-xs`, onclick: f }, t);
        parti.push(el('div', { className: 'gi-azioni' }, tasto('Al centro', () => cambia(() => { b.x = tondo((L - b.w) / 2); })), tasto('Duplica', () => aggiungi({ ...copia(b) }, b.x + b.w / 2 + 4, b.y + b.h / 2 + 4)), tasto('Togli', togli, 'danger')));
        p.replaceChildren(...parti);
    };

    // --- Modelli
    const mostraModelli = () => $('td-modelli').replaceChildren(el('p', { className: 'small' }, 'Scegline uno come base: poi puoi cambiare tutto.'), ...Object.values(modelli).map((m) => {
        const s = 265 / L;
        const mini = el('div', { className: 'mini' });
        mini.style.height = `${m.alta * s}px`;
        m.blocchi.forEach((b) => { const d = el('div', { className: 'td-mini' }); d.style.position = 'absolute'; mini.append(disegna(b, s, d)); });
        return el('button', { type: 'button', className: 'td-modello', onclick: () => { cambia(() => { doc = conId(copia({ alta: m.alta, blocchi: m.blocchi })); scelto = null; }); adatta(); mostra(); } }, mini, m.nome);
    }));
    const apri = (quale) => ['aggiungi', 'elemento', 'modelli'].forEach((k) => { const si = k === quale; $(`td-${k}`).hidden = !si; const t = $(`td-t-${k}`); t.setAttribute('aria-selected', si); t.tabIndex = si ? 0 : -1; });
    casa.querySelector('.gi-schede').addEventListener('click', (e) => { const t = e.target.closest('[role=tab]'); if (t) apri(t.id.slice(5)); });
    casa.querySelector('.gi-schede').addEventListener('keydown', (e) => {
        if (!['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
        const t = [...casa.querySelectorAll('[role=tab]')];
        const q = t[(t.indexOf(document.activeElement) + (e.key === 'ArrowRight' ? 1 : 2)) % 3];
        apri(q.id.slice(5));
        q.focus();
    });

    // --- Trascinamento
    let presa = null;
    const aggancia = (valori, mete) => { let m = null; valori.forEach((v) => mete.forEach((t) => { const d = t - v; if (Math.abs(d) < 1.5 && (!m || Math.abs(d) < Math.abs(m.d))) m = { d, t }; })); return m; };
    striscia.addEventListener('pointerdown', (e) => {
        if (e.button) return;
        const manico = e.target.dataset.m;
        const pezzo = e.target.closest('.td-b');
        const bordo = e.target.classList.contains('td-bordo');
        if (!manico && !pezzo && !bordo) { scegli(null); return; }
        e.preventDefault();
        if (pezzo) { scegli(pezzo.dataset.id, true); apri('elemento'); }
        presa = { x: e.clientX, y: e.clientY, prima: JSON.stringify(doc), b: bordo ? null : copia(blocco()), alta: doc.alta, manico: manico?.split(',').map(Number), bordo };
        striscia.setPointerCapture(e.pointerId);
    });
    striscia.addEventListener('pointermove', (e) => {
        if (!presa) return;
        const s = scala();
        let dx = (e.clientX - presa.x) / s;
        let dy = (e.clientY - presa.y) / s;
        if (!presa.mosso && Math.hypot(dx, dy) * s < 3) return;
        presa.mosso = true;
        if (presa.bordo) { doc.alta = fra(Math.round(presa.alta + dy), BASSA, ALTA); mostra(); return; }
        const b = blocco();
        const o = presa.b;
        const altri = doc.blocchi.filter((x) => x !== b);
        const mx = [0, L / 2, L, ...altri.flatMap((x) => [x.x, x.x + x.w / 2, x.x + x.w])];
        const my = [0, doc.alta, ...altri.flatMap((x) => [x.y, x.y + x.h / 2, x.y + x.h])];
        let gx = null;
        let gy = null;
        if (!presa.manico) {
            if (!e.altKey) { gx = aggancia([o.x + dx, o.x + dx + o.w / 2, o.x + dx + o.w], mx); gy = aggancia([o.y + dy, o.y + dy + o.h / 2, o.y + dy + o.h], my); }
            b.x = tondo(fra(o.x + dx + (gx?.d ?? 0), 0, L - b.w));
            b.y = tondo(fra(o.y + dy + (gy?.d ?? 0), 0, Math.max(0, doc.alta - b.h)));
        } else {
            const [px, py] = presa.manico;
            if (!e.altKey) { if (px !== 0.5) gx = aggancia([o.x + o.w * px + dx], mx); if (py !== 0.5) gy = aggancia([o.y + o.h * py + dy], my); }
            dx += gx?.d ?? 0;
            dy += gy?.d ?? 0;
            const x1 = px === 0 ? fra(o.x + dx, 0, o.x + o.w - 1) : o.x;
            const x2 = px === 1 ? fra(o.x + o.w + dx, o.x + 1, L) : o.x + o.w;
            const y1 = py === 0 ? fra(o.y + dy, 0, o.y + o.h - 1) : o.y;
            const y2 = py === 1 ? fra(o.y + o.h + dy, o.y + 1, Math.max(o.y + 1, doc.alta)) : o.y + o.h;
            Object.assign(b, { x: tondo(x1), y: tondo(y1), w: tondo(x2 - x1), h: tondo(y2 - y1) });
        }
        mostra();
        if (gx) striscia.append(Object.assign(el('span', { className: 'td-guida' }), { style: `left:${gx.t * s}px;top:0;bottom:0;width:1px` }));
        if (gy) striscia.append(Object.assign(el('span', { className: 'td-guida' }), { style: `top:${gy.t * s}px;left:0;right:0;height:1px` }));
    });
    const lascia = () => {
        if (!presa) return;
        if (presa.mosso) { indietro.push(presa.prima); avanti = []; ultima = ''; mostra(true); mostraElemento(); }
        presa = null;
    };
    ['pointerup', 'pointercancel'].forEach((k) => striscia.addEventListener(k, lascia));

    // --- Tastiera
    striscia.addEventListener('focusin', (e) => { const id = e.target.dataset?.id; if (id && id !== scelto && !presa) scegli(id, true); });
    striscia.addEventListener('keydown', (e) => {
        const b = blocco();
        if (!b) return;
        const d = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];
        if (d) {
            e.preventDefault();
            const passo = e.ctrlKey ? 0.2 : 1;
            cambia(() => { if (e.shiftKey) { b.w = fra(b.w + d[0] * passo, 1, L - b.x); b.h = fra(b.h + d[1] * passo, 1, Math.max(1, doc.alta - b.y)); b.w = tondo(b.w); b.h = tondo(b.h); } else { b.x += d[0] * passo; b.y += d[1] * passo; limita(b); } }, `tasti${b.id}`);
            striscia.querySelector('.scelto')?.focus({ preventScroll: true });
        } else if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); togli(); } else if (e.key === 'Enter') { e.preventDefault(); apri('elemento'); $('td-elemento').querySelector('textarea, input, select')?.focus(); } else if (e.key === 'Escape') scegli(null);
    });
    document.addEventListener('keydown', (e) => {
        if (!(e.ctrlKey || e.metaKey) || e.target.closest('textarea, input:not([type=checkbox], [type=color])')) return;
        const k = e.key.toLowerCase();
        if (k === 'z' && !e.shiftKey) { e.preventDefault(); torna(indietro, avanti); } else if (k === 'y' || (k === 'z' && e.shiftKey)) { e.preventDefault(); torna(avanti, indietro); }
    });

    // --- Salvataggio e prova
    const chiama = async (url, opzioni) => {
        const r = await fetch(url, { ...opzioni, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': casa.dataset.segno, ...(typeof opzioni.body === 'string' ? { 'Content-Type': 'application/json' } : {}) } });
        const esito = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error([401, 419].includes(r.status) ? 'La sessione è scaduta: accedi di nuovo in un\'altra scheda, poi riprova.' : Object.values(esito.errors ?? {})[0]?.[0] || esito.message || 'Operazione non riuscita.');
        return esito;
    };
    const COMANDI = {
        annulla: () => torna(indietro, avanti),
        ripeti: () => torna(avanti, indietro),
        salva: async () => {
            const mandato = JSON.stringify(doc);
            dici('Salvo…');
            try {
                versione = (await chiama(percorsi.salva, { method: 'PUT', body: JSON.stringify({ doc, versione }) })).versione;
                salvato = mandato;
                dici(JSON.stringify(doc) === salvato ? 'Salvata: vale per i nuovi documenti' : 'Da salvare');
            } catch (e) { dici('Non salvata', true); window.avvisa(e.message); }
        },
        prova: () => prova(0),
        steso: () => prova(1),
    };
    const prova = (steso) => { const f = $('td-prova'); f.elements.doc.value = JSON.stringify(doc); f.elements.steso.value = steso; f.submit(); };
    casa.querySelector('.gi-barra').addEventListener('click', (e) => COMANDI[e.target.dataset.c]?.());
    window.addEventListener('beforeunload', (e) => { if (JSON.stringify(doc) !== salvato) e.preventDefault(); });
    window.addEventListener('resize', () => mostra());

    mostra(); mostraElemento(); mostraModelli();
    document.fonts.ready.then(() => mostra());
})();

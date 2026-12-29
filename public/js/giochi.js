// Giochi dei minisiti. Tutto avviene nel browser: niente accesso, niente dati inviati.
// La partita in corso resta solo su questo dispositivo.
(() => {
    const el = (tag, dati = {}, ...figli) => {
        const e = document.createElement(tag);
        Object.entries(dati).forEach(([k, v]) => {
            if (v === null || v === undefined || (v === false && !['spellcheck', 'draggable'].includes(k))) return;
            if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
            else if (k in e && !k.includes('-') && k !== 'style' && k !== 'list') e[k] = v;
            else e.setAttribute(k, v);
        });
        e.append(...figli.flat().filter((f) => f !== null && f !== undefined && f !== false));
        return e;
    };
    const lettere = (t) => String(t).normalize('NFD').toUpperCase().replace(/[^A-Z]/g, '');
    const mescola = (a) => { const b = [...a]; for (let i = b.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [b[i], b[j]] = [b[j], b[i]]; } return b; };
    const orologio = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
    const quanti = (n, uno, molti) => `${n} ${n === 1 ? uno : molti}`;
    const chiaro = (c) => { const [r, g, b] = c.match(/[\da-f]{2}/gi).map((x) => parseInt(x, 16) / 255).map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)); return 1.05 / (0.2126 * r + 0.7152 * g + 0.0722 * b + 0.05) < 4.5; };
    const freccia = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };

    // --- Schemi da riempire: cruciverba, sudoku e cruciverba dei numeri hanno caselle da scrivere e controllare.
    const caselle = (g, celle, { ammesso, muovi, dopo = () => {}, tasti = null, note = false }) => {
        // celle: { giusto, fisso, input, casa }
        const libere = celle.filter((c) => !c.fisso);
        let attiva = libere[0];
        let appunti = false;
        const segna = (c, sbagliata) => { c.casa.classList.toggle('sbagliata', sbagliata); c.input.setAttribute('aria-invalid', sbagliata); };
        const salva = () => g.salva({ v: libere.map((c) => c.input.value), n: libere.map((c) => c.note ?? '') });
        const controlla = () => {
            const piene = libere.filter((c) => c.input.value);
            const errate = piene.filter((c) => c.input.value !== c.giusto);
            if (g.d.errori === 'subito') piene.forEach((c) => segna(c, c.input.value !== c.giusto));
            if (piene.length < libere.length) return;
            if (!errate.length) { libere.forEach((c) => { c.input.readOnly = true; }); g.fine(true); } else if (!g.finita) g.dici(`Lo schema è pieno, ma ${quanti(errate.length, 'casella è sbagliata', 'caselle sono sbagliate')}.`);
        };
        const scrivi = (c, v) => {
            if (c.fisso || g.finita) return false;
            if (appunti && v) {
                c.note = (c.note ?? '').includes(v) ? c.note.replace(v, '') : [...(c.note ?? ''), v].sort().join('');
                mostraNote(c);
                salva();
                return false;
            }
            c.input.value = v;
            c.casa.classList.remove('aiutata');
            if (c.note) mostraNote(c);
            segna(c, false);
            salva();
            g.parti();
            controlla();
            return true;
        };
        const mostraNote = (c) => {
            let n = c.casa.querySelector('.appunti');
            if (!n) c.casa.append(n = el('span', { className: 'appunti', 'aria-hidden': 'true' }));
            n.textContent = c.input.value ? '' : c.note ?? '';
            c.input.setAttribute('aria-description', c.note ? `Appunti: ${[...c.note].join(', ')}` : '');
        };
        celle.forEach((c) => {
            c.input.addEventListener('focus', () => { attiva = c; c.input.select?.(); });
            c.input.addEventListener('input', () => {
                const v = ammesso([...c.input.value].pop() ?? '');
                const prima = c.valore ?? '';
                if (c.fisso || g.finita) { c.input.value = prima; return; }
                if (v === null) { c.input.value = prima; return; }
                if (appunti) c.input.value = prima;
                if (scrivi(c, v) && v && !g.finita) dopo(c, 1);
                c.valore = c.input.value;
            });
            c.input.addEventListener('keydown', (e) => {
                if (freccia[e.key]) { e.preventDefault(); muovi(c, freccia[e.key])?.input.focus(); }
                if (e.key === 'Backspace' && !c.input.value) { e.preventDefault(); dopo(c, -1); }
            });
        });
        (g.storia?.v ?? []).forEach((v, i) => { if (libere[i]) { libere[i].input.value = v; libere[i].valore = v; } });
        (g.storia?.n ?? []).forEach((n, i) => { if (n && libere[i]) { libere[i].note = n; mostraNote(libere[i]); } });
        if (g.storia?.v) controlla();

        const giu = [];
        if (tasti) {
            giu.push(el('div', { className: 'tastierino', role: 'group', 'aria-label': 'Segni da scrivere' }, tasti.map((t) => el('button', { type: 'button', textContent: t, onclick: () => { if (attiva) { scrivi(attiva, t); attiva.valore = attiva.input.value; if (!g.finita) attiva.input.focus({ preventScroll: true }); } } })), el('button', { type: 'button', textContent: 'Cancella', className: 'largo', onclick: () => { if (!attiva || attiva.fisso) return; if (!attiva.input.value) { attiva.note = ''; mostraNote(attiva); } scrivi(attiva, ''); attiva.valore = ''; } }), note && el('button', { type: 'button', textContent: 'Appunti', className: 'largo', 'aria-pressed': 'false', onclick: (e) => { appunti = !appunti; e.target.setAttribute('aria-pressed', appunti); } })));
        }
        return {
            giu,
            attiva: () => attiva,
            controlla: g.d.errori === 'controlla' ? () => {
                const errate = libere.filter((c) => c.input.value && c.input.value !== c.giusto);
                errate.forEach((c) => segna(c, true));
                g.dici(errate.length ? `${quanti(errate.length, 'casella sbagliata', 'caselle sbagliate')}.` : 'Finora è tutto giusto.');
            } : null,
            aiuto: () => {
                const c = attiva && !attiva.fisso && attiva.input.value !== attiva.giusto ? attiva : libere.find((x) => x.input.value !== x.giusto);
                if (!c) return;
                const a = appunti;
                appunti = false;
                scrivi(c, c.giusto);
                appunti = a;
                c.valore = c.giusto;
                c.casa.classList.add('aiutata');
                g.dici(`Scritto ${c.giusto}.`);
            },
            soluzione: () => { libere.forEach((c) => { if (c.input.value !== c.giusto) { c.input.value = c.giusto; c.casa.classList.add('aiutata'); } segna(c, false); c.input.readOnly = true; }); },
        };
    };
    const casella = (dati, casa = {}) => { const input = el('input', { type: 'text', autocomplete: 'off', spellcheck: false, ...dati }); return { input, casa: el('div', { className: 'casella', ...casa }, input) }; };
    const dito = matchMedia('(pointer: coarse)').matches;

    const TIPI = {
        cruciverba(g) {
            const s = g.d.schema;
            const mappa = new Map();
            let verso = 0;
            s.parole.forEach((p) => [...p.p].forEach((c, i) => {
                const [x, y] = p.v ? [p.x, p.y + i] : [p.x + i, p.y];
                const k = `${x},${y}`;
                if (!mappa.has(k)) mappa.set(k, { x, y, giusto: c, parole: [] });
                mappa.get(k).parole[p.v] = p;
            }));
            const celle = [...mappa.values()].sort((a, b) => a.y - b.y || a.x - b.x);
            const nome = (p) => `${p.n} ${p.v ? 'verticale' : 'orizzontale'}: ${p.d || 'senza definizione'}`;
            celle.forEach((c) => {
                Object.assign(c, casella({ autocapitalize: 'characters', 'aria-label': `Riga ${c.y + 1}, colonna ${c.x + 1}. ${c.parole.filter(Boolean).map((p) => `${nome(p)}, lettera ${1 + (p.v ? c.y - p.y : c.x - p.x)} di ${p.p.length}`).join('. ')}` }, { style: `grid-area:${c.y + 1}/${c.x + 1}` }));
                const n = c.parole.find((p) => p && p.x === c.x && p.y === c.y)?.n;
                if (n) c.casa.append(el('span', { className: 'n', textContent: n, 'aria-hidden': 'true' }));
                c.input.addEventListener('pointerdown', () => { if (document.activeElement === c.input && c.parole[0] && c.parole[1]) { verso = 1 - verso; mostra(c); } });
                c.input.addEventListener('focus', () => mostra(c));
            });
            const lungo = (p, i) => mappa.get(p.v ? `${p.x},${p.y + i}` : `${p.x + i},${p.y}`);
            const adesso = el('p', { className: 'adesso' });
            const mostra = (c) => {
                if (!c.parole[verso]) verso = 1 - verso;
                const p = c.parole[verso];
                celle.forEach((x) => x.casa.classList.toggle('scelta', x.parole[p.v] === p));
                adesso.textContent = `${nome(p)} (${p.p.length})`;
                elenchi.querySelectorAll('button').forEach((b) => b.setAttribute('aria-current', b.dataset.k === `${p.n}-${p.v}`));
            };
            const elenchi = el('div', { className: 'definizioni' }, [0, 1].map((v) => { const p = s.parole.filter((x) => x.v === v).sort((a, b) => a.n - b.n); return p.length ? el('div', {}, el('h3', { textContent: v ? 'Verticali' : 'Orizzontali' }), el('ul', {}, p.map((x) => el('li', {}, el('button', { type: 'button', 'data-k': `${x.n}-${x.v}`, onclick: () => { verso = v; lungo(x, 0).input.focus(); mostra(lungo(x, 0)); } }, el('b', { textContent: `${x.n}. ` }), `${x.d || '...'} (${x.p.length})`))))) : null; }));
            const r = caselle(g, celle, {
                ammesso: (c) => (c === '' || c === ' ' ? '' : lettere(c)[0] ?? null),
                muovi: (c, [dx, dy]) => { if (dx && c.parole[0]) verso = 0; if (dy && c.parole[1]) verso = 1; for (let i = 1; i < 23; i++) { const n = mappa.get(`${c.x + dx * i},${c.y + dy * i}`); if (n) return n; } return null; },
                dopo: (c, passo) => { const p = c.parole[verso]; const n = lungo(p, (p.v ? c.y - p.y : c.x - p.x) + passo); if (!n) return; n.input.focus(); if (passo < 0 && !g.finita) { n.input.value = ''; n.input.dispatchEvent(new Event('input')); } },
            });
            g.area.append(el('div', { className: 'accanto-gioco' }, el('div', {}, el('div', { className: 'scorri' }, el('div', { className: 'schema croce', role: 'group', 'aria-label': 'Schema', style: `--n:${s.l}` }, celle.map((c) => c.casa))), adesso), elenchi));
            return r;
        },

        sudoku(g) {
            const s = g.d.schema;
            const n = s.g.length === 36 ? 6 : 9;
            const alto = n / 3;
            const segni = [...(s.c ?? '123456789')].slice(0, n);
            const celle = [...s.s].map((v, i) => {
                const [x, y] = [i % n, Math.floor(i / n)];
                const fisso = s.g[i] !== '.';
                const giusto = segni[v - 1];
                const c = { x, y, giusto, fisso, ...casella({ inputMode: dito ? 'none' : 'text', readOnly: fisso, 'aria-label': `Riga ${y + 1}, colonna ${x + 1}${fisso ? ', già scritta' : ''}`, value: fisso ? giusto : '' }, { className: `casella${fisso ? ' fissa' : ''}${x % 3 === 2 && x < n - 1 ? ' dx' : ''}${y % alto === alto - 1 && y < n - 1 ? ' giu' : ''}` }) };
                c.input.addEventListener('focus', () => celle.forEach((o) => o.casa.classList.toggle('scelta', o !== c && (o.x === x || o.y === y || (Math.floor(o.x / 3) === Math.floor(x / 3) && Math.floor(o.y / alto) === Math.floor(y / alto))))));
                return c;
            });
            const r = caselle(g, celle, {
                ammesso: (c) => (c === '' || c === ' ' || c === '0' ? '' : segni.includes(c.toUpperCase()) ? c.toUpperCase() : null),
                muovi: (c, [dx, dy]) => celle[(c.y + dy + n) % n * n + (c.x + dx + n) % n], tasti: segni, note: true,
            });
            g.area.append(el('div', { className: 'schema sudoku', role: 'group', 'aria-label': 'Schema', style: `--n:${n}` }, celle.map((c) => c.casa)), ...r.giu);
            return r;
        },

        crucinumero(g) {
            const s = g.d.schema;
            const segno = { '+': '+', '-': '−', x: '×', ':': ':' };
            const parla = { '+': 'più', '-': 'meno', x: 'per', ':': 'diviso' };
            const celle = s.n.map((v, i) => {
                const [x, y] = [i % 3, Math.floor(i / 3)];
                const fisso = s.g.includes(i);
                return { x, y, giusto: String(v), fisso, ...casella({ inputMode: dito ? 'none' : 'numeric', readOnly: fisso, value: fisso ? String(v) : '', 'aria-label': `Riga ${y + 1}, colonna ${x + 1}${fisso ? ', già scritto' : ''}` }, { className: `casella${fisso ? ' fissa' : ''}`, style: `grid-area:${y * 2 + 1}/${x * 2 + 1}` }) };
            });
            const posa = (t, r, c, forte = false) => el('span', { className: forte ? 'totale' : 'op', textContent: t, 'aria-hidden': 'true', style: `grid-area:${r}/${c}` });
            const frase = (o, tot) => `primo ${parla[o[0]]} secondo ${parla[o[1]]} terzo fa ${tot}`;
            const r = caselle(g, celle, { ammesso: (c) => (c === '' || c === ' ' ? '' : /[1-9]/.test(c) ? c : null), muovi: (c, [dx, dy]) => celle[(c.y + dy + 3) % 3 * 3 + (c.x + dx + 3) % 3], tasti: [...'123456789'] });
            g.area.append(
                el('div', { className: 'schema conti', role: 'group', 'aria-label': 'Schema' }, celle.map((c) => c.casa), [0, 1, 2].flatMap((k) => [posa(segno[s.o[k][0]], k * 2 + 1, 2), posa(segno[s.o[k][1]], k * 2 + 1, 4), posa('=', k * 2 + 1, 6), posa(s.r[k], k * 2 + 1, 7, true), posa(segno[s.v[k][0]], 2, k * 2 + 1), posa(segno[s.v[k][1]], 4, k * 2 + 1), posa('=', 6, k * 2 + 1), posa(s.c[k], 7, k * 2 + 1, true)])),
                el('ul', { className: 'visually-hidden' }, [0, 1, 2].flatMap((k) => [el('li', { textContent: `Riga ${k + 1}: ${frase(s.o[k], s.r[k])}` }), el('li', { textContent: `Colonna ${k + 1}: ${frase(s.v[k], s.c[k])}` })])), ...r.giu);
            return r;
        },

        parole(g) {
            const s = g.d.schema;
            const n = s.g.length;
            const spiega = Object.fromEntries((g.d.righe ?? []).map((r) => [lettere(r.p), r.d]));
            const trovate = new Set(g.storia?.t ?? []);
            let inizio = null;
            let trascina = false;
            const tasto = (x, y) => tutte[y * n + x];
            const tutte = s.g.flatMap((riga, y) => [...riga].map((c, x) => el('button', { type: 'button', textContent: c, tabIndex: x || y ? -1 : 0, 'data-x': x, 'data-y': y, 'aria-label': `${c}, riga ${y + 1}, colonna ${x + 1}` })));
            const dove = (b) => [Number(b.dataset.x), Number(b.dataset.y)];
            const fra = (a, b) => {
                const [x1, y1] = dove(a);
                const [x2, y2] = dove(b);
                const [dx, dy] = [x2 - x1, y2 - y1];
                if (dx && dy && Math.abs(dx) !== Math.abs(dy)) return null;
                return Array.from({ length: Math.max(Math.abs(dx), Math.abs(dy)) + 1 }, (_, k) => tasto(x1 + Math.sign(dx) * k, y1 + Math.sign(dy) * k));
            };
            const voce = (p) => (g.d.elenco === 'parole' || trovate.has(p) || (g.d.elenco === 'definizioni' && !spiega[p]) ? p : g.d.elenco === 'definizioni' ? `${spiega[p]} (${p.length})` : `Parola di ${p.length} lettere`);
            const elenco = el('ul', { className: 'da-trovare', 'aria-label': 'Parole da trovare' });
            const mostra = () => {
                elenco.replaceChildren(...s.parole.map((p) => el('li', { className: trovate.has(p) ? 'fatta' : '' }, voce(p), trovate.has(p) && el('span', { className: 'visually-hidden', textContent: ', trovata' }))));
                s.parole.forEach((p, i) => { if (trovate.has(p)) fra(tasto(s.posti[i][0], s.posti[i][1]), tasto(s.posti[i][2], s.posti[i][3])).forEach((b) => b.classList.add('presa')); });
            };
            const evidenzia = (lista) => tutte.forEach((b) => b.classList.toggle('scelta', Boolean(lista?.includes(b))));
            const prova = (a, b) => {
                inizio = null;
                evidenzia(null);
                const via = fra(a, b);
                if (!via || via.length < 2 || g.finita) return;
                g.parti();
                const t = via.map((x) => x.textContent).join('');
                const p = s.parole.find((x) => x === t || x === [...t].reverse().join(''));
                if (!p) { g.dici(`${t} non è fra le parole da trovare.`); return; }
                if (trovate.has(p)) { g.dici(`${p} è già trovata.`); return; }
                trovate.add(p);
                mostra();
                g.salva({ t: [...trovate] });
                if (trovate.size === s.parole.length) g.fine(true); else g.dici(`Trovata: ${p}. Ne ${s.parole.length - trovate.size === 1 ? 'manca 1' : `mancano ${s.parole.length - trovate.size}`}.`);
            };
            const premi = (b) => { if (inizio && inizio !== b) prova(inizio, b); else if (inizio === b) { inizio = null; evidenzia(null); } else { inizio = b; evidenzia([b]); g.dici(`Inizio: ${b.getAttribute('aria-label')}. Ora scegli la fine.`); } };
            const griglia = el('div', { className: 'schema lettere', role: 'group', 'aria-label': 'Griglia di lettere. Muoviti con le frecce, premi Invio sulla prima e sull\'ultima lettera.', style: `--n:${n}` }, tutte);
            const sotto = (e) => { const b = document.elementFromPoint(e.clientX, e.clientY); return b && griglia.contains(b) && b !== griglia ? b : null; };
            let partenza = null;
            griglia.addEventListener('pointerdown', (e) => { partenza = e.target.closest('button'); trascina = false; if (partenza) { partenza.releasePointerCapture?.(e.pointerId); } });
            griglia.addEventListener('pointermove', (e) => { const b = partenza && e.buttons && sotto(e); if (b && b !== partenza) trascina = true; if (trascina && b) evidenzia(fra(partenza, b)); });
            addEventListener('pointerup', (e) => { if (!griglia.isConnected || !partenza) return; const a = partenza; partenza = null; if (trascina) { const b = sotto(e); if (b) prova(a, b); else evidenzia(null); } });
            griglia.addEventListener('click', (e) => { const b = e.target.closest('button'); if (b && !(trascina && e.detail)) premi(b); trascina = false; });
            griglia.addEventListener('keydown', (e) => {
                const f = freccia[e.key];
                const b = e.target.closest('button');
                if (!f || !b) return;
                e.preventDefault();
                const [x, y] = dove(b);
                const v = tasto(Math.min(n - 1, Math.max(0, x + f[0])), Math.min(n - 1, Math.max(0, y + f[1])));
                b.tabIndex = -1; v.tabIndex = 0; v.focus();
                if (inizio) evidenzia(fra(inizio, v) ?? [inizio]);
            });
            mostra();
            g.area.append(el('div', { className: 'accanto-gioco' }, griglia, elenco));
            if (trovate.size === s.parole.length) g.fine(true);
            return {
                aiuto: () => { const i = s.parole.findIndex((p) => !trovate.has(p)); if (i < 0) return; const b = tasto(s.posti[i][0], s.posti[i][1]); inizio = b; evidenzia([b]); b.focus(); g.dici(`${voce(s.parole[i])}: comincia dalla lettera ${b.getAttribute('aria-label')}.`); },
                soluzione: () => { s.parole.forEach((p) => trovate.add(p)); mostra(); },
            };
        },

        quiz(g) {
            const profili = g.d.genere === 'profili';
            const domande = (g.d.mescola ? mescola : (x) => x)(g.d.domande.map((q) => ({ ...q, risposte: (g.d.mescola_risposte ? mescola : (x) => x)(q.risposte.filter((r) => r.t !== '')) })));
            const date = [];
            let conto = null;
            const riquadro = el('div', { className: 'domanda' });
            g.area.append(riquadro);
            const giusta = (r) => r?.v > 0;
            const chiudi = () => {
                if (profili) {
                    const voti = g.d.profili.map((p, i) => date.filter((r) => r?.v === i).length);
                    const p = g.d.profili[voti.indexOf(Math.max(...voti))];
                    const f = p.file && g.immagini[p.file];
                    riquadro.replaceChildren();
                    g.fine(true, p.nome, { titolo: 'Il tuo profilo è', extra: [f && el('img', { src: f.url, alt: f.alt, className: 'foto-gioco' }), p.testo && el('p', { textContent: p.testo })] });
                    return;
                }
                const buone = date.filter(giusta).length;
                const percento = Math.round(buone / domande.length * 100);
                const giudizio = [...g.d.giudizi].filter((x) => x.da <= percento && x.testo).sort((a, b) => b.da - a.da)[0];
                riquadro.replaceChildren();
                g.fine(true, `${buone} su ${domande.length}`, { titolo: 'Risposte giuste:', extra: [giudizio && el('p', { textContent: giudizio.testo }), g.d.quando === 'fine' && el('ol', { className: 'riepilogo' }, domande.map((q, i) => el('li', {}, el('strong', { textContent: q.testo || 'Domanda con immagine' }), el('br'), giusta(date[i]) ? `Giusto: ${date[i].t}` : `${date[i] ? `Hai risposto ${date[i].t}. ` : 'Senza risposta. '}La risposta giusta è ${q.risposte.filter(giusta).map((r) => r.t).join(' o ')}.`, q.spiega && el('span', { className: 'd-block', textContent: q.spiega }))))] });
            };
            const mostra = (i, fuoco = true) => {
                clearInterval(conto);
                if (i >= domande.length) { chiudi(); return; }
                const q = domande[i];
                const f = q.file && g.immagini[q.file];
                const titolo = el('h2', { className: 'h4', tabIndex: -1, textContent: q.testo || 'Che cosa vedi?' });
                const esito = el('div', { role: 'status' });
                const tempo = el('p', { className: 'tempo-domanda' });
                const avanti = el('button', { type: 'button', className: 'btn btn-primary', textContent: i === domande.length - 1 ? 'Vedi il risultato' : 'Avanti', onclick: () => mostra(i + 1) });
                const rispondi = (r, b) => {
                    if (date.length > i) return;
                    clearInterval(conto);
                    g.parti();
                    date[i] = r;
                    if (profili || g.d.quando === 'fine') { mostra(i + 1); return; }
                    risposte.forEach((x, k) => { x.disabled = true; if (giusta(q.risposte[k])) { x.classList.add('giusta'); x.append(el('span', { className: 'segno', textContent: 'Giusta' })); } else if (x === b) { x.classList.add('errata'); x.append(el('span', { className: 'segno', textContent: 'Sbagliata' })); } });
                    esito.replaceChildren(el('p', {}, el('strong', { textContent: giusta(r) ? 'Giusto!' : r ? 'Sbagliato.' : 'Tempo scaduto.' }), q.spiega ? ` ${q.spiega}` : ''), avanti);
                    avanti.focus();
                };
                const risposte = q.risposte.map((r) => { const b = el('button', { type: 'button', className: 'risposta', onclick: () => rispondi(r, b) }, el('span', { textContent: r.t })); return b; });
                riquadro.replaceChildren(...[el('p', { className: 'conta', textContent: `Domanda ${i + 1} di ${domande.length}` }), el('div', { className: 'avanza-quiz', 'aria-hidden': 'true' }, el('span', { style: `width:${i / domande.length * 100}%` })), titolo, f && el('img', { src: f.url, alt: f.alt, className: 'foto-gioco' }), tempo, el('div', { className: 'risposte', role: 'group', 'aria-label': 'Risposte' }, risposte), esito].filter(Boolean));
                if (fuoco) titolo.focus({ preventScroll: true });
                if (g.d.secondi && !g.senzaTempo) {
                    let resta = g.d.secondi;
                    const scrivi = () => { tempo.firstChild.textContent = `Tempo: ${orologio(resta)} `; };
                    tempo.append('', el('button', { type: 'button', className: 'togli-tempo', textContent: 'Gioca senza tempo', onclick: () => { g.senzaTempo = true; clearInterval(conto); tempo.remove(); } }));
                    scrivi();
                    conto = setInterval(() => { if (!riquadro.isConnected) { clearInterval(conto); return; } resta--; scrivi(); if (resta <= 0) rispondi(null, null); }, 1000);
                }
            };
            // Con il tempo per domanda si comincia quando lo decide chi gioca.
            if (g.d.secondi) riquadro.append(el('p', { textContent: `Hai ${g.d.secondi} secondi per ogni domanda.` }), el('button', { type: 'button', className: 'btn btn-primary', textContent: 'Comincia', onclick: () => mostra(0) }));
            else mostra(0, false);
            return { ferma: () => clearInterval(conto) };
        },

        nascosta(g) {
            const p = g.d.parola;
            const n = p.length;
            const prove = [...(g.storia?.p ?? [])];
            const NOMI = { si: 'al posto giusto', forse: 'c\'è, ma in un altro posto', no: 'non c\'è' };
            const esamina = (t) => {
                const esito = [...t].map((c, i) => (c === p[i] ? 'si' : null));
                const resto = [...p].filter((c, i) => !esito[i]);
                return esito.map((e, i) => { if (e) return e; const k = resto.indexOf(t[i]); if (k < 0) return 'no'; resto.splice(k, 1); return 'forse'; });
            };
            const griglia = el('ol', { className: 'tentativi', style: `--n:${n}` });
            const campo = el('input', { type: 'text', id: `g-parola-${g.id}`, maxLength: n, autocomplete: 'off', spellcheck: false, autocapitalize: 'characters', inputMode: dito ? 'none' : 'text', oninput: () => { campo.value = lettere(campo.value).slice(0, n); mostra(); } });
            const tastiera = el('div', { className: 'tastiera', role: 'group', 'aria-label': 'Lettere' });
            const mostra = () => {
                const stato = {};
                griglia.replaceChildren(...Array.from({ length: g.d.tentativi }, (_, r) => {
                    const t = prove[r] ?? (r === prove.length && !g.finita ? campo.value : '');
                    const e = prove[r] ? esamina(t) : null;
                    e?.forEach((v, i) => { if (v === 'si' || (v === 'forse' && stato[t[i]] !== 'si') || !stato[t[i]]) stato[t[i]] = v; });
                    return el('li', { 'aria-hidden': e ? null : 'true' }, Array.from({ length: n }, (_, i) => el('span', { className: `lettera ${e?.[i] ?? ''}` }, el('span', { textContent: t[i] ?? '' }), e && el('span', { className: 'visually-hidden', textContent: ` ${NOMI[e[i]]}, ` }))));
                }));
                tastiera.replaceChildren(...['QWERTYUIOP', 'ASDFGHJKL', 'ZXCVBNM'].map((riga, k) => el('div', {}, k === 2 && el('button', { type: 'button', className: 'largo', textContent: 'Prova', onclick: prova }), [...riga].map((c) => el('button', { type: 'button', className: stato[c] ?? '', 'aria-label': stato[c] ? `${c}, ${NOMI[stato[c]]}` : c, textContent: c, onclick: () => { if (campo.value.length < n && !g.finita) { campo.value += c; mostra(); } } })), k === 2 && el('button', { type: 'button', className: 'largo', textContent: 'Canc', 'aria-label': 'Cancella l\'ultima lettera', onclick: () => { campo.value = campo.value.slice(0, -1); mostra(); } }))));
            };
            const esci = () => {
                const vinto = prove.at(-1) === p;
                if (!vinto && prove.length < g.d.tentativi) return;
                campo.disabled = true;
                g.fine(vinto, vinto ? quanti(prove.length, 'tentativo', 'tentativi') : `La parola era ${p}`, { titolo: vinto ? 'Indovinata!' : 'Tentativi finiti.' });
            };
            function prova() {
                if (g.finita) return;
                if (campo.value.length < n) { g.dici(`Servono ${n} lettere.`); return; }
                g.parti();
                const t = campo.value;
                prove.push(t);
                campo.value = '';
                g.salva({ p: prove });
                mostra();
                g.dici([...t].map((c, i) => `${c} ${NOMI[esamina(t)[i]]}`).join(', '), true);
                esci();
                mostra();
            }
            g.area.append(...[g.d.indizio && el('p', {}, el('strong', { textContent: 'Indizio: ' }), g.d.indizio), griglia, el('form', { className: 'scrivi-parola', onsubmit: (e) => { e.preventDefault(); prova(); } }, el('label', { htmlFor: campo.id, textContent: `La tua parola, ${n} lettere` }), el('div', {}, campo, el('button', { className: 'btn btn-primary', textContent: 'Prova' }))), tastiera, el('ul', { className: 'legenda' }, Object.entries(NOMI).map(([k, v]) => el('li', {}, el('span', { className: `lettera ${k}`, 'aria-hidden': 'true' }, 'A'), v)))].filter(Boolean));
            mostra();
            if (prove.length) { esci(); mostra(); }
            let aiutate = 0;
            return {
                aiuto: () => { if (aiutate < n - 1) { g.dici(`La lettera numero ${aiutate + 1} è ${p[aiutate]}.`); aiutate++; } else g.dici('Ti resta solo l\'ultima lettera.'); },
                soluzione: () => { campo.disabled = true; g.dici(`La parola era ${p}.`); },
            };
        },

        coppie(g) {
            const facce = [];
            g.d.righe.forEach((r) => {
                const foto = r.file ? { file: r.file } : null;
                const p = r.p ? { t: r.p } : null;
                const prima = foto ?? p;
                if (prima) facce.push([prima, (foto ? p : null) ?? (r.d ? { t: r.d } : null) ?? prima]);
            });
            const dentro = (f) => (f.file ? el('img', { src: g.immagini[f.file]?.url, alt: g.immagini[f.file]?.alt || 'Immagine senza descrizione' }) : el('span', { textContent: f.t }));
            const collega = g.d.modo === 'collega';
            const carte = facce.flatMap((c, k) => c.map((f, lato) => ({ k, lato, f })));
            let aperte = [];
            let mosse = 0;
            let prese = 0;
            const fatto = (a, b) => {
                prese++;
                [a, b].forEach((c) => { c.b.classList.remove('scelta'); c.b.classList.add('presa'); c.b.setAttribute('aria-disabled', 'true'); c.b.append(el('span', { className: 'numero-coppia' }, el('span', { className: 'visually-hidden', textContent: 'Coppia ' }), String(prese))); });
                g.dici(`Coppia ${prese} trovata.`);
                if (prese === facce.length) g.fine(true, collega ? quanti(mosse - facce.length, 'errore', 'errori') : quanti(mosse, 'mossa', 'mosse'));
            };
            const copri = (c) => { c.b.replaceChildren(el('span', { 'aria-hidden': 'true', className: 'dorso', textContent: '?' })); c.b.setAttribute('aria-label', `Carta ${c.n}, coperta`); c.b.classList.remove('scelta'); };
            const scopri = (c) => { c.b.replaceChildren(dentro(c.f)); c.b.removeAttribute('aria-label'); c.b.classList.add('scelta'); };
            const premi = (c) => {
                if (c.b.getAttribute('aria-disabled') === 'true' || g.finita) return;
                g.parti();
                if (collega) {
                    const [a] = aperte;
                    if (!a || a.lato === c.lato) { a?.b.classList.remove('scelta'); a?.b.setAttribute('aria-pressed', 'false'); aperte = a === c ? [] : [c]; if (a !== c) { c.b.classList.add('scelta'); c.b.setAttribute('aria-pressed', 'true'); } return; }
                    mosse++;
                    aperte = [];
                    a.b.classList.remove('scelta');
                    a.b.setAttribute('aria-pressed', 'false');
                    if (a.k === c.k) fatto(a, c); else g.dici('Non vanno insieme. Riprova.');
                    return;
                }
                if (aperte.includes(c)) return;
                // Due carte diverse restano scoperte finché non se ne gira un'altra: ciascuno guarda quanto vuole.
                if (aperte.length === 2) { aperte.forEach(copri); aperte = []; }
                scopri(c);
                aperte.push(c);
                if (aperte.length === 2) {
                    mosse++;
                    if (aperte[0].k === aperte[1].k) { fatto(...aperte); aperte = []; } else g.dici('Diverse: gira un\'altra carta.');
                }
            };
            carte.forEach((c) => { c.b = el('button', { type: 'button', className: 'carta-gioco', onclick: () => premi(c) }); });
            if (collega) {
                carte.forEach((c) => { c.b.append(dentro(c.f)); c.b.setAttribute('aria-pressed', 'false'); });
                g.area.append(el('div', { className: 'collega' }, [0, 1].map((l) => el('div', { role: 'group', 'aria-label': l ? 'Seconda colonna' : 'Prima colonna' }, mescola(carte.filter((c) => c.lato === l)).map((c) => c.b)))));
            } else {
                const mazzo = mescola(carte);
                mazzo.forEach((c, i) => { c.n = i + 1; copri(c); });
                g.area.append(el('div', { className: 'mazzo' }, mazzo.map((c) => c.b)));
            }
            return {
                aiuto: () => { const c = carte.find((x) => !x.lato && !x.b.classList.contains('presa')); if (!c) return; if (!collega) aperte.forEach(copri); else aperte.forEach((x) => { x.b.classList.remove('scelta'); x.b.setAttribute('aria-pressed', 'false'); }); aperte = []; const altra = carte.find((x) => x.k === c.k && x.lato); if (!collega) { scopri(c); scopri(altra); } mosse++; fatto(c, altra); },
                soluzione: () => carte.filter((c) => !c.lato && !c.b.classList.contains('presa')).forEach((c) => { const altra = carte.find((x) => x.k === c.k && x.lato); if (!collega) { scopri(c); scopri(altra); } prese++; [c, altra].forEach((x) => { x.b.classList.add('presa'); x.b.append(el('span', { className: 'numero-coppia', textContent: prese })); }); }),
            };
        },

        differenze(g) {
            const punti = g.d.punti;
            const trovati = new Set(g.storia?.t ?? []);
            let errori = g.storia?.e ?? 0;
            const conta = el('p', { className: 'conta' });
            const [a, b] = [g.d.file, g.d.file2].map((f, i) => {
                const mirino = el('span', { className: 'mirino', 'aria-hidden': 'true' });
                const quadro = el('div', { className: 'quadro', tabIndex: 0, role: 'group', 'aria-label': `${i ? 'Seconda' : 'Prima'} immagine. Sposta il mirino con le frecce e premi Invio dove vedi una differenza.` }, el('img', { src: g.immagini[f]?.url, alt: g.immagini[f]?.alt || `${i ? 'Seconda' : 'Prima'} immagine`, draggable: false }), mirino);
                const m = { x: 50, y: 50 };
                quadro.addEventListener('click', (e) => { if (e.detail) { const r = quadro.getBoundingClientRect(); prova((e.clientX - r.left) / r.width * 100, (e.clientY - r.top) / r.height * 100, quadro); } });
                quadro.addEventListener('keydown', (e) => {
                    const f2 = freccia[e.key];
                    if (f2) { e.preventDefault(); const k = e.shiftKey ? 8 : 2; m.x = Math.min(100, Math.max(0, m.x + f2[0] * k)); m.y = Math.min(100, Math.max(0, m.y + f2[1] * k)); mirino.style.cssText = `left:${m.x}%;top:${m.y}%`; }
                    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); prova(m.x, m.y, quadro); }
                });
                return quadro;
            });
            const cerchia = (i, classe = '') => [a, b].forEach((q) => q.append(el('span', { className: `cerchio ${classe}`, 'aria-hidden': 'true', style: `left:${punti[i].x}%;top:${punti[i].y}%;width:${punti[i].r * 2}%` })));
            const mostra = () => { conta.textContent = `Trovate ${trovati.size} su ${punti.length}${g.d.errori ? `. Errori ${errori} su ${g.d.errori}` : ''}`; };
            const prova = (x, y, q) => {
                if (g.finita) return;
                g.parti();
                const forma = q.clientHeight / q.clientWidth;
                const i = punti.findIndex((p, k) => !trovati.has(k) && Math.hypot(p.x - x, (p.y - y) * forma) <= p.r);
                if (i >= 0) { trovati.add(i); cerchia(i); g.dici(`Trovata! Sono ${trovati.size} su ${punti.length}.`); } else if (punti.some((p) => Math.hypot(p.x - x, (p.y - y) * forma) <= p.r)) { return; } else { errori++; g.dici('Qui le immagini sono uguali.'); }
                g.salva({ t: [...trovati], e: errori });
                mostra();
                if (trovati.size === punti.length) g.fine(true, quanti(errori, 'errore', 'errori')); else if (g.d.errori && errori >= g.d.errori) g.fine(false, `${trovati.size} su ${punti.length}`, { titolo: 'Errori finiti.' });
            };
            g.area.append(el('div', { className: 'due-immagini' }, a, b), conta);
            trovati.forEach((i) => cerchia(i));
            mostra();
            if (trovati.size === punti.length) g.fine(true, quanti(errori, 'errore', 'errori'));
            return {
                aiuto: () => { const i = punti.findIndex((p, k) => !trovati.has(k)); if (i < 0) return; trovati.add(i); cerchia(i, 'aiutata'); mostra(); g.salva({ t: [...trovati], e: errori }); g.dici('Ne ho segnata una.'); if (trovati.size === punti.length) g.fine(true, quanti(errori, 'errore', 'errori')); },
                soluzione: () => punti.forEach((p, i) => { if (!trovati.has(i)) cerchia(i, 'aiutata'); }),
            };
        },

        alveare(g) {
            const s = g.d.schema;
            const trovate = new Set(g.storia?.t ?? []);
            const campo = el('input', { type: 'text', id: `g-alveare-${g.id}`, autocomplete: 'off', spellcheck: false, autocapitalize: 'characters', maxLength: 24, inputMode: dito ? 'none' : 'text', oninput: () => { campo.value = lettere(campo.value); } });
            const fila = el('div', { className: 'favo', role: 'group', 'aria-label': 'Lettere' });
            const elenco = el('ul', { className: 'parole-trovate', 'aria-label': 'Parole trovate' });
            const conta = el('p', { className: 'conta' });
            const barra = el('span');
            let altre = [...s.l];
            const mostraFavo = () => fila.replaceChildren(...[altre[0], altre[1], altre[2], s.c, altre[3], altre[4], altre[5]].map((c, i) => el('button', { type: 'button', textContent: c, className: `cella c${i}${i === 3 ? ' centro' : ''}`, 'aria-label': i === 3 ? `${c}, al centro` : c, onclick: () => { campo.value += c; } })));
            const mostra = () => { conta.textContent = `Hai trovato ${quanti(trovate.size, 'parola', 'parole')} su ${s.parole.length}`; barra.style.width = `${trovate.size / s.parole.length * 100}%`; elenco.replaceChildren(...[...trovate].sort().map((p) => el('li', { textContent: p }))); };
            const invia = () => {
                const t = lettere(campo.value);
                if (!t || g.finita) return;
                g.parti();
                campo.value = '';
                const no = t.length < g.d.minime ? `Servono almeno ${g.d.minime} lettere.` : [...t].some((c) => c !== s.c && !s.l.includes(c)) ? 'C\'è una lettera che non fa parte del gioco.' : !t.includes(s.c) ? `Manca la lettera al centro, ${s.c}.` : trovate.has(t) ? `${t} è già trovata.` : !s.parole.includes(t) ? `${t} non è nell'elenco.` : null;
                if (no) { g.dici(no); return; }
                trovate.add(t);
                g.salva({ t: [...trovate] });
                mostra();
                if (trovate.size === s.parole.length) g.fine(true); else g.dici(`${t}: giusta!`);
            };
            const b = (textContent, onclick) => el('button', { type: 'button', className: 'btn btn-outline-primary btn-sm', textContent, onclick });
            g.area.append(el('div', { className: 'accanto-gioco' }, el('div', {}, el('form', { className: 'scrivi-parola', onsubmit: (e) => { e.preventDefault(); invia(); } }, el('label', { htmlFor: campo.id, textContent: 'La tua parola' }), el('div', {}, campo, el('button', { className: 'btn btn-primary', textContent: 'Invia' }))), fila, el('div', { className: 'comandi-gioco' }, b('Cancella', () => { campo.value = campo.value.slice(0, -1); }), b('Mescola', () => { altre = mescola(altre); mostraFavo(); }))), el('div', {}, conta, el('div', { className: 'avanza-quiz', 'aria-hidden': 'true' }, barra), elenco)));
            mostraFavo();
            mostra();
            if (trovate.size === s.parole.length) g.fine(true);
            return {
                aiuto: () => { const p = s.parole.find((x) => !trovate.has(x)); if (p) g.dici(`Cerca una parola di ${p.length} lettere che comincia con ${p.slice(0, 2)}.`); },
                soluzione: () => { s.parole.forEach((p) => trovate.add(p)); mostra(); },
            };
        },
    };

    // --- Cornice comune: tempo, aiuti, soluzione, risultato
    window.apriGioco = (casa, gioco, { prova = false } = {}) => {
        const d = gioco.dati;
        const chiave = `gioco:${location.host}:${gioco.id}`;
        const leggi = () => { try { return prova ? null : JSON.parse(localStorage.getItem(chiave)); } catch { return null; } };
        const tieni = (v) => { if (prova) return; try { if (v) localStorage.setItem(chiave, JSON.stringify(v)); else localStorage.removeItem(chiave); } catch { /* navigazione privata: si gioca lo stesso */ } };
        casa.gioco?.();
        const avvia = (nuovo) => {
            if (nuovo) tieni(null);
            const memoria = leggi() ?? {};
            const dato = d.colore || getComputedStyle(casa).getPropertyValue('--mini').trim();
            const colore = /^#[\da-f]{6}$/i.test(dato) ? dato : '#0066cc';
            casa.style.setProperty('--gioco', colore);
            casa.style.setProperty('--gioco-testo', chiaro(colore) ? '#000' : '#fff');
            const area = el('div', { className: `area-gioco area-${gioco.tipo}` });
            const voce = el('p', { className: 'voce-gioco', role: 'status' });
            const muta = el('p', { className: 'visually-hidden', role: 'status' });
            const esito = el('div', { className: 'esito-gioco', hidden: true, tabIndex: -1 });
            const tempo = el('span', { className: 'tempo' });
            let secondi = memoria.s ?? 0;
            let giro = null;
            const mostraTempo = () => { tempo.textContent = d.limite && !g.senzaTempo ? `Restano ${orologio(Math.max(0, d.limite - secondi))}` : orologio(secondi); };
            const ferma = () => { clearInterval(giro); giro = null; motore?.ferma?.(); };
            const g = {
                id: Math.random().toString(36).slice(2, 7), d, area, immagini: gioco.immagini ?? {}, storia: memoria.g ?? null, finita: false, senzaTempo: Boolean(memoria.senza),
                salva: (x) => { memoria.g = x; memoria.s = secondi; tieni(memoria); },
                dici: (t, soloVoce = false) => { (soloVoce ? muta : voce).textContent = ''; (soloVoce ? muta : voce).textContent = t; },
                parti: () => {
                    if (giro || g.finita || !(d.cronometro || d.limite)) return;
                    giro = setInterval(() => {
                        if (!area.isConnected) { clearInterval(giro); return; }
                        if (document.hidden) return;
                        secondi++;
                        mostraTempo();
                        if (d.limite && !g.senzaTempo && secondi >= d.limite) g.fine(false, '', { titolo: 'Tempo scaduto.' });
                    }, 1000);
                },
                fine: (vinto, risultato = '', { titolo = null, extra = [], mostrata = false } = {}) => {
                    if (g.finita) return;
                    g.finita = true;
                    ferma();
                    memoria.s = secondi;
                    if (memoria.g) tieni(memoria);
                    voce.textContent = '';
                    // L'elenco dei comandi si riduce: a partita finita aiuti e controlli non servono.
                    comandi.replaceChildren(...[!vinto && d.soluzione && motore?.soluzione && pulsante('Mostra la soluzione', (e) => { motore.soluzione(); e.target.remove(); })].filter(Boolean));
                    const conTempo = d.cronometro && vinto && secondi ? `Tempo: ${orologio(secondi)}` : '';
                    const testo = [gioco.titolo, titolo ? `${titolo} ${risultato}` : vinto ? `Finito! ${risultato}` : risultato, conTempo].filter(Boolean).join('. ').replace(/([.!?])\./g, '$1');
                    const condividi = d.condividi && !mostrata && pulsante('Condividi il risultato', async () => {
                        const dati = { title: gioco.titolo, text: testo, url: gioco.url ?? location.href };
                        try { if (navigator.share) await navigator.share(dati); else { await navigator.clipboard.writeText(`${testo} ${dati.url}`); copiato.textContent = 'Copiato: incollalo dove vuoi.'; } } catch (e) { if (e.name !== 'AbortError') copiato.textContent = 'Non riesco a condividere da questo dispositivo.'; }
                    });
                    const copiato = el('p', { role: 'status', className: 'mb-0' });
                    esito.replaceChildren(...[el('h2', { className: 'h4', textContent: titolo ?? (vinto ? 'Finito!' : 'Partita finita.') }), risultato && el('p', { className: 'risultato', textContent: risultato }), conTempo && el('p', { textContent: conTempo }), ...extra, vinto && d.finale && el('p', { textContent: d.finale }), el('div', { className: 'comandi-gioco' }, condividi, pulsante('Gioca ancora', () => avvia(true), 'btn-primary')), copiato].filter(Boolean));
                    esito.hidden = false;
                    if (!prova && !carica) esito.focus({ preventScroll: true });
                    if (!prova && !carica) esito.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
                },
            };
            const pulsante = (textContent, onclick, classe = 'btn-outline-primary') => el('button', { type: 'button', className: `btn ${classe} btn-sm`, textContent, onclick });
            const comandi = el('div', { className: 'comandi-gioco' });
            const orario = el('div', { className: 'orario-gioco', hidden: !(d.cronometro || d.limite) }, tempo, d.limite > 0 && !g.senzaTempo && el('button', { type: 'button', className: 'togli-tempo', textContent: 'Gioca senza tempo', onclick: (e) => { g.senzaTempo = memoria.senza = true; e.target.remove(); if (!d.cronometro) orario.hidden = true; mostraTempo(); } }));
            mostraTempo();
            casa.replaceChildren(orario, area, voce, muta, comandi, esito);
            let carica = true;
            let motore = null;
            motore = TIPI[gioco.tipo](g);
            carica = false;
            if (!g.finita) comandi.replaceChildren(...[motore.controlla && pulsante('Controlla', motore.controlla), d.aiuti && motore.aiuto && pulsante('Aiuto', () => { g.parti(); motore.aiuto(); }), d.soluzione && motore.soluzione && pulsante('Mostra la soluzione', () => { if (g.finita) return; motore.soluzione(); g.fine(false, '', { titolo: 'Ecco la soluzione.', mostrata: true }); comandi.replaceChildren(); }), gioco.tipo !== 'quiz' && pulsante('Ricomincia', () => avvia(true))].filter(Boolean));
            if (Object.keys(memoria).length && !g.finita) g.parti();
            casa.gioco = ferma;
            // Chi ricomincia da tastiera riparte dal gioco, non dall'inizio della pagina.
            if (nuovo && !prova) { casa.tabIndex = -1; casa.focus({ preventScroll: true }); }
        };
        avvia(false);
    };

    document.querySelectorAll('.gioco[data-gioco]').forEach((casa) => window.apriGioco(casa, JSON.parse(casa.querySelector('script').textContent)));
})();

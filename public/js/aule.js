// Modulo aule: disegno dei piani, scelta della mappa catastale e disposizione delle classi.
(() => {
    const NS = 'http://www.w3.org/2000/svg';
    const crea = (nome, attributi = {}, figli = []) => {
        const e = document.createElementNS(NS, nome);
        Object.entries(attributi).forEach(([k, v]) => v !== null && v !== undefined && e.setAttribute(k, v));
        e.append(...figli);
        return e;
    };
    const tondo = (v) => Math.round(v * 100) / 100;
    const metri = (v) => v.toLocaleString('it-IT', { maximumFractionDigits: 2 });
    const intestazioni = () => ({ 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('[data-token]').dataset.token });
    const manda = async (url, metodo, dati) => {
        const r = await fetch(url, { method: metodo, headers: intestazioni(), body: JSON.stringify(dati) }).catch(() => null);
        const j = await r?.json().catch(() => null);
        if (!r?.ok) throw new Error(j?.errors ? Object.values(j.errors).flat().join(' ') : r?.status === 419 ? 'La sessione è scaduta: apri il registro in un\'altra scheda, accedi e riprova.' : j?.message || 'Il server non risponde. Riprova.');
        return j;
    };

    // --- Misure
    const area = (p) => Math.abs(p.reduce((s, [x, y], i) => { const [a, b] = p[(i + 1) % p.length]; return s + x * b - a * y; }, 0)) / 2;
    const riquadro = (p) => { const x = p.map((q) => q[0]); const y = p.map((q) => q[1]); return { x: Math.min(...x), y: Math.min(...y), w: Math.max(...x) - Math.min(...x), h: Math.max(...y) - Math.min(...y) }; };
    const rettangolo = (p) => p.length === 4 && p.every(([x, y], i) => { const [a, b] = p[(i + 1) % 4]; return Math.abs(x - a) < 0.005 || Math.abs(y - b) < 0.005; });
    // Punto in cui scrivere il nome: il centro oppure, se cade fuori (forme a L o a U), il mezzo del tratto interno più lungo.
    const centro = (p) => {
        const d = p.reduce((s, [x, y], i) => { const [a, b] = p[(i + 1) % p.length]; return s + x * b - a * y; }, 0);
        const r = riquadro(p);
        if (Math.abs(d) < 1e-6) return [r.x + r.w / 2, r.y + r.h / 2];
        const c = p.reduce((s, [x, y], i) => { const [a, b] = p[(i + 1) % p.length]; const k = x * b - a * y; return [s[0] + (x + a) * k, s[1] + (y + b) * k]; }, [0, 0]).map((v) => v / (3 * d));
        const tagli = p.flatMap(([x, y], i) => { const [a, b] = p[(i + 1) % p.length]; return (y > c[1]) !== (b > c[1]) ? [x + (c[1] - y) * (a - x) / (b - y)] : []; }).sort((m, n) => m - n);
        const tratti = tagli.flatMap((v, i) => (i % 2 ? [] : [[v, tagli[i + 1]]]));
        if (!tratti.length || tratti.some(([a, b]) => c[0] >= a && c[0] <= b)) return c;
        const [a, b] = tratti.sort((m, n) => n[1] - n[0] - m[1] + m[0])[0];
        return [(a + b) / 2, c[1]];
    };
    // Parete curva: punti di un arco fra a e b che sporge della misura indicata, verso l'esterno se è positiva.
    const arco = (a, b, freccia) => {
        const l = Math.hypot(b[0] - a[0], b[1] - a[1]);
        const f = Math.max(-l / 2, Math.min(l / 2, freccia));
        if (!l || Math.abs(f) < 0.02) return [];
        const [ux, uy] = [(b[0] - a[0]) / l, (b[1] - a[1]) / l];
        const raggio = (l * l / 4 + f * f) / (2 * Math.abs(f));
        const mezzo = Math.asin(Math.min(1, l / 2 / raggio));
        const n = Math.max(4, Math.min(24, Math.round(2 * raggio * mezzo / 0.8)));
        return Array.from({ length: n - 1 }, (_, i) => {
            const t = -mezzo + 2 * mezzo * (i + 1) / n;
            const [lungo, fuori] = [raggio * Math.sin(t) + l / 2, (raggio * Math.cos(t) - raggio * Math.cos(mezzo)) * Math.sign(f)];
            return [tondo(a[0] + ux * lungo + uy * fuori), tondo(a[1] + uy * lungo - ux * fuori)];
        });
    };
    const suLato = (q, p) => {
        let meglio = null;
        p.forEach((a, i) => {
            const b = p[(i + 1) % p.length];
            const l = (b[0] - a[0]) ** 2 + (b[1] - a[1]) ** 2;
            const t = l ? Math.max(0, Math.min(1, ((q[0] - a[0]) * (b[0] - a[0]) + (q[1] - a[1]) * (b[1] - a[1])) / l)) : 0;
            const v = [a[0] + t * (b[0] - a[0]), a[1] + t * (b[1] - a[1])];
            const d = Math.hypot(q[0] - v[0], q[1] - v[1]);
            if (!meglio || d < meglio.d) meglio = { d, x: v[0], y: v[1], a, b };
        });
        return meglio;
    };

    // --- Editor di un piano
    const editor = document.querySelector('[data-disegno]');
    if (editor) {
        const dati = JSON.parse(document.getElementById('dati-piano').textContent);
        const svg = editor.querySelector('svg');
        const $ = (s) => editor.querySelector(s);
        const pannello = $('[data-pannello]');
        const avviso = $('[data-avviso]');
        let conta = 0;
        const conChiave = (s) => ({ ...s, k: ++conta });
        let spazi = dati.spazi.map(conChiave);
        let mappa = dati.mappa;
        let aule = dati.aule;
        let versione = dati.versione;
        let strumento = 'scegli';
        let scelto = null;
        let vertice = null; // angolo scelto, o lato che parte da quell'angolo
        let bozza = null;
        let vista = { x: -5, y: -5, w: 60, h: 40 };
        let salvato = '';
        const foto = () => JSON.stringify({ spazi, mappa: mappa && [mappa.x, mappa.y, mappa.gradi] });
        let storia = [foto()];
        let passo = 0;
        const conta0 = () => { salvato = foto(); };
        conta0();

        const di = (testo) => { avviso.textContent = testo; };
        const quale = () => spazi.find((s) => s.k === scelto);
        const griglia = () => Number($('[data-passo]').value);
        const pixel = () => vista.w / (svg.clientWidth || 800);

        const segna = () => {
            const f = foto();
            if (f === storia[passo]) return;
            storia = storia.slice(0, passo + 1).concat(f).slice(-100);
            passo = storia.length - 1;
            stato();
        };
        const torna = (n) => {
            if (!storia[passo + n]) return;
            passo += n;
            const f = JSON.parse(storia[passo]);
            spazi = f.spazi;
            if (mappa && f.mappa) [mappa.x, mappa.y, mappa.gradi] = f.mappa;
            if (!quale()) scelto = null;
            tutto();
            di(n < 0 ? 'Annullato.' : 'Ripetuto.');
        };
        const stato = () => {
            $('[data-annulla]').disabled = passo === 0;
            $('[data-ripeti]').disabled = passo >= storia.length - 1;
            const cambiato = foto() !== salvato;
            $('[data-salva]').disabled = !cambiato;
            $('[data-stato]').textContent = cambiato ? 'Modifiche da salvare' : 'Tutto salvato';
        };

        // Aggancio: prima gli angoli degli altri spazi, poi la griglia.
        const aggancia = ([x, y], tranne = null, guida = true) => {
            const g = griglia();
            const soglia = 8 * pixel();
            let sx = null;
            let sy = null;
            if (guida) {
                const vicini = spazi.filter((s) => s.k !== tranne).flatMap((s) => s.punti).concat(bozza?.punti?.slice(0, -1) ?? []);
                vicini.forEach(([a, b]) => {
                    if (Math.abs(a - x) < Math.min(soglia, sx === null ? Infinity : Math.abs(sx - x))) sx = a;
                    if (Math.abs(b - y) < Math.min(soglia, sy === null ? Infinity : Math.abs(sy - y))) sy = b;
                });
            }
            return [tondo(sx ?? Math.round(x / g) * g), tondo(sy ?? Math.round(y / g) * g)];
        };
        const punto = (e) => {
            const r = svg.getBoundingClientRect();
            const scala = Math.max(vista.w / r.width, vista.h / r.height);
            return [vista.x + vista.w / 2 + (e.clientX - r.left - r.width / 2) * scala, vista.y + vista.h / 2 + (e.clientY - r.top - r.height / 2) * scala];
        };

        const vicinaAlMuro = (s) => { s.porte = s.porte.map((p) => { const v = suLato([p.x, p.y], s.punti); return { ...p, x: tondo(v.x), y: tondo(v.y) }; }); };
        const sposta = (s, dx, dy, da = s) => {
            s.punti = da.punti.map(([x, y]) => [tondo(x + dx), tondo(y + dy)]);
            s.porte = da.porte.map((p) => ({ ...p, x: tondo(p.x + dx), y: tondo(p.y + dy) }));
        };
        const ridimensiona = (s, w, h) => {
            const r = riquadro(s.punti);
            s.punti = s.punti.map(([x, y]) => [tondo(r.w ? r.x + (x - r.x) * w / r.w : x), tondo(r.h ? r.y + (y - r.y) * h / r.h : y)]);
            vicinaAlMuro(s);
        };

        // --- Disegno a video
        const strati = { mappa: crea('g'), griglia: crea('g', { 'aria-hidden': true }), forme: crea('g'), sopra: crea('g', { 'aria-hidden': true }) };
        const definizioni = crea('defs');
        svg.append(definizioni, strati.mappa, strati.griglia, strati.forme, strati.sopra);
        const inquadra = () => svg.setAttribute('viewBox', [vista.x, vista.y, vista.w, vista.h].join(' '));
        const disegnaGriglia = () => {
            const s = vista.w > 150 ? 10 : 1;
            definizioni.replaceChildren(crea('pattern', { id: 'maglia', width: s, height: s, patternUnits: 'userSpaceOnUse' }, [crea('path', { d: `M${s} 0H0V${s}`, fill: 'none', stroke: '#c5d3e0', 'stroke-width': pixel() })]));
            strati.griglia.replaceChildren(crea('rect', { x: -2000, y: -2000, width: 4000, height: 4000, fill: 'url(#maglia)' }));
        };
        const disegnaMappa = () => {
            strati.mappa.replaceChildren();
            $('[data-fonte]').hidden = !mappa || !$('[data-mostra-mappa]')?.checked;
            if (!mappa || !$('[data-mostra-mappa]').checked) return;
            const l = mappa.lato;
            strati.mappa.append(crea('image', { href: mappa.url, x: -l / 2, y: -l / 2, width: l, height: l, opacity: 0.55, transform: `translate(${mappa.x} ${mappa.y}) rotate(${mappa.gradi})` }));
        };
        const forma = (s) => {
            const attivo = s.k === scelto;
            const nome = s.nome || dati.tipi[s.tipo].nome;
            const g = crea('g', { class: `spazio${attivo ? ' scelto' : ''}`, 'data-k': s.k, tabindex: 0, role: 'button', 'aria-pressed': attivo, 'aria-label': `${nome}, ${metri(area(s.punti))} metri quadri` });
            g.append(crea('polygon', { points: s.punti.map((p) => p.join(',')).join(' '), fill: dati.tipi[s.tipo].colore, 'fill-opacity': s.tipo === 'perimetro' ? 0.15 : 0.8 }));
            s.porte.forEach((p) => g.append(...porta(p, s)));
            if (s.tipo !== 'perimetro') {
                const r = riquadro(s.punti);
                const alto = Math.min(1.2, r.w * 1.5 / Math.max(6, nome.length), r.h / 3);
                const [cx, cy] = centro(s.punti);
                if (alto > 6 * pixel()) {
                    g.append(crea('text', { x: cx, y: cy, 'font-size': alto, 'text-anchor': 'middle' }, [nome]), crea('text', { x: cx, y: cy + alto * 1.15, 'font-size': alto * 0.75, 'text-anchor': 'middle', class: 'mq' }, [`${metri(area(s.punti))} m²`]));
                }
            }
            return g;
        };
        // La porta: apertura nel muro e anta dalla parte in cui si apre.
        const porta = (p, s) => {
            const { a, b } = suLato([p.x, p.y], s.punti);
            const l = Math.hypot(b[0] - a[0], b[1] - a[1]) || 1;
            const [ux, uy] = [(b[0] - a[0]) / l, (b[1] - a[1]) / l];
            const m = p.l / 2;
            const [x1, y1, x2, y2] = [p.x - ux * m, p.y - uy * m, p.x + ux * m, p.y + uy * m];
            const c = centro(s.punti);
            const verso = Math.sign((c[0] - p.x) * -uy + (c[1] - p.y) * ux) * (p.esodo ? -1 : 1) || 1;
            const [ax, ay] = [x1 - uy * p.l * verso, y1 + ux * p.l * verso];
            return [crea('line', { x1, y1, x2, y2, class: 'vano' }), crea('path', { d: `M${x1} ${y1}L${ax} ${ay}A${p.l} ${p.l} 0 0 ${verso > 0 ? 0 : 1} ${x2} ${y2}`, class: 'anta' })];
        };
        const disegnaSopra = () => {
            strati.sopra.replaceChildren();
            const u = pixel();
            if (bozza?.punti) strati.sopra.append(crea('polyline', { points: bozza.punti.map((p) => p.join(',')).join(' '), class: 'bozza' }), ...bozza.punti.map(([x, y]) => crea('circle', { cx: x, cy: y, r: 4 * u, class: 'bozza' })));
            if (bozza?.da) {
                const r = riquadro([bozza.da, bozza.a]);
                strati.sopra.append(crea('rect', { x: r.x, y: r.y, width: r.w, height: r.h, class: 'bozza' }), crea('text', { x: r.x + r.w / 2, y: r.y - 6 * u, 'font-size': 14 * u, 'text-anchor': 'middle' }, [`${metri(r.w)} × ${metri(r.h)} m`]));
            }
            const s = quale();
            if (s && strumento === 'scegli') {
                s.punti.forEach((p, i) => {
                    const [a, b] = [p, s.punti[(i + 1) % s.punti.length]];
                    const l = Math.hypot(b[0] - a[0], b[1] - a[1]);
                    if (l > 40 * u) strati.sopra.append(crea('text', { x: (a[0] + b[0]) / 2, y: (a[1] + b[1]) / 2 - 10 * u, 'font-size': 12 * u, 'text-anchor': 'middle', class: 'misura' }, [metri(l)]));
                });
                if (vertice !== null && s.punti[vertice]) {
                    const [p, b] = [s.punti[vertice], s.punti[(vertice + 1) % s.punti.length]];
                    strati.sopra.append(crea('line', { x1: p[0], y1: p[1], x2: b[0], y2: b[1], class: 'lato-scelto' }));
                }
                s.punti.forEach((p, i) => {
                    const b = s.punti[(i + 1) % s.punti.length];
                    if (Math.hypot(b[0] - p[0], b[1] - p[1]) > 60 * u) strati.sopra.append(crea('circle', { cx: (p[0] + b[0]) / 2, cy: (p[1] + b[1]) / 2, r: 5 * u, class: 'maniglia mezzo', 'data-mezzo': i }));
                });
                const vicini = (i) => { const [a, b] = [s.punti[i], s.punti[(i + 1) % s.punti.length]]; return Math.hypot(a[0] - b[0], a[1] - b[1]); };
                strati.sopra.append(...s.punti.map(([x, y], i) => crea('circle', { cx: x, cy: y, r: Math.max(3 * u, Math.min(7 * u, vicini(i) / 3, vicini((i + s.punti.length - 1) % s.punti.length) / 3)), class: `maniglia${i === vertice ? ' presa' : ''}`, 'data-angolo': i })));
            }
        };
        const disegna = () => {
            const attivo = document.activeElement?.closest?.('[data-k]')?.dataset.k;
            const ordine = { perimetro: 0, corridoio: 1 };
            strati.forme.replaceChildren(...[...spazi].sort((a, b) => (ordine[a.tipo] ?? 2) - (ordine[b.tipo] ?? 2)).map(forma));
            disegnaSopra();
            if (attivo) strati.forme.querySelector(`[data-k="${attivo}"]`)?.focus({ preventScroll: true });
        };

        // --- Scheda dello spazio scelto ed elenco
        const scheda = () => {
            const s = quale();
            pannello.hidden = !s;
            $('[data-vuoto]').hidden = !!s;
            if (!s) return;
            const campo = (n) => pannello.querySelector(`[data-campo="${n}"]`);
            campo('tipo').value = s.tipo;
            if (document.activeElement !== campo('nome')) campo('nome').value = s.nome;
            const conAula = dati.tipi[s.tipo].aula;
            campo('aula').closest('[data-riga]').hidden = !conAula;
            const usate = new Set(spazi.filter((x) => x.k !== s.k).map((x) => String(x.aula)));
            campo('aula').replaceChildren(new Option('Nessuna', ''), new Option('Nuova, con il nome scritto sopra', 'nuova'), ...aule.filter((a) => !usate.has(String(a.id))).map((a) => new Option(a.nome, a.id)));
            campo('aula').value = s.aula ?? '';
            const r = riquadro(s.punti);
            const retto = rettangolo(s.punti);
            ['larghezza', 'altezza'].forEach((n) => { campo(n).closest('[data-riga]').hidden = !retto; if (document.activeElement !== campo(n)) campo(n).value = tondo(n === 'larghezza' ? r.w : r.h); });
            if (vertice >= s.punti.length) vertice = null;
            campo('lato').replaceChildren(...s.punti.map((p, i) => { const b = s.punti[(i + 1) % s.punti.length]; return new Option(`Lato ${i + 1}, ${metri(Math.hypot(b[0] - p[0], b[1] - p[1]))} m`, i); }));
            campo('lato').value = vertice ?? 0;
            pannello.querySelector('[data-togli-angolo]').disabled = s.punti.length < 4;
            campo('area').textContent = `${metri(area(s.punti))} m²`;
            pannello.querySelector('[data-porte]').replaceChildren(...s.porte.map((p, i) => {
                const riga = document.getElementById('riga-porta').content.cloneNode(true);
                riga.querySelector('[data-porta-l]').value = p.l;
                riga.querySelector('[data-porta-esodo]').checked = p.esodo;
                riga.querySelectorAll('[data-i]').forEach((e) => { e.dataset.i = i; });
                riga.querySelectorAll('label[data-per]').forEach((l) => { const c = l.parentElement.querySelector(`[${l.dataset.per}]`); c.id = `porta-${i}-${l.dataset.per}`; l.htmlFor = c.id; });
                return riga;
            }));
        };
        const elenco = () => {
            $('[data-elenco]').replaceChildren(...spazi.map((s) => {
                const li = document.createElement('li');
                const b = document.createElement('button');
                b.type = 'button';
                b.dataset.apri = s.k;
                b.className = `btn btn-xs ${s.k === scelto ? 'btn-primary' : 'btn-outline-primary'}`;
                b.textContent = s.nome || dati.tipi[s.tipo].nome;
                li.append(b);
                return li;
            }));
            $('[data-nessuno]').hidden = spazi.length > 0;
        };
        const tutto = () => { inquadra(); disegnaGriglia(); disegnaMappa(); disegna(); scheda(); elenco(); stato(); };
        const scegli = (k) => { if (k !== scelto) vertice = null; scelto = k; disegna(); scheda(); elenco(); };
        const aggiorna = () => { segna(); disegna(); scheda(); elenco(); };

        const adatta = () => {
            const p = spazi.flatMap((s) => s.punti);
            const r = p.length ? riquadro(p) : mappa ? { x: mappa.x - 40, y: mappa.y - 30, w: 80, h: 60 } : { x: 0, y: 0, w: 50, h: 30 };
            const m = Math.max(r.w, r.h) * 0.06 + 1;
            vista = { x: r.x - m, y: r.y - m, w: r.w + 2 * m, h: r.h + 2 * m };
            const rapporto = (svg.clientWidth || 800) / (svg.clientHeight || 520);
            if (vista.w / vista.h < rapporto) { const w = vista.h * rapporto; vista.x -= (w - vista.w) / 2; vista.w = w; } else { const h = vista.w / rapporto; vista.y -= (h - vista.h) / 2; vista.h = h; }
        };
        const ingrandisci = (f, su = [vista.x + vista.w / 2, vista.y + vista.h / 2]) => {
            const k = Math.max(4, Math.min(1500, vista.w * f)) / vista.w;
            vista = { x: su[0] - (su[0] - vista.x) * k, y: su[1] - (su[1] - vista.y) * k, w: vista.w * k, h: vista.h * k };
            inquadra(); disegnaGriglia(); disegna();
        };

        const aggiungi = (punti, altro = {}) => {
            const tipo = $('[data-nuovo-tipo]').value;
            const s = conChiave({ id: null, tipo, nome: '', aula: null, punti, porte: [], ...altro });
            spazi.push(s);
            // Il disegno ridà il fuoco a chi l'aveva: qui deve andare allo spazio nuovo, che resta scelto.
            if (svg.contains(document.activeElement)) document.activeElement.blur();
            scelto = s.k;
            aggiorna();
            strati.forme.querySelector(`[data-k="${s.k}"]`)?.focus({ preventScroll: true });
            di(`${s.nome || dati.tipi[s.tipo].nome} aggiunto: ${metri(area(punti))} metri quadri.`);
            return s;
        };
        const elimina = () => {
            const s = quale();
            if (!s) return;
            spazi = spazi.filter((x) => x !== s);
            scelto = null;
            aggiorna();
            di(`${s.nome || dati.tipi[s.tipo].nome} eliminato. Con Annulla torna.`);
        };
        const duplica = () => {
            const s = quale();
            if (!s) return;
            const copia = structuredClone({ ...s, id: null, aula: null });
            sposta(copia, riquadro(s.punti).w, 0);
            delete copia.k;
            aggiungi(copia.punti, copia);
        };
        const chiudi = () => {
            const p = bozza?.punti?.slice(0, -1) ?? [];
            // Un doppio clic lascia due punti uguali.
            const puliti = p.filter((q, i) => i === 0 || Math.hypot(q[0] - p[i - 1][0], q[1] - p[i - 1][1]) > 0.01);
            bozza = null;
            if (puliti.length >= 3 && area(puliti) > 0.1) { aggiungi(puliti); usa('scegli'); } else disegnaSopra();
        };

        const AIUTI = { scegli: 'Tocca uno spazio per modificarlo, trascinalo per spostarlo. I punti azzurri a metà dei lati creano nuovi angoli. Trascina il vuoto per muovere la vista.', rettangolo: 'Trascina da un angolo all\'altro.', poligono: 'Per aule non rettangolari: tocca un angolo dopo l\'altro. Per chiudere tocca il primo punto o premi Invio.', porta: 'Tocca il muro in cui c\'è la porta.', sfondo: 'Trascina la mappa sotto il disegno.', raddrizza: 'Tocca due punti lungo uno stesso muro della mappa: la mappa ruota finché il muro è dritto.' };
        const usa = (s) => {
            strumento = s;
            bozza = null;
            editor.querySelectorAll('[data-strumento]').forEach((b) => { b.setAttribute('aria-pressed', b.dataset.strumento === s); b.classList.toggle('btn-primary', b.dataset.strumento === s); b.classList.toggle('btn-outline-primary', b.dataset.strumento !== s); });
            svg.dataset.strumento = s;
            $('[data-aiuto]').textContent = AIUTI[s];
            disegna();
        };

        // --- Mouse e dita
        const dita = new Map();
        let gesto = null;
        svg.addEventListener('pointerdown', (e) => {
            if (e.button > 1) return;
            dita.set(e.pointerId, [e.clientX, e.clientY]);
            svg.setPointerCapture(e.pointerId);
            const p = punto(e);
            if (dita.size === 2) {
                if (gesto?.annulla) gesto.annulla();
                const [a, b] = [...dita.values()];
                gesto = { tipo: 'pizzico', d: Math.hypot(a[0] - b[0], a[1] - b[1]) };
                if (bozza?.da) bozza = null;
                disegna();
                return;
            }
            if (dita.size > 2) return;
            const mezzo = e.target.closest?.('[data-mezzo]');
            const angolo = e.target.closest?.('[data-angolo]');
            const sotto = e.target.closest?.('[data-k]');
            if (e.button === 1) { gesto = { tipo: 'vista', da: [e.clientX, e.clientY], vista: { ...vista } }; e.preventDefault(); return; }
            if (strumento === 'rettangolo') { bozza = { da: aggancia(p), a: aggancia(p) }; gesto = { tipo: 'rettangolo' }; return; }
            if (strumento === 'poligono') {
                const q = aggancia(p);
                if (!bozza) bozza = { punti: [q, q] };
                else {
                    const [x, y] = bozza.punti[0];
                    if (bozza.punti.length > 3 && Math.hypot(p[0] - x, p[1] - y) < 12 * pixel()) { chiudi(); return; }
                    bozza.punti.splice(-1, 1, q, q);
                }
                disegnaSopra();
                return;
            }
            if (strumento === 'porta') {
                const v = spazi.filter((s) => s.tipo !== 'perimetro').map((s) => ({ s, ...suLato(p, s.punti) })).sort((a, b) => a.d - b.d || (dati.tipi[b.s.tipo].aula - dati.tipi[a.s.tipo].aula));
                const vicine = v.filter((x) => x.d < v[0]?.d + 0.3);
                const m = vicine.find((x) => dati.tipi[x.s.tipo].aula) ?? vicine[0];
                if (!m || m.d > Math.max(1, 15 * pixel())) { di('Tocca più vicino a un muro.'); return; }
                m.s.porte.push({ x: tondo(m.x), y: tondo(m.y), l: 1.2, esodo: true });
                scelto = m.s.k;
                aggiorna();
                di('Porta aggiunta: controlla larghezza e verso nella scheda.');
                return;
            }
            if (strumento === 'sfondo' && mappa) { gesto = { tipo: 'sfondo', da: p, x: mappa.x, y: mappa.y }; return; }
            if (strumento === 'raddrizza' && mappa) {
                if (!bozza) { bozza = { punti: [p, p] }; disegnaSopra(); return; }
                const a = bozza.punti[0];
                const lungo = Math.atan2(p[1] - a[1], p[0] - a[0]) * 180 / Math.PI;
                const gira = Math.round(lungo / 90) * 90 - lungo;
                const r = gira * Math.PI / 180;
                // La mappa gira intorno al punto medio dei due toccati.
                const c = [(a[0] + p[0]) / 2, (a[1] + p[1]) / 2];
                const [dx, dy] = [mappa.x - c[0], mappa.y - c[1]];
                mappa.x = tondo(c[0] + dx * Math.cos(r) - dy * Math.sin(r));
                mappa.y = tondo(c[1] + dx * Math.sin(r) + dy * Math.cos(r));
                mappa.gradi = Math.round((mappa.gradi + gira) * 1000) / 1000 % 360;
                bozza = null;
                segna(); disegnaMappa(); disegnaSopra(); usa('scegli');
                di('Mappa raddrizzata.');
                return;
            }
            if (mezzo) {
                // Trascinando il punto a metà di un lato nasce un angolo nuovo.
                const s = quale();
                const prima = structuredClone(s);
                const i = Number(mezzo.dataset.mezzo);
                const b = s.punti[(i + 1) % s.punti.length];
                s.punti.splice(i + 1, 0, [tondo((s.punti[i][0] + b[0]) / 2), tondo((s.punti[i][1] + b[1]) / 2)]);
                vertice = i;
                gesto = { tipo: 'angolo', i: i + 1, s, prima: structuredClone(s), retto: false, annulla: () => Object.assign(s, prima), nuovo: true };
                return;
            }
            if (angolo) { vertice = Number(angolo.dataset.angolo); const s = quale(); const prima = structuredClone(s); gesto = { tipo: 'angolo', i: Number(angolo.dataset.angolo), s, prima, retto: rettangolo(s.punti), annulla: () => Object.assign(s, prima) }; return; }
            if (sotto) {
                const s = spazi.find((x) => x.k === Number(sotto.dataset.k));
                // Il perimetro si muove solo dopo averlo scelto: è sotto a tutto e si prende per sbaglio.
                const fermo = s.tipo === 'perimetro' && scelto !== s.k;
                const prima = structuredClone(s);
                gesto = fermo ? { tipo: 'vista', da: [e.clientX, e.clientY], vista: { ...vista }, tocco: s.k } : { tipo: 'muovi', da: p, s, prima, annulla: () => Object.assign(s, prima) };
                if (!fermo) { scegli(s.k); strati.forme.querySelector(`[data-k="${s.k}"]`)?.focus({ preventScroll: true }); }
                return;
            }
            gesto = { tipo: 'vista', da: [e.clientX, e.clientY], vista: { ...vista }, tocco: null };
        });
        svg.addEventListener('pointermove', (e) => {
            const p = punto(e);
            if (dita.has(e.pointerId)) dita.set(e.pointerId, [e.clientX, e.clientY]);
            if (strumento === 'poligono' && bozza) { bozza.punti[bozza.punti.length - 1] = aggancia(p); disegnaSopra(); return; }
            if (strumento === 'raddrizza' && bozza) { bozza.punti[1] = p; disegnaSopra(); return; }
            if (!gesto) return;
            if (gesto.tipo === 'pizzico' && dita.size === 2) {
                const [a, b] = [...dita.values()];
                const d = Math.hypot(a[0] - b[0], a[1] - b[1]);
                if (d > 10) { ingrandisci(gesto.d / d, punto({ clientX: (a[0] + b[0]) / 2, clientY: (a[1] + b[1]) / 2 })); gesto.d = d; }
            } else if (gesto.tipo === 'vista') {
                const k = Math.max(vista.w / svg.clientWidth, vista.h / svg.clientHeight);
                gesto.mosso ||= Math.hypot(e.clientX - gesto.da[0], e.clientY - gesto.da[1]) > 4;
                vista = { ...vista, x: gesto.vista.x - (e.clientX - gesto.da[0]) * k, y: gesto.vista.y - (e.clientY - gesto.da[1]) * k };
                inquadra();
            } else if (gesto.tipo === 'rettangolo' && bozza) {
                bozza.a = aggancia(p);
                disegnaSopra();
            } else if (gesto.tipo === 'sfondo') {
                mappa.x = tondo(gesto.x + p[0] - gesto.da[0]);
                mappa.y = tondo(gesto.y + p[1] - gesto.da[1]);
                disegnaMappa();
            } else if (gesto.tipo === 'muovi') {
                if (!gesto.mosso && Math.hypot(p[0] - gesto.da[0], p[1] - gesto.da[1]) < 4 * pixel()) return;
                gesto.mosso = true;
                // Si aggancia l'angolo più vicino a un altro spazio, altrimenti il primo alla griglia.
                const [dx, dy] = [p[0] - gesto.da[0], p[1] - gesto.da[1]];
                const prove = gesto.prima.punti.map(([x, y]) => { const a = aggancia([x + dx, y + dy], gesto.s.k); return [a[0] - x, a[1] - y]; });
                const vicino = (i) => prove.map((q) => q[i]).sort((a, b) => Math.abs(a - [dx, dy][i]) - Math.abs(b - [dx, dy][i]))[0];
                sposta(gesto.s, vicino(0), vicino(1), gesto.prima);
                disegna();
            } else if (gesto.tipo === 'angolo') {
                const q = aggancia(p, gesto.s.k);
                const vecchio = gesto.prima.punti[gesto.i];
                // Un rettangolo resta un rettangolo.
                gesto.s.punti = gesto.prima.punti.map((v, i) => (i === gesto.i ? q : gesto.retto ? [Math.abs(v[0] - vecchio[0]) < 0.005 ? q[0] : v[0], Math.abs(v[1] - vecchio[1]) < 0.005 ? q[1] : v[1]] : v));
                gesto.s.porte = structuredClone(gesto.prima.porte);
                vicinaAlMuro(gesto.s);
                gesto.mosso = true;
                disegna();
            }
        });
        const fine = (e) => {
            dita.delete(e.pointerId);
            const g = gesto;
            gesto = null;
            if (!g) return;
            if (g.tipo === 'rettangolo' && bozza) {
                const r = riquadro([bozza.da, bozza.a]);
                bozza = null;
                if (r.w > 0.2 && r.h > 0.2) aggiungi([[r.x, r.y], [r.x + r.w, r.y], [r.x + r.w, r.y + r.h], [r.x, r.y + r.h]].map(([x, y]) => [tondo(x), tondo(y)])); else disegnaSopra();
            } else if (g.tipo === 'vista') {
                if (!g.mosso && 'tocco' in g) scegli(g.tocco); else { disegnaGriglia(); disegna(); }
            } else if (g.tipo === 'angolo' && ((g.nuovo && !g.mosso) || area(g.s.punti) < 0.1)) { g.annulla(); disegna(); scheda(); } else if (g.tipo === 'angolo' && !g.mosso) { disegna(); scheda(); } else if (g.mosso || g.tipo === 'sfondo') aggiorna();
        };
        svg.addEventListener('pointerup', fine);
        svg.addEventListener('pointercancel', (e) => { gesto?.annulla?.(); gesto = null; bozza = bozza?.da ? null : bozza; dita.delete(e.pointerId); disegna(); });
        svg.addEventListener('dblclick', () => strumento === 'poligono' && bozza && chiudi());
        svg.addEventListener('wheel', (e) => { e.preventDefault(); ingrandisci(e.deltaY > 0 ? 1.15 : 1 / 1.15, punto(e)); }, { passive: false });

        // --- Tastiera
        svg.addEventListener('focusin', (e) => { const k = Number(e.target.closest?.('[data-k]')?.dataset.k); if (k && k !== scelto && strumento === 'scegli') scegli(k); });
        editor.addEventListener('keydown', (e) => {
            const inCampo = e.target.matches('input, select, textarea');
            const comando = e.ctrlKey || e.metaKey;
            if (comando && !inCampo && ['z', 'y', 'd'].includes(e.key.toLowerCase())) {
                e.preventDefault();
                if (e.key.toLowerCase() === 'd') duplica(); else torna(e.key.toLowerCase() === 'y' || e.shiftKey ? 1 : -1);
                return;
            }
            if (comando && e.key.toLowerCase() === 's') { e.preventDefault(); salva(); return; }
            if (e.key === 'Escape' && bozza) { bozza = null; disegnaSopra(); return; }
            if (e.key === 'Enter' && bozza?.punti && strumento === 'poligono') { e.preventDefault(); chiudi(); return; }
            if (e.key === 'Backspace' && bozza?.punti?.length > 2) { e.preventDefault(); bozza.punti.splice(-2, 1); disegnaSopra(); return; }
            const s = quale();
            if (!s || !e.target.closest('svg')) return;
            const frecce = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];
            if (frecce) {
                e.preventDefault();
                const [dx, dy] = frecce.map((v) => v * griglia());
                if (e.shiftKey) { const r = riquadro(s.punti); if (r.w + dx > 0.2 && r.h + dy > 0.2) ridimensiona(s, r.w + dx, r.h + dy); } else sposta(s, dx, dy);
                aggiorna();
                const r = riquadro(s.punti);
                di(e.shiftKey ? `${metri(r.w)} per ${metri(r.h)} metri` : `Posizione ${metri(r.x)}, ${metri(r.y)}`);
            } else if (e.key === 'Delete') { e.preventDefault(); elimina(); }
        });

        // --- Pulsanti e campi
        editor.addEventListener('click', (e) => {
            const b = e.target.closest('button');
            if (!b) return;
            if (b.dataset.strumento) usa(b.dataset.strumento);
            else if (b.matches('[data-annulla]')) torna(-1);
            else if (b.matches('[data-ripeti]')) torna(1);
            else if (b.matches('[data-piu]')) ingrandisci(1 / 1.4);
            else if (b.matches('[data-meno]')) ingrandisci(1.4);
            else if (b.matches('[data-adatta]')) { adatta(); tutto(); } else if (b.matches('[data-salva]')) salva();
            else if (b.matches('[data-elimina]')) elimina();
            else if (b.matches('[data-duplica]')) duplica();
            else if (b.matches('[data-metti-angolo], [data-incurva], [data-togli-angolo]')) {
                const s = quale();
                const i = Number(pannello.querySelector('[data-campo="lato"]').value);
                const [p, q] = [s.punti[i], s.punti[(i + 1) % s.punti.length]];
                if (b.matches('[data-togli-angolo]')) s.punti.splice(i, 1);
                else if (b.matches('[data-metti-angolo]')) { s.punti.splice(i + 1, 0, [tondo((p[0] + q[0]) / 2), tondo((p[1] + q[1]) / 2)]); vertice = i + 1; } else {
                    const verso = s.punti.reduce((t, [x, y], n) => { const [c, d] = s.punti[(n + 1) % s.punti.length]; return t + x * d - c * y; }, 0) > 0 ? 1 : -1;
                    s.punti.splice(i + 1, 0, ...arco(p, q, verso * Number(pannello.querySelector('[data-campo="sporgenza"]').value)));
                }
                vicinaAlMuro(s);
                aggiorna();
                di(`Superficie ${metri(area(s.punti))} metri quadri.`);
            }
            else if (b.dataset.apri) { usa('scegli'); scegli(Number(b.dataset.apri)); pannello.querySelector('[data-campo="nome"]').focus(); } else if (b.matches('[data-togli-porta]')) { quale().porte.splice(Number(b.dataset.i), 1); aggiorna(); } else if (b.matches('[data-metti-porta]')) {
                const s = quale();
                const r = riquadro(s.punti);
                const v = suLato([r.x + r.w / 2, r.y + r.h], s.punti);
                s.porte.push({ x: tondo(v.x), y: tondo(v.y), l: 1.2, esodo: true });
                aggiorna();
            } else if (b.matches('[data-con-misure]')) {
                const [w, h] = ['[data-misura-w]', '[data-misura-h]'].map((x) => Number($(x).value));
                if (!(w > 0.2 && h > 0.2)) { di('Scrivi larghezza e profondità in metri.'); return; }
                // Accanto all'ultimo spazio scelto, altrimenti al centro della vista.
                const s = quale();
                const r = s && s.tipo !== 'perimetro' ? riquadro(s.punti) : null;
                const [x, y] = r ? [r.x + r.w, r.y] : aggancia([vista.x + vista.w / 2 - w / 2, vista.y + vista.h / 2 - h / 2]);
                const nuovo = aggiungi([[x, y], [x + w, y], [x + w, y + h], [x, y + h]].map(([a, c]) => [tondo(a), tondo(c)]));
                usa('scegli');
                strati.forme.querySelector(`[data-k="${nuovo.k}"]`)?.focus({ preventScroll: true });
            }
        });
        editor.addEventListener('input', (e) => {
            const s = quale();
            const c = e.target;
            if (c.matches('[data-mostra-mappa]')) { disegnaMappa(); return; }
            if (!s) return;
            if (c.dataset.campo === 'nome') { s.nome = c.value; disegna(); elenco(); } else if (['larghezza', 'altezza'].includes(c.dataset.campo) && Number(c.value) > 0.2) {
                const r = riquadro(s.punti);
                ridimensiona(s, c.dataset.campo === 'larghezza' ? Number(c.value) : r.w, c.dataset.campo === 'altezza' ? Number(c.value) : r.h);
                disegna();
                pannello.querySelector('[data-campo="area"]').textContent = `${metri(area(s.punti))} m²`;
            } else if (c.matches('[data-porta-l]') && Number(c.value) >= 0.5) { s.porte[c.dataset.i].l = Number(c.value); disegna(); }
        });
        editor.addEventListener('change', (e) => {
            const s = quale();
            const c = e.target;
            if (!s) return;
            if (c.dataset.campo === 'lato') { vertice = Number(c.value); disegna(); return; }
            if (c.dataset.campo === 'sporgenza') return;
            if (c.dataset.campo === 'tipo') { s.tipo = c.value; if (!dati.tipi[s.tipo].aula) s.aula = null; } else if (c.dataset.campo === 'aula') {
                s.aula = c.value === '' ? null : c.value === 'nuova' ? 'nuova' : Number(c.value);
                const a = aule.find((x) => x.id === s.aula);
                if (a) { s.nome = a.nome; s.tipo = dati.tipi[a.tipo] ? a.tipo : s.tipo; }
            } else if (c.matches('[data-porta-esodo]')) s.porte[c.dataset.i].esodo = c.checked;
            else if (!c.dataset.campo && !c.matches('[data-porta-l]')) return;
            aggiorna();
        });

        $('[data-copia-da]')?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const solo = e.target.elements.cosa.value;
            const r = await fetch(e.target.elements.piano.value, { headers: { Accept: 'application/json' } }).then((x) => x.json()).catch(() => null);
            if (!r) { di('Non riesco a leggere l\'altro piano. Riprova.'); return; }
            const presi = r.filter((s) => solo === 'tutto' || ['perimetro', 'corridoio', 'scala', 'ascensore', 'servizi'].includes(s.tipo));
            spazi.push(...presi.map(conChiave));
            scelto = null;
            adatta();
            segna();
            tutto();
            di(`Copiati ${presi.length} spazi, senza le aule collegate.`);
        });

        const salva = async () => {
            const b = $('[data-salva]');
            b.disabled = true;
            const inviato = foto();
            const k = quale();
            const posto = k ? spazi.indexOf(k) : -1;
            try {
                const r = await manda(editor.dataset.disegno, 'PUT', { versione, spazi: spazi.map(({ k: _, ...s }) => s), ...(mappa ? { mappa: { x: mappa.x, y: mappa.y, gradi: mappa.gradi } } : {}) });
                versione = r.versione;
                r.aule.forEach((a) => aule.some((x) => x.id === a.id) || aule.push(a));
                if (foto() === inviato) {
                    // Gli spazi nuovi ora hanno un numero: si riparte dal disegno salvato.
                    spazi = r.spazi.map((s, i) => ({ ...s, k: spazi[i]?.k ?? ++conta }));
                    scelto = spazi[posto]?.k ?? null;
                    storia = [foto()];
                    passo = 0;
                    salvato = foto();
                } else spazi.forEach((s, i) => { s.id ??= r.spazi[i]?.id ?? null; if (s.aula === 'nuova') s.aula = r.spazi[i]?.aula ?? null; });
                disegna(); scheda(); elenco();
                di('Disegno salvato.');
                $('[data-errore]').hidden = true;
            } catch (err) {
                $('[data-errore]').textContent = err.message;
                $('[data-errore]').hidden = false;
            }
            stato();
        };
        window.addEventListener('beforeunload', (e) => { if (foto() !== salvato) e.preventDefault(); });
        window.addEventListener('resize', () => { disegna(); });
        adatta();
        usa('scegli');
        tutto();
    }

    // --- Capienza: riporta le proposte nelle caselle, senza salvare.
    document.querySelector('[data-usa-proposte]')?.addEventListener('click', () => document.querySelectorAll('[data-proposta]').forEach((p) => { if (Number(p.dataset.proposta)) p.closest('tr').querySelector('input[name^="posti"]').value = p.dataset.proposta; }));

    // --- Regole di disposizione: si vedono solo le scelte che servono al tipo di regola.
    const tipo = document.querySelector('[data-regola] [name="tipo"]');
    if (tipo) {
        const serve = JSON.parse(tipo.form.dataset.regola);
        const mostra = () => ['altri', 'dove'].forEach((c, i) => { const s = tipo.form.querySelector(`[name="${c}[]"]`); s.closest('.form-group').parentElement.hidden = !serve[tipo.value]?.[i + 2]; });
        tipo.addEventListener('change', mostra);
        mostra();
    }

    // --- Disposizione: le classi si trascinano, oppure si tocca la classe e poi l'aula.
    const tavola = document.querySelector('[data-tavola]');
    if (tavola) {
        let presa = null;
        const di = (t, male = false) => { const p = document.querySelector('[data-esito-mossa]'); p.textContent = t; p.classList.toggle('text-danger', male); };
        const scegli = (classe) => {
            presa = classe;
            tavola.querySelectorAll('[data-classe]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.classe === classe)));
            tavola.classList.toggle('in-mano', !!classe);
            const m = tavola.querySelector('[name="classe"]');
            if (m && classe) m.value = classe;
        };
        const invia = async (dati) => {
            const chi = tavola.querySelector(`[data-classe="${dati.classe}"]`)?.dataset.nome ?? 'Classe';
            tavola.setAttribute('aria-busy', 'true');
            const r = await fetch(tavola.dataset.tavola, { method: 'POST', headers: { 'X-CSRF-TOKEN': tavola.dataset.token, 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, body: new URLSearchParams({ _method: 'put', ...dati }) }).catch(() => null);
            tavola.removeAttribute('aria-busy');
            scegli(null);
            if (!r?.ok) return di(r?.status === 419 ? 'La pagina è scaduta: ricaricala.' : 'Modifica non salvata. Ricarica la pagina e riprova.', true);
            tavola.innerHTML = await r.text();
            tavola.querySelector(`[data-classe="${dati.classe}"]`)?.focus({ preventScroll: true });
            di('blocca' in dati ? `${chi}: ${dati.blocca === '1' ? 'bloccata' : 'sbloccata'}.` : `${chi} spostata.`);
        };
        tavola.addEventListener('dragstart', (e) => { const b = e.target.closest('[data-classe]'); if (b) { scegli(b.dataset.classe); e.dataTransfer.setData('text/plain', b.dataset.nome); e.dataTransfer.effectAllowed = 'move'; } });
        tavola.addEventListener('dragover', (e) => { const a = e.target.closest('[data-aula]'); tavola.querySelectorAll('.sopra').forEach((x) => x !== a && x.classList.remove('sopra')); if (a && presa) { e.preventDefault(); a.classList.add('sopra'); } });
        tavola.addEventListener('dragend', () => { tavola.querySelectorAll('.sopra').forEach((x) => x.classList.remove('sopra')); scegli(null); });
        tavola.addEventListener('drop', (e) => { const a = e.target.closest('[data-aula]'); if (a && presa) { e.preventDefault(); invia({ classe: presa, aula: a.dataset.aula }); } });
        tavola.addEventListener('click', (e) => {
            const b = e.target.closest('[data-classe]');
            const a = e.target.closest('[data-aula]');
            if (b && (!presa || presa === b.dataset.classe)) scegli(presa === b.dataset.classe ? null : b.dataset.classe);
            else if (presa && a) invia({ classe: presa, aula: a.dataset.aula });
        });
        tavola.addEventListener('keydown', (e) => { if (e.key === 'Escape') scegli(null); });
        tavola.addEventListener('submit', (e) => { e.preventDefault(); const f = new FormData(e.target, e.submitter); f.delete('_token'); f.delete('_method'); if (f.has('blocca')) f.delete('aula'); invia(Object.fromEntries(f)); });
    }

    // --- Scelta della zona sulla mappa catastale: si sposta e si ingrandisce, il server chiede l'immagine.
    const cerca = document.querySelector('[data-catasto]');
    if (cerca) {
        const z = JSON.parse(cerca.dataset.zona);
        const lati = JSON.parse(cerca.dataset.lati);
        const img = cerca.querySelector('img');
        const errore = cerca.querySelector('[data-errore]');
        const mostra = async () => {
            cerca.classList.add('carica');
            const url = `${cerca.dataset.catasto}?${new URLSearchParams({ fuso: z.fuso, est: z.est, nord: z.nord, lato: z.lato })}`;
            const r = await fetch(url).catch(() => null);
            if (url !== `${cerca.dataset.catasto}?${new URLSearchParams({ fuso: z.fuso, est: z.est, nord: z.nord, lato: z.lato })}`) return;
            cerca.classList.remove('carica');
            errore.hidden = r?.ok === true;
            if (r?.ok) {
                URL.revokeObjectURL(img.src);
                img.src = URL.createObjectURL(await r.blob());
                img.style.transform = '';
            } else errore.textContent = r?.status === 503 ? await r.text() : r?.status === 429 ? 'Troppe richieste: aspetta un minuto e riprova.' : 'La mappa non si carica. Riprova.';
            cerca.querySelector('[data-scala]').textContent = z.lato >= 1000 ? `${z.lato / 1000} km` : `${z.lato} m`;
            ['fuso', 'est', 'nord', 'lato'].forEach((n) => { cerca.querySelector(`input[name="${n}"]`).value = z[n]; });
            cerca.querySelector('[data-usa]').disabled = z.lato > 800 || !r?.ok;
            cerca.querySelector('[data-vicino]').hidden = z.lato <= 800;
        };
        const muovi = (dx, dy) => { z.est = Math.round((z.est + dx) * 10) / 10; z.nord = Math.round((z.nord + dy) * 10) / 10; mostra(); };
        const lato = (n) => { const i = lati.indexOf(z.lato) + n; if (lati[i]) { z.lato = lati[i]; mostra(); } };
        cerca.addEventListener('click', (e) => {
            const b = e.target.closest('button');
            if (b?.dataset.verso) { const [x, y] = b.dataset.verso.split(',').map(Number); muovi(x * z.lato / 4, y * z.lato / 4); } else if (b?.dataset.zoom) lato(Number(b.dataset.zoom));
        });
        let da = null;
        img.addEventListener('pointerdown', (e) => { da = [e.clientX, e.clientY]; img.setPointerCapture(e.pointerId); e.preventDefault(); });
        img.addEventListener('pointermove', (e) => { if (da) img.style.transform = `translate(${e.clientX - da[0]}px, ${e.clientY - da[1]}px)`; });
        img.addEventListener('pointerup', (e) => { if (!da) return; const k = z.lato / img.clientWidth; const d = [e.clientX - da[0], e.clientY - da[1]]; da = null; if (Math.hypot(...d) > 4) muovi(-d[0] * k, d[1] * k); });
        img.addEventListener('dblclick', (e) => { const r = img.getBoundingClientRect(); const k = z.lato / r.width; z.est += (e.clientX - r.left - r.width / 2) * k; z.nord -= (e.clientY - r.top - r.height / 2) * k; const i = lati.indexOf(z.lato); if (i > 0) z.lato = lati[i - 1]; muovi(0, 0); });
        mostra();
    }
})();

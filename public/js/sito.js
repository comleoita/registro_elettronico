// Sito della scuola: menu, finestre, immagini a scorrimento, foto e video.
const menu = document.getElementById('menu-sito');
const apriMenu = document.querySelector('[data-apri-menu]');
const chiudiTendine = (tranne) => menu.querySelectorAll('button[aria-expanded=true]').forEach((b) => { if (b !== tranne) b.setAttribute('aria-expanded', 'false'); });
const mostraMenu = (si) => {
    document.body.classList.toggle('menu-aperto', si);
    apriMenu.setAttribute('aria-expanded', String(si));
    (si ? menu.querySelector('[data-chiudi-menu]') : apriMenu).focus();
};
apriMenu.addEventListener('click', () => mostraMenu(true));
menu.querySelector('[data-chiudi-menu]').addEventListener('click', () => mostraMenu(false));
menu.addEventListener('click', (e) => {
    const b = e.target.closest('button[aria-controls]');
    if (!b) return;
    const aperta = b.getAttribute('aria-expanded') === 'true';
    chiudiTendine(b);
    b.setAttribute('aria-expanded', String(!aperta));
});
document.addEventListener('click', (e) => { if (!menu.contains(e.target)) chiudiTendine(); });
document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const aperta = menu.querySelector('button[aria-expanded=true]');
    if (aperta) { chiudiTendine(); aperta.focus(); } else if (document.body.classList.contains('menu-aperto')) mostraMenu(false);
});

document.querySelectorAll('.modal[data-apri]').forEach((m) => window.bootstrap.Modal.getOrCreateInstance(m).show());
document.querySelectorAll('.modal').forEach((m) => m.addEventListener('shown.bs.modal', () => m.querySelector('input:not([type=hidden])')?.focus()));

document.querySelectorAll('[data-stampa]').forEach((b) => b.addEventListener('click', () => window.print()));
document.querySelectorAll('[data-copia]').forEach((b) => b.addEventListener('click', async () => {
    await navigator.clipboard?.writeText(window.location.href).then(() => { b.textContent = 'Indirizzo copiato'; }).catch(() => {});
}));

document.querySelectorAll('[data-carosello]').forEach((c) => {
    const nastro = c.querySelector('.nastro');
    c.querySelectorAll('[data-passo]').forEach((b) => b.addEventListener('click', () => nastro.scrollBy({ left: Number(b.dataset.passo) * nastro.clientWidth })));
});

// Il video di un altro sito si carica solo su richiesta.
document.querySelectorAll('[data-video]').forEach((b) => b.addEventListener('click', () => {
    b.parentElement.replaceChildren(Object.assign(document.createElement('iframe'), { src: b.dataset.video, title: 'Video', allowFullscreen: true, referrerPolicy: 'strict-origin-when-cross-origin' }));
}));

const foto = [...document.querySelectorAll('[data-ingrandisci]')];
if (foto.length) {
    const finestra = document.createElement('dialog');
    finestra.className = 'sito-lente';
    finestra.setAttribute('aria-label', 'Foto ingrandita');
    finestra.innerHTML = '<img alt=""><p></p><div><button type="button" class="btn btn-outline-light btn-sm" data-vai="-1">Precedente</button><button type="button" class="btn btn-outline-light btn-sm" data-vai="1">Successiva</button><button type="button" class="btn btn-light btn-sm" data-fine>Chiudi</button></div>';
    document.body.append(finestra);
    let qui = 0;
    const vedi = (n) => {
        qui = (n + foto.length) % foto.length;
        const img = foto[qui].querySelector('img');
        Object.assign(finestra.querySelector('img'), { src: foto[qui].href, alt: img.alt });
        finestra.querySelector('p').textContent = img.alt;
    };
    foto.forEach((a, n) => a.addEventListener('click', (e) => { e.preventDefault(); vedi(n); finestra.showModal(); }));
    finestra.addEventListener('click', (e) => { if (e.target.dataset.vai) vedi(qui + Number(e.target.dataset.vai)); else if ('fine' in e.target.dataset || e.target === finestra) finestra.close(); });
    finestra.addEventListener('keydown', (e) => { if (e.key === 'ArrowRight') vedi(qui + 1); if (e.key === 'ArrowLeft') vedi(qui - 1); });
}

// Chi sceglie il protocollo legge prima che cosa manca per essere a norma.
const modulo = document.getElementById('scelta-moduli');
const avviso = document.getElementById('avviso-protocollo');
const caselle = () => modulo.querySelectorAll('input[value=protocollo]:checked');
modulo.addEventListener('submit', (e) => {
    if (caselle().length) {
        e.preventDefault();
        avviso.showModal();
    }
});
avviso.querySelector('[value=si]').addEventListener('click', () => modulo.submit());
avviso.querySelector('[value=no]').addEventListener('click', () => {
    caselle().forEach((c) => { c.checked = false; });
    avviso.close();
});

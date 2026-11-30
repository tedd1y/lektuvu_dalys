// Bendras sąsajos elgesys visiems puslapiams.
//
// Popup langai (<dialog>):
//   data-atidaryti="id"       – mygtukas atidaro dialogą su tokiu id
//   data-uzdaryti             – mygtukas dialogo viduje jį uždaro
//   data-atidaryti-iskart     – dialogas atidaromas užsikrovus puslapiui (pvz. formos klaidos)
//   #id adrese                – po redirect atidaromas tas dialogas (pvz. #u12)
//
// Kiekio laukas (kiekioLaukas() PHP):
//   [data-kiekis] su [data-zingsnis="-1|1"] mygtukais keičia vidinio <input> reikšmę min–max ribose
document.addEventListener('click', e => {
    const atidaryti = e.target.closest('[data-atidaryti]');
    if (atidaryti) document.getElementById(atidaryti.dataset.atidaryti)?.showModal();

    const uzdaryti = e.target.closest('[data-uzdaryti]');
    if (uzdaryti) uzdaryti.closest('dialog')?.close();

    // Paspaudus ant tamsaus fono už lango
    if (e.target.tagName === 'DIALOG') e.target.close();

    const zingsnis = e.target.closest('[data-zingsnis]');
    const kiekis = zingsnis?.closest('[data-kiekis]')?.querySelector('input');
    if (kiekis) {
        const n = (parseInt(kiekis.value, 10) || 0) + parseInt(zingsnis.dataset.zingsnis, 10);
        kiekis.value = Math.max(+kiekis.min, Math.min(+kiekis.max, n));
    }
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelector('dialog[data-atidaryti-iskart]')?.showModal();

    if (location.hash.length > 1) {
        const el = document.getElementById(decodeURIComponent(location.hash.slice(1)));
        if (el && el.tagName === 'DIALOG' && !el.open) el.showModal();
    }
});

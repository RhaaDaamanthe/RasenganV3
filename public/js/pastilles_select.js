// Pastilles qui pilotent un <select> masqué : <div data-pilote="id-du-select"> contenant des
// boutons [data-valeur]. Le clic change la valeur du select et déclenche son « change »
// (les scripts de la page écoutent le select, pas les pastilles). Ignoré si le select est
// désactivé. Plusieurs groupes peuvent piloter le même select.
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-pilote]').forEach(groupe => {
        const select = document.getElementById(groupe.dataset.pilote);
        if (!select) return;
        const boutons = () => document.querySelectorAll(`[data-pilote="${groupe.dataset.pilote}"] [data-valeur]`);
        const marquer = () => boutons().forEach(b => b.classList.toggle('actif', b.dataset.valeur === select.value));

        groupe.addEventListener('click', e => {
            const bouton = e.target.closest('[data-valeur]');
            if (!bouton || select.disabled) return;
            select.value = bouton.dataset.valeur;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
        select.addEventListener('change', marquer);
        marquer();
    });
});

// Zoom sur une carte : un clic sur une image portant l'attribut data-zoom l'affiche en grand.
// Fermeture au clic, avec Échap ou le bouton ×. Si l'image est dans un lien (ex. vers l'œuvre),
// le lien est proposé sous l'image au lieu d'être suivi tout de suite.
document.addEventListener("DOMContentLoaded", () => {
    const fond = document.createElement("div");
    fond.className = "zoom-carte";
    fond.hidden = true;
    fond.innerHTML = `
        <button type="button" class="zoom-carte-fermer" aria-label="Fermer">&times;</button>
        <img alt="">
        <a class="zoom-carte-lien" hidden>Voir l'œuvre</a>`;
    document.body.appendChild(fond);

    const image = fond.querySelector("img");
    const lien = fond.querySelector(".zoom-carte-lien");

    const fermer = () => { fond.hidden = true; };

    // Phase de capture : passe avant les clics déjà gérés sur la carte (liste des propriétaires).
    document.addEventListener("click", (e) => {
        const cible = e.target.closest("img[data-zoom]");
        if (!cible) return;

        e.preventDefault();
        e.stopPropagation();

        image.src = cible.currentSrc || cible.src;
        image.alt = cible.alt;
        const parent = cible.closest("a[href]");
        lien.hidden = !parent;
        if (parent) lien.href = parent.href;
        fond.hidden = false;
    }, true);

    fond.addEventListener("click", (e) => {
        if (e.target !== lien) fermer();
    });

    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && !fond.hidden) fermer();
    });
});

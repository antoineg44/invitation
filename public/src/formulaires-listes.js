'use strict';

document.querySelectorAll('.liste-libre').forEach((liste) => {
    const saisie = liste.querySelector('.saisie-liste');
    const texte = saisie.querySelector('textarea');
    const elements = liste.querySelector('.elements-liste');
    const ajouter = liste.querySelector('.ajouter-element-liste');
    const etat = liste.querySelector('.etat-liste');
    const maximum = Number(liste.dataset.maximum);
    const nom = texte.name + '[]';

    function numeroter() {
        elements.querySelectorAll('.element-liste').forEach((ligne, index) => {
            ligne.querySelector('label span').textContent = 'Élément ' + (index + 1);
            ligne.querySelector('button').setAttribute('aria-label', 'Supprimer l’élément ' + (index + 1));
        });
    }

    function ajouterLigne(valeur) {
        const ligne = document.createElement('div');
        ligne.className = 'element-liste';
        const label = document.createElement('label');
        const titre = document.createElement('span');
        const champ = document.createElement('input');
        champ.type = 'text';
        champ.name = nom;
        champ.maxLength = 255;
        champ.value = valeur;
        const supprimer = document.createElement('button');
        supprimer.type = 'button';
        supprimer.textContent = 'Retirer';
        supprimer.addEventListener('click', () => {
            ligne.remove();
            etat.hidden = true;
            numeroter();
            ajouter.focus();
        });
        label.append(titre, champ);
        ligne.append(label, supprimer);
        elements.append(ligne);
        numeroter();
        return champ;
    }

    const valeurs = texte.value === '' ? [''] : texte.value.split(/\r\n|[\n\r\v\f\u0085\u2028\u2029]/);
    valeurs.forEach((valeur) => ajouterLigne(valeur));
    ajouter.addEventListener('click', () => {
        if (elements.children.length >= maximum) {
            etat.textContent = 'La liste ne peut pas dépasser ' + maximum + ' éléments.';
            etat.hidden = false;
            return;
        }
        etat.hidden = true;
        ajouterLigne('').focus();
    });
    texte.disabled = true;
    saisie.hidden = true;
    elements.hidden = false;
    ajouter.hidden = false;
});

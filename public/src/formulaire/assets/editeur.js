'use strict';

const configuration = window.EDITEUR_FORMULAIRE;

const listeChamps = document.getElementById('liste-champs');
const proprietes = document.getElementById('proprietes-contenu');
const messageVide = document.getElementById('message-vide');
const etatSauvegarde = document.getElementById('etat-sauvegarde');
const boutonSauvegarder = document.getElementById('bouton-sauvegarder');

let champs = Array.isArray(configuration.champs)
    ? configuration.champs
    : [];

let champSelectionne = null;
let modificationsEnAttente = false;
let sauvegardeEnCours = false;

const definitions = {
    texte: {
        nom: 'Texte court',
        placeholder: 'Votre réponse...',
    },
    textarea: {
        nom: 'Texte long',
        placeholder: 'Votre réponse...',
    },
    email: {
        nom: 'Adresse e-mail',
        placeholder: 'exemple@email.com',
    },
    nombre: {
        nom: 'Nombre',
        placeholder: '0',
    },
    date: {
        nom: 'Date',
        placeholder: '',
    },
    liste: {
        nom: 'Liste déroulante',
        placeholder: 'Sélectionnez une option',
    },
    radio: {
        nom: 'Choix unique',
        placeholder: '',
    },
    checkbox: {
        nom: 'Cases à cocher',
        placeholder: '',
    },
    oui_non: {
        nom: 'Oui / Non',
        placeholder: '',
    },
};

function echapper(texte) {
    const element = document.createElement('span');
    element.textContent = String(texte ?? '');
    return element.innerHTML;
}

function nouveauChamp(type) {
    return {
        type,
        libelle: definitions[type].nom,
        description: '',
        obligatoire: false,
        options: ['Option 1', 'Option 2'],
    };
}

function marquerModification() {
    modificationsEnAttente = true;
    etatSauvegarde.textContent = 'Modifications non enregistrées';
}

function rendreChamps() {
    listeChamps.replaceChildren();

    if (champs.length === 0) {
        const vide = document.createElement('div');
        vide.className = 'message-vide';

        vide.innerHTML = `
            <span>＋</span>
            <strong>Commencez votre formulaire</strong>
            <p>Sélectionnez un champ dans la bibliothèque pour l'ajouter ici.</p>
        `;

        listeChamps.appendChild(vide);
        return;
    }

    champs.forEach((champ, index) => {
        const carte = document.createElement('article');

        carte.className = 'champ-editeur';
        carte.dataset.index = String(index);

        if (champSelectionne === index) {
            carte.classList.add('champ-selectionne');
        }

        const definition = definitions[champ.type];

        const apercu = `
            <div class="champ-editeur-entete">
                <span class="poignee" aria-label="Déplacer le champ">⠿</span>
                <span class="champ-type">${echapper(definition.nom)}</span>
                <span class="champ-numero">#${index + 1}</span>
            </div>

            <div class="champ-editeur-corps">
                <label>
                    ${echapper(champ.libelle)}
                    ${champ.obligatoire ? '<span class="requis">*</span>' : ''}
                </label>

                ${champ.description
                    ? `<small>${echapper(champ.description)}</small>`
                    : ''
                }

                ${rendreApercu(champ)}
            </div>

            <div class="champ-editeur-actions">
                <button type="button" data-action="modifier">Modifier</button>
                <button type="button" data-action="supprimer">Supprimer</button>
            </div>
        `;

        carte.innerHTML = apercu;

        carte.addEventListener('click', evenement => {
            const bouton = evenement.target.closest('button[data-action]');

            if (bouton) {
                evenement.stopPropagation();

                if (bouton.dataset.action === 'supprimer') {
                    supprimerChamp(index);
                } else {
                    selectionnerChamp(index);
                }

                return;
            }

            selectionnerChamp(index);
        });

        listeChamps.appendChild(carte);
    });
}

function rendreApercu(champ) {
    const placeholder = echapper(
        definitions[champ.type].placeholder
    );

    switch (champ.type) {
        case 'texte':
        case 'email':
        case 'nombre':
        case 'date': {
            const type = {
                texte: 'text',
                email: 'email',
                nombre: 'number',
                date: 'date',
            }[champ.type];

            return `
                <input type="${type}"
                       placeholder="${placeholder}"
                       disabled>
            `;
        }

        case 'textarea':
            return `
                <textarea placeholder="${placeholder}"
                          disabled></textarea>
            `;

        case 'liste':
            return `
                <select disabled>
                    <option>${placeholder}</option>
                    ${rendreOptions(champ)}
                </select>
            `;

        case 'radio':
        case 'checkbox': {
            const type = champ.type === 'radio' ? 'radio' : 'checkbox';

            return `
                <div class="apercu-options">
                    ${champ.options.map((option, index) => `
                        <label>
                            <input type="${type}" disabled>
                            ${echapper(option)}
                        </label>
                    `).join('')}
                </div>
            `;
        }

        case 'oui_non':
            return `
                <div class="apercu-options">
                    <label><input type="radio" disabled> Oui</label>
                    <label><input type="radio" disabled> Non</label>
                </div>
            `;

        default:
            return '';
    }
}

function rendreOptions(champ) {
    return champ.options.map(option => `
        <option>${echapper(option)}</option>
    `).join('');
}

function selectionnerChamp(index) {
    champSelectionne = index;

    rendreChamps();
    rendreProprietes();
}

function supprimerChamp(index) {
    if (!confirm('Supprimer ce champ ?')) {
        return;
    }

    champs.splice(index, 1);

    champSelectionne = null;

    marquerModification();
    rendreChamps();
    rendreProprietes();
}

function rendreProprietes() {
    if (champSelectionne === null || !champs[champSelectionne]) {
        proprietes.innerHTML = `
            <div class="proprietes-vides">
                Sélectionnez un champ pour modifier ses propriétés.
            </div>
        `;
        return;
    }

    const champ = champs[champSelectionne];

    const avecOptions = ['liste', 'radio', 'checkbox'].includes(champ.type);

    proprietes.innerHTML = `
        <div class="propriete-groupe">
            <label for="propriete-libelle">Libellé</label>
            <input id="propriete-libelle"
                   type="text"
                   maxlength="255"
                   value="${echapper(champ.libelle)}">
        </div>

        <div class="propriete-groupe">
            <label for="propriete-description">Description</label>
            <textarea id="propriete-description"
                      maxlength="2000">${echapper(champ.description)}</textarea>
        </div>

        <div class="propriete-groupe propriete-obligatoire">
            <label for="propriete-obligatoire">
                Champ obligatoire
            </label>

            <input id="propriete-obligatoire"
                   type="checkbox"
                   ${champ.obligatoire ? 'checked' : ''}>
        </div>

        ${avecOptions ? `
            <div class="propriete-groupe">
                <label>Options proposées</label>

                <div id="liste-options">
                    ${champ.options.map((option, index) => `
                        <div class="option-editeur">
                            <input type="text"
                                   maxlength="255"
                                   data-option="${index}"
                                   value="${echapper(option)}">

                            <button type="button"
                                    data-supprimer-option="${index}"
                                    aria-label="Supprimer cette option">
                                ×
                            </button>
                        </div>
                    `).join('')}
                </div>

                <button type="button"
                        id="ajouter-option"
                        class="bouton-option">
                    + Ajouter une option
                </button>
            </div>
        ` : ''}

        <div class="propriete-groupe">
            <button type="button"
                    id="supprimer-champ"
                    class="bouton-danger">
                Supprimer ce champ
            </button>
        </div>
    `;

    document.getElementById('propriete-libelle')
        .addEventListener('input', evenement => {
            champ.libelle = evenement.target.value;
            marquerModification();
            actualiserChampSelectionne();
        });

    document.getElementById('propriete-description')
        .addEventListener('input', evenement => {
            champ.description = evenement.target.value;
            marquerModification();
            actualiserChampSelectionne();
        });

    document.getElementById('propriete-obligatoire')
        .addEventListener('change', evenement => {
            champ.obligatoire = evenement.target.checked;
            marquerModification();
            actualiserChampSelectionne();
        });

    if (avecOptions) {
        proprietes.querySelectorAll('[data-option]')
            .forEach(input => {
                input.addEventListener('input', evenement => {
                    const index = Number(evenement.target.dataset.option);

                    champ.options[index] = evenement.target.value;

                    marquerModification();
                    actualiserChampSelectionne();
                });
            });

        proprietes.querySelectorAll('[data-supprimer-option]')
            .forEach(bouton => {
                bouton.addEventListener('click', evenement => {
                    const index = Number(
                        evenement.currentTarget.dataset.supprimerOption
                    );

                    if (champ.options.length <= 1) {
                        alert('Il faut conserver au moins une option.');
                        return;
                    }

                    champ.options.splice(index, 1);

                    marquerModification();
                    rendreProprietes();
                    actualiserChampSelectionne();
                });
            });

        document.getElementById('ajouter-option')
            .addEventListener('click', () => {
                champ.options.push(
                    'Option ' + (champ.options.length + 1)
                );

                marquerModification();
                rendreProprietes();
                actualiserChampSelectionne();
            });
    }

    document.getElementById('supprimer-champ')
        .addEventListener('click', () => {
            supprimerChamp(champSelectionne);
        });
}

function actualiserChampSelectionne() {
    const index = champSelectionne;

    if (index === null) {
        return;
    }

    const carte = listeChamps.querySelector(
        `[data-index="${index}"]`
    );

    if (!carte) {
        rendreChamps();
        return;
    }

    const nouvelleCarte = creerCarteTemporaire(index);
    carte.replaceWith(nouvelleCarte);
}

function creerCarteTemporaire(index) {
    const temporaire = document.createElement('div');

    rendreChamps();

    return listeChamps.querySelector(`[data-index="${index}"]`);
}

/* Ajout des champs */

document.querySelectorAll('.element-disponible')
    .forEach(bouton => {
        bouton.addEventListener('click', () => {
            const type = bouton.dataset.type;

            if (!definitions[type]) {
                return;
            }

            if (champs.length >= 100) {
                alert('Maximum 100 champs par formulaire.');
                return;
            }

            champs.push(nouveauChamp(type));

            champSelectionne = champs.length - 1;

            marquerModification();
            rendreChamps();
            rendreProprietes();
        });
    });

/* Déplacement Drag & Drop */

new Sortable(listeChamps, {
    animation: 180,
    handle: '.poignee',

    onEnd: evenement => {
        const deplace = champs.splice(evenement.oldIndex, 1)[0];

        champs.splice(evenement.newIndex, 0, deplace);

        champSelectionne = evenement.newIndex;

        marquerModification();
        rendreChamps();
        rendreProprietes();
    },
});

/* Sauvegarde */

async function sauvegarderFormulaire() {
    if (sauvegardeEnCours) {
        return;
    }

    if (!modificationsEnAttente) {
        return;
    }

    sauvegardeEnCours = true;

    etatSauvegarde.textContent = 'Enregistrement...';
    boutonSauvegarder.disabled = true;

    try {
        const reponse = await fetch('enregistrer-structure.php', {
            method: 'POST',

            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': configuration.csrf,
            },

            body: JSON.stringify({
                formulaire_id: configuration.id,
                champs,
            }),
        });

        const resultat = await reponse.json();

        if (!reponse.ok || !resultat.succes) {
            throw new Error(
                resultat.message || 'Erreur de sauvegarde.'
            );
        }

        modificationsEnAttente = false;

        etatSauvegarde.textContent = 'Toutes les modifications sont enregistrées.';

    } catch (erreur) {
        etatSauvegarde.textContent = erreur.message;
    } finally {
        sauvegardeEnCours = false;
        boutonSauvegarder.disabled = false;
    }
}

boutonSauvegarder.addEventListener(
    'click',
    sauvegarderFormulaire
);

/* Alerte avant de quitter */

window.addEventListener('beforeunload', evenement => {
    if (modificationsEnAttente) {
        evenement.preventDefault();
        evenement.returnValue = '';
    }
});

/* Initialisation */

rendreChamps();
rendreProprietes();

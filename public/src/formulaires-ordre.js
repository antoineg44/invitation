'use strict';

const listeQuestions = document.getElementById('liste-questions');
const formulaireOrdre = document.getElementById('enregistrer-ordre');
let questionDeplacee = null;
let ordreInitial = '';

function effacerIndicateurs() {
    listeQuestions.querySelectorAll('.question-ordonnable').forEach((question) => {
        question.classList.remove('depot-avant', 'depot-apres');
    });
}

listeQuestions.querySelectorAll('.question-ordonnable').forEach((question) => {
    const poignee = question.querySelector('.poignee-question');
    poignee.hidden = false;
    poignee.addEventListener('dragstart', (evenement) => {
        questionDeplacee = question;
        ordreInitial = Array.from(listeQuestions.children, (element) => element.dataset.champId).join(',');
        evenement.dataTransfer.effectAllowed = 'move';
        evenement.dataTransfer.setData('text/plain', question.dataset.champId);
    });
    poignee.addEventListener('dragend', () => {
        questionDeplacee = null;
        effacerIndicateurs();
    });
    question.addEventListener('dragover', (evenement) => {
        if (!questionDeplacee || questionDeplacee === question) {
            return;
        }
        evenement.preventDefault();
        evenement.dataTransfer.dropEffect = 'move';
        effacerIndicateurs();
        const apres = evenement.clientY >= question.getBoundingClientRect().top + question.offsetHeight / 2;
        question.classList.add(apres ? 'depot-apres' : 'depot-avant');
    });
    question.addEventListener('drop', (evenement) => {
        if (!questionDeplacee || questionDeplacee === question) {
            return;
        }
        evenement.preventDefault();
        const apres = evenement.clientY >= question.getBoundingClientRect().top + question.offsetHeight / 2;
        listeQuestions.insertBefore(questionDeplacee, apres ? question.nextSibling : question);
        effacerIndicateurs();
        const ordre = Array.from(listeQuestions.children, (element) => element.dataset.champId);
        if (ordre.join(',') === ordreInitial) {
            return;
        }
        ordre.forEach((id) => {
            const champ = document.createElement('input');
            champ.type = 'hidden';
            champ.name = 'ordre[]';
            champ.value = id;
            formulaireOrdre.append(champ);
        });
        formulaireOrdre.requestSubmit();
    });
});

(() => {
    const latitude = document.getElementById('latitude');
    const longitude = document.getElementById('longitude');
    const etat = document.getElementById('carte-etat');
    const effacer = document.getElementById('effacer-coordonnees');

    if (typeof L === 'undefined') {
        return;
    }

    const format = /^[+-]?[0-9]{1,3}(?:\.[0-9]{1,7})?$/;
    function lireCoordonnee(champ, limite) {
        const valeur = champ.value.trim().replace(',', '.');
        if (!format.test(valeur)) {
            return null;
        }
        const nombre = Number(valeur);
        return Math.abs(nombre) <= limite ? nombre : null;
    }

    const latInitiale = lireCoordonnee(latitude, 90);
    const lonInitiale = lireCoordonnee(longitude, 180);
    const positionInitiale = latInitiale !== null && lonInitiale !== null
        ? [latInitiale, lonInitiale]
        : [20, 0];
    const carte = L.map('carte').setView(positionInitiale, latInitiale !== null && lonInitiale !== null ? 13 : 2);
    const tuiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">contributeurs OpenStreetMap</a>',
    }).addTo(carte);
    etat.hidden = true;
    tuiles.on('tileerror', () => {
        etat.textContent = 'Certaines tuiles de la carte sont indisponibles. Vous pouvez saisir les coordonnées manuellement.';
        etat.hidden = false;
    });

    let marqueur = null;
    function actualiserMarqueur(recentrer) {
        const lat = lireCoordonnee(latitude, 90);
        const lon = lireCoordonnee(longitude, 180);
        if (lat === null || lon === null) {
            if (marqueur) {
                carte.removeLayer(marqueur);
                marqueur = null;
            }
            return;
        }
        if (marqueur) {
            marqueur.setLatLng([lat, lon]);
        } else {
            marqueur = L.circleMarker([lat, lon], { radius: 8 }).addTo(carte);
        }
        if (recentrer) {
            carte.setView([lat, lon], 13);
        }
    }

    actualiserMarqueur(false);
    latitude.addEventListener('change', () => actualiserMarqueur(true));
    longitude.addEventListener('change', () => actualiserMarqueur(true));
    carte.on('click', (evenement) => {
        const position = evenement.latlng.wrap();
        latitude.value = position.lat.toFixed(7);
        longitude.value = position.lng.toFixed(7);
        actualiserMarqueur(false);
    });
    effacer.hidden = false;
    effacer.addEventListener('click', () => {
        latitude.value = '';
        longitude.value = '';
        actualiserMarqueur(false);
        latitude.focus();
    });
})();

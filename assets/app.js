import './styles/app.css';

// jQuery et jQuery UI viennent du template (scripts "defer" dans base.html.twig).
const $ = window.jQuery;
const all = (selector, root = document) => [...root.querySelectorAll(selector)];
const one = (selector, root = document) => root.querySelector(selector);

const lang = document.documentElement.lang;
const texts = JSON.parse(one('#translations').textContent);
const pluralRules = new Intl.PluralRules(lang);
// samples : [[nombre, texte], ...], voir LocaleExtension::getPluralSamples().
const plural = (samples, count) => {
    const form = pluralRules.select(count);
    const [number, text] = samples.find(([n]) => n === count) ?? samples.find(([n]) => pluralRules.select(n) === form) ?? samples.at(-1);
    return text.replace(number, count);
};

const store = {
    get(key, fallback) {
        try { return JSON.parse(localStorage.getItem(key)) ?? fallback; } catch { return fallback; }
    },
    set(key, value) {
        try { localStorage.setItem(key, JSON.stringify(value)); } catch { /* stockage indisponible */ }
    },
};

/* ---------- Message temporaire ---------- */
let toastTimer;
function toast(message) {
    const element = one('[data-toast]');
    element.textContent = message;
    element.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => element.classList.remove('is-visible'), 3500);
}

/* ---------- Favoris ---------- */
const favorites = new Set(store.get('favorites', []));
const favoriteButtons = all('[data-favorite]');
// Un logement peut apparaître dans plusieurs rangées : on met à jour tous ses cœurs.
const renderFavorites = () => favoriteButtons.forEach((button) => {
    const active = favorites.has(button.dataset.favorite);
    const label = one('span', button);
    button.setAttribute('aria-pressed', active);
    if (label) label.textContent = active ? texts.saved : texts.save;
});
favoriteButtons.forEach((button) => button.addEventListener('click', () => {
    const id = button.dataset.favorite;
    favorites.has(id) ? favorites.delete(id) : favorites.add(id);
    store.set('favorites', [...favorites]);
    renderFavorites();
}));
renderFavorites();

/* ---------- Page Favoris ---------- */
const favoritesPage = one('[data-favorites-page]');
if (favoritesPage) {
    const showFavorites = () => {
        const cards = all('[data-listing]', favoritesPage);
        cards.forEach((card) => { card.hidden = !favorites.has(one('[data-favorite]', card).dataset.favorite); });
        one('[data-empty]', favoritesPage).hidden = cards.some((card) => !card.hidden);
    };
    favoritesPage.addEventListener('click', (event) => {
        if (event.target.closest('[data-favorite]')) showFavorites();
    });
    showFavorites();
}

/* ---------- Carrousel des cartes ---------- */
all('[data-carousel]').forEach((carousel) => {
    const track = one('[data-carousel-track]', carousel);
    const previous = one('[data-carousel-prev]', carousel);
    const next = one('[data-carousel-next]', carousel);
    const dots = all('.carousel-dots span', carousel);
    const move = (direction) => track.scrollBy({ left: direction * track.clientWidth, behavior: 'smooth' });

    previous.addEventListener('click', () => move(-1));
    next.addEventListener('click', () => move(1));
    track.addEventListener('scroll', () => {
        if (!track.clientWidth) return;
        const index = Math.round(track.scrollLeft / track.clientWidth);
        dots.forEach((dot, i) => dot.classList.toggle('is-active', i === index));
        previous.hidden = index === 0;
        next.hidden = index === dots.length - 1;
    }, { passive: true });
});

/* ---------- Rangées de l'accueil ---------- */
all('[data-row]').forEach((row) => {
    const track = one('[data-row-track]', row);
    const previous = one('[data-row-prev]', row);
    const next = one('[data-row-next]', row);
    const move = (direction) => track.scrollBy({ left: direction * track.clientWidth * 0.8, behavior: 'smooth' });
    const update = () => {
        const max = track.scrollWidth - track.clientWidth;
        one('[data-row-arrows]', row).hidden = max <= 1;
        previous.disabled = track.scrollLeft <= 1;
        next.disabled = track.scrollLeft >= max - 1;
    };
    previous.addEventListener('click', () => move(-1));
    next.addEventListener('click', () => move(1));
    track.addEventListener('scroll', update, { passive: true });
    new ResizeObserver(update).observe(track);
});

/* ---------- Dates et voyageurs (conservés entre l'accueil et la fiche) ---------- */
const trip = store.get('trip', {});
const checkin = one('[data-checkin]');
const checkout = one('[data-checkout]');
const guestsSelect = one('[data-guests-select]');
const DATE_FORMAT = 'dd/mm/yy';

const addDays = (date, days) => new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);
const saveTrip = () => store.set('trip', {
    checkin: checkin.value,
    checkout: checkout.value,
    guests: guestsSelect.value,
});

// Périodes [début, fin[ au format AAAA-MM-JJ : l'ordre du texte est celui des dates.
const isoDate = (date) => $.datepicker.formatDate('yy-mm-dd', date);
const unavailable = JSON.parse(one('[data-booking]')?.dataset.unavailable ?? '[]');

if (checkin && checkout && guestsSelect) {
    const today = addDays(new Date(), 0);
    const options = {
        dateFormat: DATE_FORMAT,
        firstDay: 1,
        prevText: texts.previous,
        nextText: texts.next,
        ...texts.calendar,
        showMonthAfterYear: 'zh' === lang,
        yearSuffix: 'zh' === lang ? '年' : '',
    };
    const syncCheckout = () => {
        const start = $(checkin).datepicker('getDate');
        // Changer minDate repousse aussi un départ devenu antérieur à l'arrivée.
        $(checkout).datepicker('option', 'minDate', addDays(start ?? today, 1));
        // Le séjour ne peut pas dépasser le début de la prochaine période indisponible.
        const limit = start && unavailable.map(([from]) => from).filter((from) => from > isoDate(start)).sort()[0];
        $(checkout).datepicker('option', 'maxDate', limit ? $.datepicker.parseDate('yy-mm-dd', limit) : null);
    };
    const changed = () => {
        saveTrip();
        updateTotal();
    };

    $(checkin).datepicker({ ...options, minDate: today, beforeShowDay: (date) => [!unavailable.some(([from, to]) => from <= isoDate(date) && isoDate(date) < to)], onSelect() { syncCheckout(); changed(); } });
    $(checkout).datepicker({ ...options, minDate: addDays(today, 1), onSelect: changed });

    // On ignore un séjour mémorisé dont l'arrivée est passée.
    try {
        if (trip.checkin && $.datepicker.parseDate(DATE_FORMAT, trip.checkin) >= today) {
            $(checkin).datepicker('setDate', trip.checkin);
            syncCheckout();
            if (trip.checkout) $(checkout).datepicker('setDate', trip.checkout);
        }
    } catch { /* date mémorisée illisible */ }

    if (trip.guests && one(`option[value="${Number(trip.guests)}"]`, guestsSelect)) guestsSelect.value = trip.guests;
    guestsSelect.addEventListener('change', changed);
    updateTotal();
}

/* ---------- Total de la réservation ---------- */
// Le serveur calcule le prix : saisons, frais et disponibilité.
async function updateTotal() {
    const form = one('[data-booking]');
    if (!form) return;

    const total = one('[data-booking-total]');
    const stay = new URLSearchParams(new FormData(form)).toString();
    const complete = Boolean(checkin.value && checkout.value);
    form.dataset.stay = stay;
    total.hidden = true;
    one('[data-booking-hint]').hidden = complete;
    if (!complete) return;

    const response = await fetch(`${form.dataset.quote}?${stay}`).catch(() => null);
    // Une réponse lente ne doit pas remplacer celle d'un choix plus récent.
    if (!response?.ok || form.dataset.stay !== stay) return;
    const html = await response.text();
    if (form.dataset.stay !== stay) return;
    total.innerHTML = html;
    total.hidden = false;
}

one('[data-booking]')?.addEventListener('submit', (event) => {
    if (checkin.value && checkout.value) return; // dates choisies : on passe à « Confirmer et payer »
    event.preventDefault();
    (checkin.value ? checkout : checkin).focus();
});

// Un double clic n'envoie le formulaire qu'une fois.
all('[data-checkout-form], [data-pay-form]').forEach((form) => {
    const button = one('button', form);
    form.addEventListener('submit', () => { button.disabled = true; });
    // Retour arrière depuis la page de paiement.
    window.addEventListener('pageshow', () => { button.disabled = false; });
});

/* ---------- Recherche et catégories ---------- */
const search = one('[data-search]');
if (search) {
    const results = one('[data-results]');
    const sections = one('[data-home-sections]');
    const cards = all('[data-listing]', results);
    const categories = all('[data-category]');
    const normalize = (text) => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().trim();
    let category = '';

    const filter = () => {
        const place = normalize(search.elements.place.value);
        const guests = Number(guestsSelect.value);
        const active = Boolean(place || category || guests > 1 || (checkin.value && checkout.value));
        const start = $(checkin).datepicker('getDate');
        const end = $(checkout).datepicker('getDate');
        const isFree = (card) => !start || !end
            || !JSON.parse(card.dataset.unavailable).some(([from, to]) => from < isoDate(end) && isoDate(start) < to);
        results.hidden = !active;
        sections.hidden = active;
        let count = 0;
        cards.forEach((card) => {
            const visible = normalize(card.dataset.place).includes(place)
                && Number(card.dataset.guests) >= guests
                && isFree(card)
                && (!category || card.dataset.categories.split(' ').includes(category));
            card.hidden = !visible;
            if (visible) count += 1;
        });
        one('[data-empty]').hidden = count > 0;
        one('[data-results-head]').hidden = count === 0;
        one('[data-count]').textContent = plural(texts.listings, count);
    };
    const selectCategory = (value) => {
        category = value;
        categories.forEach((button) => {
            const active = button.dataset.category === value;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active);
        });
        filter();
    };

    categories.forEach((button) => button.addEventListener('click', () => selectCategory(button.dataset.category)));
    search.addEventListener('submit', (event) => { event.preventDefault(); filter(); });
    all('[data-reset]').forEach((button) => button.addEventListener('click', () => {
        search.elements.place.value = '';
        guestsSelect.value = '1';
        [checkin, checkout].forEach((input) => $(input).datepicker('setDate', null));
        saveTrip();
        history.replaceState(null, '', location.pathname);
        selectCategory('');
    }));

    // Liens « destination » : /?destination=Nice
    const destination = new URLSearchParams(location.search).get('destination');
    if (destination) {
        search.elements.place.value = destination;
        guestsSelect.value = '1';
        filter();
    }
}

/* ---------- Messages ---------- */
const messages = one('[data-messages]');
if (messages) messages.scrollTop = messages.scrollHeight;

/* ---------- Ordre des photos ---------- */
// Le glisser natif ne marche pas sur un écran tactile ni au clavier : chaque photo a aussi deux boutons.
function makeSortable(list, labels, moved) {
    let dragged = null;
    const items = () => [...list.children];
    const place = (item, index) => {
        const others = items().filter((other) => other !== item);
        list.insertBefore(item, others[index] ?? null);
        refresh();
        moved(items());
    };
    const refresh = () => items().forEach((item, index, { length }) => {
        const name = one('img', item).alt;
        let moves = one('.photo-moves', item);
        if (!moves) {
            item.draggable = true;
            one('img', item).draggable = false;
            moves = document.createElement('div');
            moves.className = 'photo-moves';
            [['←', labels.before, -1], ['→', labels.after, 1]].forEach(([text, label, step]) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = text;
                button.setAttribute('aria-label', label.replace('{name}', name));
                button.addEventListener('click', () => {
                    place(item, items().indexOf(item) + step);
                    (button.disabled ? one('button:not(:disabled)', moves) : button)?.focus();
                });
                moves.append(button);
            });
            item.append(moves);
        }
        moves.firstChild.disabled = index === 0;
        moves.lastChild.disabled = index === length - 1;
    });
    list.addEventListener('dragstart', (event) => {
        dragged = items().find((item) => item.contains(event.target)) ?? null;
        dragged?.classList.add('is-dragged');
        event.dataTransfer.effectAllowed = 'move';
    });
    list.addEventListener('dragover', (event) => {
        const target = items().find((item) => item.contains(event.target));
        if (!dragged) return;
        event.preventDefault();
        if (target && target !== dragged) {
            const index = items().indexOf(target);
            list.insertBefore(dragged, items().indexOf(dragged) < index ? target.nextSibling : target);
        }
    });
    list.addEventListener('drop', (event) => { if (dragged) event.preventDefault(); });
    list.addEventListener('dragend', () => {
        dragged?.classList.remove('is-dragged');
        dragged = null;
        refresh();
        moved(items());
    });
    refresh();
    return refresh;
}

// Photos enregistrées : la première devient la photo principale.
all('[data-sortable]').forEach((list) => makeSortable(list, list.dataset, ([first]) => { one('[name="cover"]', first).checked = true; }));

/* ---------- Dépôt de photos ---------- */
all('[data-dropzone]').forEach((zone) => {
    const TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    const MAX_BYTES = 15_000_000;
    const input = one('input[type="file"]', zone);
    const area = one('[data-dropzone-area]', zone);
    const list = one('[data-dropzone-list]', zone);
    const error = one('[data-dropzone-error]', zone);
    let files = [];

    // Le formulaire envoie toujours le contenu du champ : la liste y est recopiée.
    const send = () => {
        const transfer = new DataTransfer();
        files.forEach(({ file }) => transfer.items.add(file));
        input.files = transfer.files;
    };
    const update = () => {
        send();
        list.replaceChildren(...files.map((item) => {
            const row = document.createElement('li');
            row.item = item;
            const image = document.createElement('img');
            const button = document.createElement('button');
            image.src = item.url;
            image.alt = item.file.name;
            button.type = 'button';
            button.textContent = '×';
            button.dataset.remove = '';
            button.setAttribute('aria-label', zone.dataset.remove.replace('{name}', item.file.name));
            button.addEventListener('click', () => {
                const index = files.indexOf(item);
                files.splice(index, 1);
                URL.revokeObjectURL(item.url);
                error.hidden = true;
                update();
                (all('[data-remove]', list)[Math.min(index, files.length - 1)] ?? input).focus();
            });
            row.append(image, button);
            return row;
        }));
        sort();
    };
    const sort = makeSortable(list, zone.dataset, (rows) => {
        files = rows.map((row) => row.item);
        send();
    });

    const add = (added) => {
        const messages = [];
        // Les photos déjà enregistrées comptent, sauf celles que l'hôte supprime.
        const saved = all('[name="cover"]', input.form).length - all('[name="removed[]"]:checked', input.form).length;
        for (const file of added) {
            if (files.some((item) => item.file.name === file.name && item.file.size === file.size && item.file.lastModified === file.lastModified)) continue;
            if (!TYPES.includes(file.type) || file.size > MAX_BYTES) {
                messages.push(zone.dataset.refused.replace('{name}', file.name));
            } else if (saved + files.length >= Number(zone.dataset.max)) {
                messages.push(zone.dataset.full);
                break;
            } else {
                files.push({ file, url: URL.createObjectURL(file) });
            }
        }
        error.textContent = messages.join(' ');
        error.hidden = !messages.length;
        update();
    };

    zone.classList.add('is-enhanced');
    input.addEventListener('change', () => add([...input.files]));
    const hasFiles = (event) => event.dataTransfer?.types.includes('Files');
    // Une photo lâchée à côté de la zone remplacerait la page, et l'hôte perdrait son formulaire.
    ['dragover', 'drop'].forEach((type) => window.addEventListener(type, (event) => { if (hasFiles(event)) event.preventDefault(); }));
    ['dragenter', 'dragover'].forEach((type) => area.addEventListener(type, (event) => { if (hasFiles(event)) area.classList.add('is-over'); }));
    area.addEventListener('dragleave', (event) => { if (!area.contains(event.relatedTarget)) area.classList.remove('is-over'); });
    area.addEventListener('drop', (event) => {
        event.preventDefault();
        area.classList.remove('is-over');
        add([...event.dataTransfer.files]);
    });
});

/* ---------- Divers ---------- */
all('[data-demo-action]').forEach((button) => button.addEventListener('click', () => toast(button.dataset.demoAction)));

all('[data-toggle-password]').forEach((button) => button.addEventListener('click', () => {
    const input = document.getElementById(button.dataset.togglePassword);
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    button.textContent = show ? texts.hide : texts.show;
}));

// L'hôte fixe ses prix dans la devise du pays du logement.
const priceForm = one('[data-currencies]');
if (priceForm) {
    const currencies = JSON.parse(priceForm.dataset.currencies);
    const limits = JSON.parse(priceForm.dataset.limits);
    const { country, price, week_price: week, cleaning } = priceForm.elements;
    country.addEventListener('change', () => {
        const code = currencies[country.value];
        if (!code) return;
        all('[data-currency]', priceForm).forEach((label) => { label.textContent = code; });
        price.min = week.min = limits[code].min;
        price.max = limits[code].max;
        cleaning.max = limits[code].cleaning;
    });
}

// Espace hôte sur mobile : amène l'onglet actif dans la zone visible du menu défilant.
const activeHostTab = one('.host-nav [aria-current]');
if (activeHostTab) {
    const nav = activeHostTab.parentElement;
    nav.scrollLeft = activeHostTab.offsetLeft - nav.offsetLeft - (nav.clientWidth - activeHostTab.clientWidth) / 2;
}

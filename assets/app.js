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

/* ---------- Divers ---------- */
all('[data-demo-action]').forEach((button) => button.addEventListener('click', () => toast(button.dataset.demoAction)));

all('[data-toggle-password]').forEach((button) => button.addEventListener('click', () => {
    const input = document.getElementById(button.dataset.togglePassword);
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    button.textContent = show ? texts.hide : texts.show;
}));

// Espace hôte sur mobile : amène l'onglet actif dans la zone visible du menu défilant.
const activeHostTab = one('.host-nav [aria-current]');
if (activeHostTab) {
    const nav = activeHostTab.parentElement;
    nav.scrollLeft = activeHostTab.offsetLeft - nav.offsetLeft - (nav.clientWidth - activeHostTab.clientWidth) / 2;
}

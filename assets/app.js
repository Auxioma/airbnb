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
const euros = (amount) => new Intl.NumberFormat(lang, { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 }).format(amount);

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

if (checkin && checkout && guestsSelect) {
    const today = addDays(new Date(), 0);
    const names = (count, format, date) => Array.from({ length: count }, (_, i) => new Intl.DateTimeFormat(lang, format).format(date(i)));
    const monthDate = (i) => new Date(2024, i, 1);
    const dayDate = (i) => new Date(2023, 0, 1 + i); // le 1er janvier 2023 est un dimanche
    const options = {
        dateFormat: DATE_FORMAT,
        firstDay: 1,
        prevText: texts.previous,
        nextText: texts.next,
        monthNames: names(12, { month: 'long' }, monthDate),
        dayNames: names(7, { weekday: 'long' }, dayDate),
        dayNamesMin: names(7, { weekday: 'short' }, dayDate),
    };
    const syncCheckout = () => {
        const start = $(checkin).datepicker('getDate');
        // Changer minDate repousse aussi un départ devenu antérieur à l'arrivée.
        $(checkout).datepicker('option', 'minDate', addDays(start ?? today, 1));
    };
    const changed = () => {
        saveTrip();
        updateTotal();
    };

    $(checkin).datepicker({ ...options, minDate: today, onSelect() { syncCheckout(); changed(); } });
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
    guestsSelect.addEventListener('change', saveTrip);
    updateTotal();
}

/* ---------- Total de la réservation ---------- */
function updateTotal() {
    const form = one('[data-booking]');
    if (!form) return 0;

    const start = $(checkin).datepicker('getDate');
    const end = $(checkout).datepicker('getDate');
    const nights = start && end ? Math.round((end - start) / 86400000) : 0;
    const price = Number(form.dataset.price);

    one('[data-booking-total]').hidden = nights < 1;
    one('[data-booking-hint]').hidden = nights >= 1;
    if (nights >= 1) {
        one('[data-booking-detail]').textContent = `${euros(price)} x ${plural(texts.nights, nights)}`;
        one('[data-booking-sum]').textContent = euros(price * nights);
    }
    return nights;
}

one('[data-booking]')?.addEventListener('submit', (event) => {
    if (updateTotal() >= 1) return; // dates valides : on passe à « Confirmer et payer »
    event.preventDefault();
    (checkin.value ? checkout : checkin).focus();
});

/* ---------- Tunnel « Confirmer et payer » ---------- */
const checkoutForm = one('[data-checkout-form]');
if (checkoutForm) {
    const steps = all('[data-step]', checkoutForm);
    const cardFields = one('[data-card-fields]', checkoutForm);
    let current = 0;
    let reached = 0;

    const summaryOf = (step) => {
        const field = one('[data-summary]:checked', step) ?? one('[data-summary]:not([type="radio"])', step);
        if (!field) return '';
        return field.type === 'radio' ? field.dataset.summary : field.value.trim() || texts.noMessage;
    };
    const showStep = (index, focus = true) => {
        current = index;
        reached = Math.max(reached, index);
        steps.forEach((step, i) => {
            const open = i === current;
            const done = i < reached && !open;
            step.classList.toggle('is-open', open);
            one('[data-step-body]', step).hidden = !open;
            const edit = one('[data-step-edit]', step);
            const summary = one('[data-step-summary]', step);
            if (edit) edit.hidden = !done;
            if (summary) {
                summary.hidden = !done;
                summary.textContent = summaryOf(step);
            }
        });
        if (focus) one('h2', steps[index]).focus();
    };
    const isValid = (step) => all('input, textarea', step).every((field) => field.reportValidity());
    const next = () => { if (isValid(steps[current])) showStep(Math.max(current + 1, reached)); };

    checkoutForm.noValidate = true; // chaque étape est vérifiée séparément
    steps.forEach((step, i) => {
        one('[data-step-next]', step)?.addEventListener('click', next);
        one('[data-step-edit]', step)?.addEventListener('click', () => showStep(i));
    });
    // La touche Entrée valide l'étape en cours, pas toute la réservation.
    checkoutForm.addEventListener('submit', (event) => {
        if (current === steps.length - 1) return;
        event.preventDefault();
        next();
    });

    all('[data-payment]', checkoutForm).forEach((radio) => radio.addEventListener('change', () => {
        const card = radio.value === 'carte';
        cardFields.hidden = !card;
        cardFields.disabled = !card;
        if (!card) all('input', cardFields).forEach((input) => { input.value = ''; });
    }));
    const masks = {
        card: (digits) => digits.slice(0, 16).replace(/(\d{4})(?=\d)/g, '$1 '),
        expiry: (digits) => digits.slice(0, 4).replace(/^(\d{2})(?=\d)/, '$1/'),
    };
    all('[data-mask]', checkoutForm).forEach((input) => input.addEventListener('input', () => {
        if (input.selectionStart !== input.value.length) return; // ne pas déplacer le curseur en pleine correction
        input.value = masks[input.dataset.mask](input.value.replace(/\D/g, ''));
    }));

    showStep(0, false);
}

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
        const active = Boolean(place || category || guests > 1);
        results.hidden = !active;
        sections.hidden = active;
        let count = 0;
        cards.forEach((card) => {
            const visible = normalize(card.dataset.place).includes(place)
                && Number(card.dataset.guests) >= guests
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

/* ---------- Messages (démo : rien n'est envoyé ni conservé) ---------- */
all('[data-thread-button]').forEach((button) => button.addEventListener('click', () => {
    all('[data-thread-button]').forEach((other) => other.setAttribute('aria-pressed', other === button));
    all('[data-thread]').forEach((thread) => { thread.hidden = thread.dataset.thread !== button.dataset.threadButton; });
}));
all('[data-message-form]').forEach((form) => form.addEventListener('submit', (event) => {
    event.preventDefault();
    const input = one('input', form);
    const text = input.value.trim();
    if (!text) return;
    const bubble = document.createElement('p');
    bubble.className = 'bubble bubble--mine';
    bubble.textContent = text;
    const list = one('[data-messages]', form.parentElement);
    list.append(bubble);
    list.scrollTop = list.scrollHeight;
    input.value = '';
}));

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

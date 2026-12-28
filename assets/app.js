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
        zone.dispatchEvent(new Event('photos', { bubbles: true }));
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

/* ---------- Recherche d'adresse ---------- */
// Une aide seulement : sans résultat ou sans réseau, l'hôte écrit son adresse et continue.
const addressSearch = one('[data-address-search]');
if (addressSearch) {
    const form = addressSearch.closest('form');
    const { street, postal, city, country } = form.elements;
    const create = (tag, className, attributes = {}) => {
        const element = document.createElement(tag);
        element.className = className;
        Object.entries(attributes).forEach(([name, value]) => element.setAttribute(name, value));
        return element;
    };
    const box = create('div', 'address-search');
    const panel = create('div', 'address-search__panel', { hidden: '' });
    const list = create('ul', '', { role: 'listbox', id: 'street-options', 'aria-label': street.labels[0].textContent });
    const source = create('p', 'address-search__source', { translate: 'no' });
    const status = create('p', 'field-hint', { role: 'status' });
    let session = crypto.randomUUID();
    let timer;
    let request;
    let active = -1;

    source.textContent = 'Google Maps';
    panel.append(list, source);
    street.before(box);
    box.append(street, panel);
    box.after(status);
    Object.entries({ autocomplete: 'off', role: 'combobox', 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': list.id }).forEach(([name, value]) => street.setAttribute(name, value));

    const options = () => [...list.children];
    const close = () => {
        panel.hidden = true;
        active = -1;
        street.setAttribute('aria-expanded', 'false');
        street.removeAttribute('aria-activedescendant');
    };
    const highlight = (index) => {
        active = index;
        options().forEach((option, i) => option.setAttribute('aria-selected', i === index));
        street.setAttribute('aria-activedescendant', options()[index].id);
        options()[index].scrollIntoView({ block: 'nearest' });
    };
    const ask = async (values) => {
        clearTimeout(timer);
        request?.abort();
        const current = request = new AbortController();
        const response = await fetch(addressSearch.dataset.url, { method: 'POST', signal: current.signal, body: new URLSearchParams({ ...values, session, _csrf_token: form.elements._csrf_token.value }) });
        if (!response.ok) throw new Error(response.status);
        return response.json();
    };
    const fill = (address) => {
        street.value = address.street || street.value;
        postal.value = address.postal;
        city.value = address.city;
        if ([...country.options].some((option) => option.value === address.country)) country.value = address.country;
        country.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const choose = async (option) => {
        // Le nom reste si Google ne donne pas le détail.
        street.value = option.dataset.name;
        close();
        try {
            const { address } = await ask({ id: option.dataset.id });
            if (address) fill(address);
        } catch { /* l'hôte complète les autres champs */ }
        session = crypto.randomUUID();
    };
    const search = async () => {
        try {
            const { suggestions } = await ask({ text: street.value, country: country.value });
            list.replaceChildren(...suggestions.map((suggestion, i) => {
                const option = create('li', '', { role: 'option', id: `street-option-${i}`, 'aria-selected': 'false' });
                const details = document.createElement('small');
                option.dataset.id = suggestion.id;
                option.dataset.name = suggestion.name;
                details.textContent = suggestion.details;
                option.append(suggestion.name, details);
                return option;
            }));
            active = -1;
            panel.hidden = !suggestions.length || document.activeElement !== street;
            street.setAttribute('aria-expanded', !panel.hidden);
            status.textContent = suggestions.length ? '' : addressSearch.dataset.empty;
        } catch (error) {
            if (error.name !== 'AbortError') close();
        }
    };
    street.addEventListener('input', () => {
        clearTimeout(timer);
        request?.abort();
        status.textContent = '';
        if (street.value.trim().length < 3) close();
        else timer = setTimeout(search, 300);
    });
    street.addEventListener('keydown', (event) => {
        if (panel.hidden) return;
        const count = options().length;
        if (event.key === 'ArrowDown') highlight((active + 1) % count);
        else if (event.key === 'ArrowUp') highlight((active <= 0 ? count : active) - 1);
        else if (event.key === 'Enter' && active >= 0) choose(options()[active]);
        else if (event.key === 'Escape') close();
        else return;
        event.preventDefault();
    });
    street.addEventListener('blur', close);
    // Sans cela, le champ perd le focus et la liste se ferme avant le clic.
    panel.addEventListener('mousedown', (event) => event.preventDefault());
    list.addEventListener('click', (event) => {
        const option = event.target.closest('li');
        if (option) choose(option);
    });

    if (navigator.geolocation) {
        const locate = create('button', 'address-search__locate', { type: 'button', 'aria-label': addressSearch.dataset.locate, title: addressSearch.dataset.locate });
        locate.append(create('i', 'las la-crosshairs', { 'aria-hidden': 'true' }));
        street.after(locate);
        box.classList.add('has-locate');
        locate.addEventListener('click', async () => {
            locate.disabled = true;
            status.textContent = '';
            try {
                const { coords } = await new Promise((resolve, reject) => navigator.geolocation.getCurrentPosition(resolve, reject, { enableHighAccuracy: true, timeout: 10000 }));
                const { address } = await ask({ latitude: coords.latitude, longitude: coords.longitude });
                if (address) fill(address);
                status.textContent = address ? addressSearch.dataset.check : addressSearch.dataset.empty;
            } catch {
                status.textContent = addressSearch.dataset.unavailable;
            }
            locate.disabled = false;
        });
    }
}

/* ---------- Création d'une annonce, une étape à la fois ---------- */
// IndexedDB garde aussi les photos, ce que localStorage ne permet pas.
const drafts = {
    async run(mode, action) {
        const db = await new Promise((resolve, reject) => {
            const request = indexedDB.open('worliva', 1);
            request.onupgradeneeded = () => request.result.createObjectStore('drafts');
            request.onsuccess = () => resolve(request.result);
            request.onerror = () => reject(request.error);
        });
        try {
            return await new Promise((resolve, reject) => {
                const transaction = db.transaction('drafts', mode);
                const request = action(transaction.objectStore('drafts'));
                transaction.oncomplete = () => resolve(request.result);
                transaction.onabort = transaction.onerror = () => reject(transaction.error);
            });
        } finally {
            db.close();
        }
    },
    get(key) { return this.run('readonly', (store) => store.get(key)); },
    set(key, value) { return this.run('readwrite', (store) => store.put(value, key)); },
    // Les clés d'un compte sont son identifiant et "identifiant:photos".
    remove(user) { return this.run('readwrite', (store) => store.delete(IDBKeyRange.bound(user, `${user}:photos`))); },
};

const created = one('[data-listing-created]');
if (created) drafts.remove(created.dataset.listingCreated).catch(() => {});

const wizard = one('[data-wizard]');
if (wizard) {
    const user = wizard.dataset.wizard;
    const steps = all('[data-step]', wizard);
    const next = one('[data-wizard-next]', wizard);
    const back = one('[data-wizard-back]', wizard);
    const exit = one('[data-wizard-exit]');
    const photos = one('#photos', wizard);
    const { price, week_price: week, minimum, maximum, country, title } = wizard.elements;
    const failed = steps.findIndex((step) => one('[aria-invalid]', step));
    const controls = (step) => all('input, select, textarea', step);
    let current = 0;
    let resumeAt = 0;
    let ready = false;
    let writing = Promise.resolve();

    const write = (key, value) => { writing = writing.catch(() => {}).then(() => drafts.set(key, value)); return writing; };
    const save = () => {
        const values = {};
        for (const [name, value] of new FormData(wizard)) {
            if (typeof value === 'string' && name !== '_csrf_token') (values[name] ??= []).push(value);
        }
        return write(user, { values, step: current || resumeAt });
    };
    const restore = (values) => controls(wizard).forEach((control) => {
        const saved = values[control.name] ?? [];
        if (control.type === 'file' || control.type === 'hidden') return;
        if (['radio', 'checkbox'].includes(control.type)) {
            control.checked = saved.includes(control.value);
        } else if (saved.length && (control.type !== 'select-one' || [...control.options].some((option) => option.value === saved[0]))) {
            control.value = saved[0];
        }
    });

    const refreshCounters = () => all('[data-count]', wizard).forEach((button) => {
        const input = one('input', button.parentElement);
        button.disabled = Number(button.dataset.count) < 0 ? Number(input.value) <= Number(input.min) : Number(input.value) >= Number(input.max);
    });
    all('[data-count]', wizard).forEach((button) => button.addEventListener('click', () => {
        const input = one('input', button.parentElement);
        input[Number(button.dataset.count) < 0 ? 'stepDown' : 'stepUp']();
        input.dispatchEvent(new Event('change', { bubbles: true }));
        if (button.disabled) one('button:not(:disabled)', button.parentElement).focus();
    }));

    // Les mêmes règles que le serveur, pour signaler l'erreur dans son étape.
    const findInvalid = (step) => {
        week.max = price.value ? price.value * 7 - 1 : '';
        maximum.min = minimum.value || 1;
        photos.setCustomValidity(photos.files.length < Number(wizard.dataset.photoCount) ? wizard.dataset.photos : '');
        return controls(step).find((control) => !control.validity.valid);
    };

    const review = () => {
        const fill = (name, text) => { one(`[data-review="${name}"]`, wizard).textContent = text; };
        const type = one('[name="type"]:checked', wizard);
        const amount = one('[data-review="price"]', wizard);
        const currency = JSON.parse(wizard.dataset.currencies)[country.value] ?? 'EUR';
        one('[data-review="photo"]', wizard).src = one('[data-dropzone-list] img', wizard)?.src ?? '';
        fill('title', title.value);
        fill('place', [type && one('span', type.parentElement).textContent, wizard.elements.city.value, country.selectedOptions[0]?.text].filter(Boolean).join(' · '));
        fill('price', amount.dataset.text.replace('{price}', new Intl.NumberFormat(lang, { style: 'currency', currency, maximumFractionDigits: 0 }).format(price.value)));

        const list = one('[data-review-list]', wizard);
        list.replaceChildren(...steps.slice(0, -1).flatMap((step, index) => {
            const answers = controls(step).flatMap((control) => {
                if (control.type === 'file') return [String(control.files.length)];
                if (['radio', 'checkbox'].includes(control.type)) return control.checked ? [one('span', control.parentElement).firstChild.textContent] : [];
                const text = control.type === 'select-one' ? control.selectedOptions[0]?.text : control.value.trim();
                const label = control.labels[0].textContent;
                return text ? [`${label} : ${text.length > 140 ? `${text.slice(0, 140)}…` : text}`] : [];
            });
            if (!answers.length) return [];
            const name = document.createElement('dt');
            const value = document.createElement('dd');
            const edit = document.createElement('button');
            name.textContent = one('h2', step).textContent;
            value.textContent = answers.join(' · ');
            edit.type = 'button';
            edit.textContent = list.dataset.edit;
            edit.setAttribute('aria-label', `${list.dataset.edit} : ${name.textContent}`);
            edit.addEventListener('click', () => go(index));
            const row = document.createElement('div');
            row.append(name, value, edit);
            return [row];
        }));
    };

    const show = (index, push = true) => {
        current = index;
        const step = steps[index];
        steps.forEach((other) => other.classList.toggle('is-current', other === step));
        back.hidden = index === 0;
        const last = index === steps.length - 1;
        next.textContent = last ? wizard.dataset.publish : index ? wizard.dataset.next : resumeAt ? wizard.dataset.resume : wizard.dataset.start;
        const phase = Number(step.dataset.phase ?? 0);
        all('.wizard__progress span', wizard).forEach((bar, i) => {
            const group = steps.filter((other) => Number(other.dataset.phase) === i + 1);
            bar.style.setProperty('--done', phase > i + 1 ? 1 : phase === i + 1 ? (group.indexOf(step) + 1) / group.length : 0);
        });
        if (last) review();
        if (push) {
            history.pushState({ step: index }, '');
            const heading = one('h1, h2', step);
            heading.tabIndex = -1;
            heading.focus({ preventScroll: true });
            window.scrollTo(0, 0);
        }
    };
    const go = (index) => {
        show(index);
        save().catch(() => {});
    };

    wizard.noValidate = true;
    wizard.addEventListener('submit', (event) => {
        const last = current === steps.length - 1;
        if (current === 0 && resumeAt) {
            event.preventDefault();
            go(resumeAt);
            return;
        }
        // À la fin, un retour en arrière a pu vider un champ d'une autre étape.
        const index = last ? steps.findIndex(findInvalid) : findInvalid(steps[current]) ? current : -1;
        if (index >= 0) {
            event.preventDefault();
            if (index !== current) show(index);
            findInvalid(steps[index]).reportValidity();
        } else if (!last) {
            event.preventDefault();
            go(current + 1);
        } else {
            next.disabled = true;
        }
    });
    // La page rendue par le bouton "retour" du navigateur garde l'état du bouton.
    window.addEventListener('pageshow', () => { next.disabled = false; });
    window.addEventListener('popstate', (event) => show(event.state?.step ?? 0, false));
    back.addEventListener('click', () => go(current - 1));
    title.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            wizard.requestSubmit(next);
        }
    });
    // Un titre collé peut contenir des retours à la ligne.
    title.addEventListener('input', () => { if (/[\r\n]/.test(title.value)) title.value = title.value.replace(/[\r\n]+/g, ' '); });
    wizard.addEventListener('change', () => {
        refreshCounters();
        if (ready) save().catch(() => {});
    });
    wizard.addEventListener('photos', () => {
        photos.setCustomValidity('');
        if (ready) write(`${user}:photos`, [...photos.files]).catch(() => {});
    });
    all('textarea[maxlength]', wizard).forEach((area) => {
        const count = document.createElement('p');
        count.className = 'field-hint';
        count.setAttribute('aria-hidden', 'true');
        const refresh = () => { count.textContent = `${area.value.length}/${area.maxLength}`; };
        area.after(count);
        area.addEventListener('input', refresh);
        wizard.addEventListener('change', refresh);
    });

    exit.textContent = exit.dataset.wizardExit;
    const leave = async (event) => {
        if (!current && !resumeAt) return;
        event.preventDefault();
        try {
            await save();
            location.assign(exit.href);
        } catch {
            // Un second clic quitte la page sans enregistrer.
            exit.removeEventListener('click', leave);
            toast(wizard.dataset.unsaved);
        }
    };
    exit.addEventListener('click', leave);
    one('[data-wizard-restart]', wizard).addEventListener('click', async () => {
        ready = false;
        await writing.catch(() => {});
        await drafts.remove(user).catch(() => {});
        wizard.reset();
        location.assign(location.pathname);
    });

    const start = async () => {
        try {
            const draft = await drafts.get(user);
            const files = await drafts.get(`${user}:photos`);
            // Après une erreur, le serveur rend les textes, mais jamais les photos.
            if (draft && failed < 0) {
                restore(draft.values);
                resumeAt = Math.min(draft.step, steps.length - 1);
                one('[data-wizard-draft]', wizard).hidden = false;
                country.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (files?.length) {
                const transfer = new DataTransfer();
                files.forEach((file) => transfer.items.add(file));
                photos.files = transfer.files;
                photos.dispatchEvent(new Event('change', { bubbles: true }));
            }
        } catch { /* IndexedDB indisponible, comme dans certaines fenêtres privées */ }
        wizard.classList.add('is-enhanced');
        wizard.dispatchEvent(new Event('change'));
        ready = true;
        show(Math.max(failed, 0), false);
    };
    start();
}

// Espace hôte sur mobile : amène l'onglet actif dans la zone visible du menu défilant.
const activeHostTab = one('.host-nav [aria-current]');
if (activeHostTab) {
    const nav = activeHostTab.parentElement;
    nav.scrollLeft = activeHostTab.offsetLeft - nav.offsetLeft - (nav.clientWidth - activeHostTab.clientWidth) / 2;
}

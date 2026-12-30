import { circle, divIcon, featureGroup, latLngBounds, map as createLeafletMap, marker, popup, tileLayer, control } from 'leaflet';
import 'leaflet/dist/leaflet.min.css';

const WORLD = latLngBounds([[-85, -180], [85, 180]]);
// Une position est arrondie à un kilomètre environ : un zoom plus fort la ferait croire exacte.
const MAX_ZOOM = 15;
const CLUSTER_SIZE = 64;
// Le cercle contient tout le carré de la position arrondie.
const RADIUS = 800;

export async function createMap(element) {
    const { dataset } = element;
    const points = dataset.points ? await load(dataset.points, 'json') : [];
    const map = createLeafletMap(element, { zoomControl: false, maxZoom: MAX_ZOOM, maxBounds: WORLD, maxBoundsViscosity: 1, scrollWheelZoom: Boolean(dataset.points) });
    control.zoom({ zoomInTitle: dataset.zoomIn, zoomOutTitle: dataset.zoomOut }).addTo(map);
    map.attributionControl.setPrefix(false);
    tileLayer(dataset.tiles, { attribution: dataset.attribution, maxZoom: 19, noWrap: true }).addTo(map);

    if (dataset.position) {
        const area = circle(JSON.parse(dataset.position), { radius: RADIUS, color: '#e61e4d', weight: 1 });
        map.setView(area.getLatLng(), 13);
        area.addTo(map);
    } else {
        showPoints(map, points, dataset);
    }
}

async function load(url, type) {
    const response = await fetch(url);
    if (!response.ok) throw new Error(response.status);

    return response[type]();
}

function showPoints(map, points, { zone, cards }) {
    const bounds = zone ? toBounds(JSON.parse(zone)) : latLngBounds(points.map(([, lat, lng]) => [lat, lng]));
    map.fitBounds(bounds.isValid() ? bounds : WORLD, { padding: zone ? [0, 0] : [40, 40], maxZoom: 13, animate: false });

    const layer = featureGroup().addTo(map);
    let markers = new Map();
    const draw = () => {
        layer.clearLayers();
        markers = new Map();
        for (const group of cluster(map, points)) {
            const isSingle = group.length === 1;
            const icon = divIcon({ className: isSingle ? 'map-price' : 'map-cluster', html: `<span>${isSingle ? group[0][3] : group.length}</span>`, iconSize: null });
            const item = marker(center(group), { icon }).addTo(layer).on('click', () => open(group, item.getLatLng()));
            group.forEach(([id]) => markers.set(id, item));
        }
    };
    const open = async (group, position) => {
        const area = latLngBounds(group.map(([, lat, lng]) => [lat, lng]));
        const isSamePlace = area.getSouthWest().equals(area.getNorthEast());
        if (!isSamePlace && map.getZoom() < MAX_ZOOM) {
            map.fitBounds(area, { padding: [60, 60] });
            return;
        }
        const html = await load(`${cards}?annonces=${group.map(([id]) => encodeURIComponent(id)).join(',')}`, 'text').catch(() => null);
        if (html) popup({ maxWidth: 300, minWidth: 260, maxHeight: 320, offset: [0, -8] }).setLatLng(position).setContent(html).openOn(map);
    };
    map.on('zoomend', draw);
    draw();

    // Le logement survolé dans la liste est mis en avant sur la carte.
    document.querySelectorAll('.listing-grid [data-listing]').forEach((card) => {
        const { favorite: id } = card.querySelector('[data-favorite]').dataset;
        const highlight = (isActive) => {
            markers.get(id)?.getElement()?.classList.toggle('is-active', isActive);
            markers.get(id)?.setZIndexOffset(isActive ? 1000 : 0);
        };
        card.addEventListener('mouseenter', () => highlight(true));
        card.addEventListener('mouseleave', () => highlight(false));
        card.addEventListener('focusin', () => highlight(true));
        card.addEventListener('focusout', () => highlight(false));
    });

    const button = document.querySelector('[data-map-search]');
    map.on('moveend', () => { button.hidden = false; });
    button.addEventListener('click', () => {
        const area = map.getBounds();
        const clamp = (value, limit) => Math.max(-limit, Math.min(limit, value)).toFixed(4);
        const field = document.querySelector('[data-zone]');
        field.value = [clamp(area.getSouth(), 90), clamp(area.getWest(), 180), clamp(area.getNorth(), 90), clamp(area.getEast(), 180)].join(',');
        field.form.elements.destination.value = '';
        field.form.requestSubmit();
    });
}

const toBounds = ([south, west, north, east]) => latLngBounds([[south, west], [north, east]]);

const center = (group) => [1, 2].map((i) => group.reduce((sum, point) => sum + point[i], 0) / group.length);

/** Les points d'un même carré de l'écran partagent un repère. */
function cluster(map, points) {
    const groups = new Map();
    for (const point of points) {
        const { x, y } = map.project([point[1], point[2]]).divideBy(CLUSTER_SIZE).floor();
        const key = `${x}:${y}`;
        groups.set(key, [...groups.get(key) ?? [], point]);
    }

    return groups.values();
}

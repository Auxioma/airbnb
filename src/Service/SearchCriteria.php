<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\Request;

/** Recherche d'un visiteur. Une valeur d'adresse illisible est ignorée : un ancien lien affiche quand même des logements. */
final readonly class SearchCriteria
{
    public const SORTS = ['recent' => 'Plus récents', 'prix' => 'Prix croissant', '-prix' => 'Prix décroissant', 'note' => 'Meilleures notes'];
    /** Comme les choix du formulaire. */
    public const MAX_GUESTS = 10;
    public const MAX_BEDROOMS = 5;
    private const DATE_FORMAT = 'd/m/Y';

    /**
     * @param list<string>                             $amenities codes des équipements, tous demandés
     * @param array{float, float, float, float}|null $zone      sud, ouest, nord, est
     */
    public function __construct(
        public string $destination = '',
        public ?\DateTimeImmutable $checkin = null,
        public ?\DateTimeImmutable $checkout = null,
        public int $guests = 1,
        public string $category = '',
        public ?int $minPrice = null,
        public ?int $maxPrice = null,
        public int $bedrooms = 0,
        public array $amenities = [],
        public bool $isInstant = false,
        public string $sort = 'recent',
        public ?array $zone = null,
        public bool $hasMap = false,
    ) {
    }

    public static function fromRequest(Request $request, \DateTimeImmutable $now): self
    {
        // all() accepte aussi un tableau à la place d'un texte, que getString() refuse par une erreur.
        $query = $request->query->all();
        $text = static fn (string $key): string => \is_string($query[$key] ?? null) ? mb_substr(trim($query[$key]), 0, 100) : '';
        $number = static fn (string $key): ?int => preg_match('/^\d{1,8}$/D', $text($key)) ? (int) $text($key) : null;
        $checkin = self::parseDate($text('arrivee'));
        $checkout = self::parseDate($text('depart'));
        $hasDates = $checkin && $checkout && $checkin->format('Y-m-d') >= $now->format('Y-m-d') && $checkout > $checkin;
        $amenities = \is_array($query['equipements'] ?? null) ? array_filter($query['equipements'], static fn (mixed $code): bool => \is_string($code) && preg_match('/^[a-z_]{1,40}$/D', $code)) : [];
        $sort = $text('tri');

        return new self(
            $text('destination'),
            $hasDates ? $checkin : null,
            $hasDates ? $checkout : null,
            max(1, min(self::MAX_GUESTS, $number('voyageurs') ?? 1)),
            preg_match('/^[a-z_]{1,40}$/D', $text('categorie')) ? $text('categorie') : '',
            $number('prix_min'),
            $number('prix_max'),
            min(self::MAX_BEDROOMS, $number('chambres') ?? 0),
            \array_slice(array_values(array_unique($amenities)), 0, 30),
            '1' === $text('instantanee'),
            isset(self::SORTS[$sort]) ? $sort : 'recent',
            // Une destination remplace la zone de la carte.
            '' === $text('destination') ? self::parseZone($text('zone')) : null,
            '1' === $text('carte'),
        );
    }

    /** @return array<string, mixed> paramètres d'adresse, sans les valeurs par défaut */
    public function toQuery(): array
    {
        return array_filter([
            'destination' => $this->destination,
            'arrivee' => $this->checkin?->format(self::DATE_FORMAT),
            'depart' => $this->checkout?->format(self::DATE_FORMAT),
            'voyageurs' => $this->guests > 1 ? $this->guests : null,
            'categorie' => $this->category,
            'prix_min' => $this->minPrice,
            'prix_max' => $this->maxPrice,
            'chambres' => $this->bedrooms ?: null,
            'equipements' => $this->amenities,
            'instantanee' => $this->isInstant ? 1 : null,
            'tri' => 'recent' === $this->sort ? null : $this->sort,
            'zone' => $this->zone ? implode(',', $this->zone) : null,
            'carte' => $this->hasMap ? 1 : null,
        ], static fn (mixed $value): bool => !\in_array($value, [null, '', []], true));
    }

    /** Nombre de filtres actifs dans le panneau « Filtres ». */
    public function countFilters(): int
    {
        return \count(array_intersect_key($this->toQuery(), ['prix_min' => 1, 'prix_max' => 1, 'chambres' => 1, 'instantanee' => 1])) + \count($this->amenities);
    }

    /** Seules les pages d'une destination ou d'une catégorie sont utiles dans un moteur de recherche. */
    public function isIndexable(): bool
    {
        return !array_diff_key($this->toQuery(), ['destination' => 1, 'categorie' => 1]);
    }

    /** @return array{float, float, float, float}|null */
    private static function parseZone(string $value): ?array
    {
        if (!preg_match('/^-?\d{1,3}(\.\d{1,6})?(,-?\d{1,3}(\.\d{1,6})?){3}$/D', $value)) {
            return null;
        }
        [$south, $west, $north, $east] = $zone = array_map(floatval(...), explode(',', $value));

        return $south >= -90 && $south < $north && $north <= 90 && $west >= -180 && $west < $east && $east <= 180 ? $zone : null;
    }

    private static function parseDate(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!'.self::DATE_FORMAT, $value);

        return $date && $date->format(self::DATE_FORMAT) === $value ? $date : null;
    }
}

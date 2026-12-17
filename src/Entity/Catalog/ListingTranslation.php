<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use App\Enum\TranslationStatus;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'listing_translations')]
#[ORM\UniqueConstraint(name: 'listing_translations_slug', columns: ['locale', 'slug'])]
#[ORM\UniqueConstraint(name: 'listing_translations_locale', columns: ['listing_id', 'locale'])]
class ListingTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Listing $listing;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(length: 180)]
    public string $title;

    #[ORM\Column(length: 220)]
    public string $slug;

    #[ORM\Column(length: 500, nullable: true)]
    public ?string $shortDescription = null;

    #[ORM\Column(type: 'text')]
    public string $description;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $locationDescription = null;

    #[ORM\Column(length: 30, options: ['default' => TranslationStatus::Untranslated])]
    public TranslationStatus $translationStatus = TranslationStatus::Untranslated;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $translatedAt = null;
}

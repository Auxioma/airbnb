<?php

namespace App\Entity\Catalog;

use App\Entity\AbstractEntity;
use App\Entity\Account\Organization;
use App\Entity\Account\OwnerProfile;
use App\Entity\Reference\Country;
use App\Entity\Reference\Currency;
use App\Entity\TimestampableTrait;
use App\Enum\BookingMode;
use App\Enum\ListingStatus;
use App\Enum\PricePeriod;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Publication et conditions commerciales d'un bien. Le prix est en unités mineures de sa devise. */
#[ORM\Entity]
#[ORM\Table(name: 'listings')]
#[ORM\Index(name: 'listings_status_published_at_idx', columns: ['status', 'published_at'])]
#[ORM\Index(name: 'listings_country_listing_purpose_status_idx', columns: ['country_id', 'listing_purpose_id', 'status'])]
#[ORM\Index(name: 'listings_currency_price_amount_minor_idx', columns: ['currency_id', 'price_amount_minor'])]
#[ORM\Index(name: 'listings_expires_at_idx', columns: ['expires_at'])]
#[ORM\HasLifecycleCallbacks]
class Listing extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\Column(length: 32, unique: true)]
    public string $publicReference;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Property $property;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public OwnerProfile $ownerProfile;

    #[ORM\ManyToOne]
    public ?Organization $organization = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public ListingPurpose $listingPurpose;

    #[ORM\Column(length: 30, options: ['default' => ListingStatus::Draft])]
    public ListingStatus $status = ListingStatus::Draft;

    #[ORM\Column(length: 35)]
    public string $publicationLocale;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Country $country;

    #[ORM\ManyToOne]
    public ?Currency $currency = null;

    #[ORM\Column(type: 'bigint', nullable: true)]
    public ?int $priceAmountMinor = null;

    #[ORM\Column(length: 30, nullable: true)]
    public ?PricePeriod $pricePeriod = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    public ?int $minimumStayNights = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    public ?int $maximumStayNights = null;

    #[ORM\Column(length: 30, nullable: true)]
    public ?BookingMode $bookingMode = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $publishedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(options: ['default' => false])]
    public bool $isFeatured = false;

    #[ORM\Column(options: ['default' => false])]
    public bool $isVerified = false;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $deletedAt = null;

    /** @var Collection<string, ListingTranslation> indexée par langue */
    #[ORM\OneToMany(targetEntity: ListingTranslation::class, mappedBy: 'listing', cascade: ['persist'], indexBy: 'locale')]
    public private(set) Collection $translations;

    public function __construct()
    {
        parent::__construct();
        $this->translations = new ArrayCollection();
    }

    /** Sans texte dans cette langue, le texte de la langue de publication. */
    public function translate(string $locale): ?ListingTranslation
    {
        return $this->translations[$locale] ?? $this->translations[$this->publicationLocale] ?? ($this->translations->first() ?: null);
    }
}

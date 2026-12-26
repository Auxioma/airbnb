<?php

namespace App\Entity\Social;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Entity\Booking\Booking;
use App\Entity\Catalog\Listing;
use App\Entity\TimestampableTrait;
use App\Enum\ReviewStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Avis sur un séjour terminé : un seul par auteur et par réservation. */
#[ORM\Entity]
#[ORM\Table(name: 'reviews')]
#[ORM\UniqueConstraint(name: 'reviews_unique', columns: ['booking_id', 'author_user_id'])]
#[ORM\Index(name: 'reviews_listing_status_idx', columns: ['listing_id', 'status'])]
#[ORM\HasLifecycleCallbacks]
class Review extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Booking $booking;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Listing $listing;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public User $authorUser;

    #[ORM\Column(type: 'smallint')]
    public int $rating;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $body = null;

    #[ORM\Column(length: 35)]
    public string $sourceLocale;

    #[ORM\Column(length: 30, options: ['default' => ReviewStatus::Pending])]
    public ReviewStatus $status = ReviewStatus::Pending;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $publishedAt = null;

    /** Envoyé à l'auteur quand un modérateur refuse ou retire l'avis. */
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $rejectionReason = null;

    /** Publiée sans vérification. Un modérateur peut la retirer. */
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $hostResponse = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?User $hostResponseAuthor = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $hostRespondedAt = null;

    /** @var Collection<string, ReviewTranslation> indexée par langue */
    #[ORM\OneToMany(targetEntity: ReviewTranslation::class, mappedBy: 'review', cascade: ['persist'], indexBy: 'locale')]
    public private(set) Collection $translations;

    public function __construct()
    {
        parent::__construct();
        $this->translations = new ArrayCollection();
    }
}

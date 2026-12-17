<?php

namespace App\Entity\Social;

use App\Entity\AbstractEntity;
use App\Enum\TranslationStatus;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'review_translations')]
#[ORM\UniqueConstraint(name: 'review_translations_locale', columns: ['review_id', 'locale'])]
class ReviewTranslation extends AbstractEntity
{
    #[ORM\ManyToOne(inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Review $review;

    #[ORM\Column(length: 35)]
    public string $locale;

    #[ORM\Column(type: 'text')]
    public string $body;

    #[ORM\Column(length: 30, options: ['default' => TranslationStatus::Untranslated])]
    public TranslationStatus $translationStatus = TranslationStatus::Untranslated;
}

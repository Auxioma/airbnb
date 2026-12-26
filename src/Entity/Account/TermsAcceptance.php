<?php

namespace App\Entity\Account;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;

/** Preuve qu'un utilisateur a accepté une version des conditions d'utilisation. */
#[ORM\Entity]
#[ORM\Table(name: 'terms_acceptances')]
#[ORM\UniqueConstraint(name: 'terms_acceptances_unique', columns: ['user_id', 'version'])]
class TermsAcceptance extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $user;

    #[ORM\Column(length: 40)]
    public string $version;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $acceptedAt;
}

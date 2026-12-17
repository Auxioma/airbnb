<?php

namespace App\Entity\Account;

use App\Entity\AbstractEntity;
use App\Entity\Reference\Country;
use App\Entity\TimestampableTrait;
use App\Enum\OrganizationStatus;
use App\Enum\OrganizationType;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'organizations')]
#[ORM\Index(name: 'organizations_registration_country_registration_number_idx', columns: ['registration_country_id', 'registration_number'])]
#[ORM\HasLifecycleCallbacks]
class Organization extends AbstractEntity
{
    use TimestampableTrait;

    #[ORM\Column(length: 200)]
    public string $legalName;

    #[ORM\Column(length: 200)]
    public string $displayName;

    #[ORM\Column(length: 30)]
    public OrganizationType $organizationType;

    #[ORM\ManyToOne]
    public ?Country $registrationCountry = null;

    #[ORM\Column(length: 100, nullable: true)]
    public ?string $registrationNumber = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $taxIdentifierEncrypted = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $websiteUrl = null;

    #[ORM\Column(length: 30, options: ['default' => OrganizationStatus::Pending])]
    public OrganizationStatus $status = OrganizationStatus::Pending;
}

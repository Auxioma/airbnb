<?php

namespace App\Entity\Billing;

use App\Entity\AbstractEntity;
use App\Entity\Account\Organization;
use App\Entity\Account\User;
use App\Entity\Reference\Currency;
use App\Enum\InvoiceStatus;
use Doctrine\ORM\Mapping as ORM;

/** Une facture émise n'est pas modifiée : une correction passe par un avoir. */
#[ORM\Entity]
#[ORM\Table(name: 'invoices')]
#[ORM\Index(name: 'invoices_status_due_at_idx', columns: ['status', 'due_at'])]
class Invoice extends AbstractEntity
{
    #[ORM\Column(length: 50, unique: true, nullable: true)]
    public ?string $publicNumber = null;

    #[ORM\ManyToOne]
    public ?User $customerUser = null;

    #[ORM\ManyToOne]
    public ?Organization $customerOrganization = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Currency $currency;

    #[ORM\ManyToOne]
    public ?Subscription $subscription = null;

    #[ORM\Column(length: 180, unique: true, nullable: true)]
    public ?string $providerInvoiceId = null;

    #[ORM\Column(type: 'bigint')]
    public int $subtotalMinor;

    #[ORM\Column(type: 'bigint')]
    public int $taxTotalMinor;

    #[ORM\Column(type: 'bigint')]
    public int $totalMinor;

    #[ORM\Column(length: 30, options: ['default' => InvoiceStatus::Draft])]
    public InvoiceStatus $status = InvoiceStatus::Draft;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $issuedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $dueAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(type: 'jsonb')]
    public array $billingAddressSnapshot;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

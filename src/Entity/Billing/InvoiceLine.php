<?php

namespace App\Entity\Billing;

use App\Entity\AbstractEntity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'invoice_lines')]
class InvoiceLine extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Invoice $invoice;

    #[ORM\Column(length: 255)]
    public string $description;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
    public string $quantity;

    #[ORM\Column(type: 'bigint')]
    public int $unitAmountMinor;

    #[ORM\Column(type: 'decimal', precision: 8, scale: 5, nullable: true)]
    public ?string $taxRate = null;

    #[ORM\Column(type: 'bigint')]
    public int $taxAmountMinor;

    #[ORM\Column(type: 'bigint')]
    public int $lineTotalMinor;

    #[ORM\Column(length: 50, nullable: true)]
    public ?string $sourceType = null;

    #[ORM\Column(type: 'uuid', nullable: true)]
    public ?Uuid $sourceId = null;
}

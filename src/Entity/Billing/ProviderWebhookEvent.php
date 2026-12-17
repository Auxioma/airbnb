<?php

namespace App\Entity\Billing;

use App\Entity\AbstractEntity;
use App\Enum\WebhookStatus;
use Doctrine\ORM\Mapping as ORM;

/** Notification d'un prestataire de paiement. Un même événement n'est enregistré qu'une fois. */
#[ORM\Entity]
#[ORM\Table(name: 'provider_webhook_events')]
#[ORM\UniqueConstraint(name: 'provider_webhook_events_unique', columns: ['provider_id', 'provider_event_id'])]
#[ORM\Index(name: 'provider_webhook_events_status_received_at_idx', columns: ['status', 'received_at'])]
class ProviderWebhookEvent extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public PaymentProvider $provider;

    #[ORM\Column(length: 180)]
    public string $providerEventId;

    #[ORM\Column(length: 120)]
    public string $eventType;

    #[ORM\Column(type: 'jsonb')]
    public array $payload;

    #[ORM\Column(length: 30, options: ['default' => WebhookStatus::Received])]
    public WebhookStatus $status = WebhookStatus::Received;

    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    public int $attemptCount = 0;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $receivedAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $processedAt = null;
}

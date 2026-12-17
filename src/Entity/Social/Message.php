<?php

namespace App\Entity\Social;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use App\Enum\MessageType;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'messages')]
#[ORM\Index(name: 'messages_conversation_sent_at_idx', columns: ['conversation_id', 'sent_at'])]
class Message extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Conversation $conversation;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?User $senderUser = null;

    #[ORM\Column(type: 'text')]
    public string $body;

    #[ORM\Column(length: 30, options: ['default' => MessageType::Text])]
    public MessageType $messageType = MessageType::Text;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public \DateTimeImmutable $sentAt;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $editedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $deletedAt = null;
}

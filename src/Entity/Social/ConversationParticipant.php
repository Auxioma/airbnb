<?php

namespace App\Entity\Social;

use App\Entity\AbstractEntity;
use App\Entity\Account\User;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'conversation_participants')]
#[ORM\UniqueConstraint(name: 'conversation_participants_unique', columns: ['conversation_id', 'user_id'])]
class ConversationParticipant extends AbstractEntity
{
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Conversation $conversation;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public User $user;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $lastReadAt = null;

    /** Les dates sont à la seconde : le dernier message lu départage une lecture et une réponse de la même seconde. Les id UUIDv7 suivent l'ordre d'envoi. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Message $lastReadMessage = null;

    #[ORM\Column(type: 'datetimetz_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct()
    {
        parent::__construct();
        $this->createdAt = new \DateTimeImmutable();
    }
}

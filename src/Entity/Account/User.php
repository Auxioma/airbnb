<?php

namespace App\Entity\Account;

use App\Entity\AbstractEntity;
use App\Entity\Reference\Currency;
use App\Entity\Reference\Locale;
use App\Entity\TimestampableTrait;
use App\Enum\UserStatus;
use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\HasLifecycleCallbacks]
class User extends AbstractEntity implements UserInterface, PasswordAuthenticatedUserInterface
{
    use TimestampableTrait;

    public const ROLE_HOST = 'ROLE_HOTE';

    #[ORM\Column(length: 254, unique: true)]
    public string $email {
        set {
            $this->email = trim($value);
            $this->emailNormalized = mb_strtolower($this->email);
        }
    }

    #[ORM\Column(length: 254, unique: true)]
    public private(set) string $emailNormalized;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $passwordHash = null;

    #[ORM\Column(length: 30, options: ['default' => UserStatus::Pending])]
    public UserStatus $status = UserStatus::Pending;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $emailVerifiedAt = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $lastLoginAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Locale $preferredLocale = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Currency $preferredCurrency = null;

    #[ORM\Column(type: 'datetimetz_immutable', nullable: true)]
    public ?\DateTimeImmutable $deletedAt = null;

    #[ORM\OneToOne(mappedBy: 'user', cascade: ['persist'])]
    public ?UserProfile $profile = null;

    /** @var Collection<int, UserRole> */
    #[ORM\OneToMany(targetEntity: UserRole::class, mappedBy: 'user', cascade: ['persist'])]
    public private(set) Collection $userRoles;

    public function __construct()
    {
        parent::__construct();
        $this->userRoles = new ArrayCollection();
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    /** ROLE_HOTE comprend ROLE_USER (role_hierarchy). */
    public function getRoles(): array
    {
        return [$this->isHost() ? self::ROLE_HOST : 'ROLE_USER'];
    }

    public function isHost(): bool
    {
        return $this->userRoles->exists(static fn (int $i, UserRole $userRole): bool => Role::HOST === $userRole->role->code);
    }

    /** La session ne contient qu'une empreinte du mot de passe haché : elle suffit pour détecter un changement. */
    public function __serialize(): array
    {
        return [(string) $this->id, $this->email, hash('crc32c', (string) $this->passwordHash)];
    }

    public function __unserialize(array $data): void
    {
        [$id, $this->email, $this->passwordHash] = $data;
        $this->id = Uuid::fromString($id);
    }
}

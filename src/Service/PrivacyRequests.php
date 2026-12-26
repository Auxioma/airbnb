<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Entity\Audit\AuditLog;
use App\Entity\Compliance\PrivacyRequest;
use App\Enum\PrivacyRequestStatus as Status;
use App\Enum\PrivacyRequestType as Type;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Demandes des utilisateurs sur leurs données (section 11.1 du cahier des charges). */
final class PrivacyRequests
{
    /** Article 12.3 du RGPD. */
    private const RESPONSE_DELAY = '+1 month';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AccountErasure $erasure,
        private readonly Notifier $notifier,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return bool faux si une demande du même type est ouverte */
    public function create(User $user, Type $type, ?string $message): bool
    {
        if ($this->em->getRepository(PrivacyRequest::class)->count(['requester' => $user, 'type' => $type, 'status' => Status::Open])) {
            return false;
        }
        $request = new PrivacyRequest();
        $request->requester = $user;
        $request->type = $type;
        $request->message = $message;
        $request->receivedAt = $this->clock->now();
        $request->dueAt = $request->receivedAt->modify(self::RESPONSE_DELAY);
        $this->em->persist($request);
        $this->log($request, 'privacy_request.created', $user);
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /** @return list<PrivacyRequest> */
    public function findByUser(User $user): array
    {
        return $this->em->getRepository(PrivacyRequest::class)->findBy(['requester' => $user], ['receivedAt' => 'DESC']);
    }

    /** @return list<PrivacyRequest> la plus urgente d'abord */
    public function findOpen(): array
    {
        return $this->em->getRepository(PrivacyRequest::class)->findBy(['status' => Status::Open], ['dueAt' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<PrivacyRequest> */
    public function findClosed(): array
    {
        return $this->em->getRepository(PrivacyRequest::class)->findBy(['status' => [Status::Completed, Status::Rejected]], ['closedAt' => 'DESC', 'id' => 'DESC'], 50);
    }

    public function cancel(PrivacyRequest $request, User $user): void
    {
        $this->em->wrapInTransaction(function () use ($request, $user): void {
            if ($this->isOpen($request)) {
                $request->status = Status::Cancelled;
                $request->closedAt = $this->clock->now();
                $this->log($request, 'privacy_request.cancelled', $user);
            }
        });
    }

    /** Une suppression passe par {@see eraseAccount()}. @return bool faux si la demande est déjà close */
    public function answer(PrivacyRequest $request, bool $accepted, string $decision, string $moderator): bool
    {
        if ($accepted && Type::Deletion === $request->type) {
            throw new \LogicException('Une suppression acceptée efface le compte.');
        }

        return $this->em->wrapInTransaction(function () use ($request, $accepted, $decision, $moderator): bool {
            if (!$this->isOpen($request)) {
                return false;
            }
            $this->close($request, $accepted ? Status::Completed : Status::Rejected, $decision, $moderator);
            $this->notifier->send($request->requester, fn (): array => [
                'title' => $this->translator->trans($accepted ? 'Votre demande a été traitée' : 'Votre demande a été refusée'),
                'rows' => [
                    $this->translator->trans('Demande') => $this->translator->trans($request->type->label()),
                    $this->translator->trans('Réponse') => $decision,
                ],
                'button' => $this->translator->trans('Mes données personnelles'),
                'route' => 'app_privacy',
            ]);

            return true;
        });
    }

    /** @return bool faux si la demande est close ou si le compte ne peut pas encore être effacé */
    public function eraseAccount(PrivacyRequest $request, string $moderator): bool
    {
        $deleteFiles = $this->em->wrapInTransaction(function () use ($request, $moderator): ?callable {
            $user = $request->requester;
            $this->em->lock($user, LockMode::PESSIMISTIC_WRITE);
            if (!$this->isOpen($request) || Type::Deletion !== $request->type || $this->erasure->findObstacles($user)) {
                return null;
            }
            $this->close($request, Status::Completed, null, $moderator);
            // L'e-mail est préparé avant l'effacement, et ne part que si la transaction est validée.
            $this->notifier->send($user, fn (): array => [
                'title' => $this->translator->trans('Votre compte est supprimé'),
                'text' => $this->translator->trans('Vos informations personnelles ont été effacées. Les réservations, paiements et factures sont conservés le temps prévu par la loi.'),
                'rows' => [],
                'button' => $this->translator->trans('Centre d’aide'),
                'route' => 'app_help',
            ]);

            return $this->erasure->erase($user);
        });
        if (!$deleteFiles) {
            return false;
        }
        $deleteFiles();

        return true;
    }

    public function logExport(User $user): void
    {
        $log = new AuditLog();
        $log->actor = $user;
        $log->action = 'user.data_exported';
        $log->entityType = 'user';
        $log->entityId = $user->id;
        $log->outcome = 'success';
        $this->em->persist($log);
        $this->em->flush();
    }

    private function isOpen(PrivacyRequest $request): bool
    {
        $this->em->refresh($request, LockMode::PESSIMISTIC_WRITE);

        return Status::Open === $request->status;
    }

    private function close(PrivacyRequest $request, Status $status, ?string $decision, string $moderator): void
    {
        $request->status = $status;
        $request->closedAt = $this->clock->now();
        $request->decision = $decision;
        $this->log($request, 'privacy_request.'.$status->value, null, ['moderator' => $moderator]);
    }

    /** @param array<string, string> $metadata */
    private function log(PrivacyRequest $request, string $action, ?User $actor, array $metadata = []): void
    {
        $log = new AuditLog();
        $log->actor = $actor;
        $log->action = $action;
        $log->entityType = 'privacy_request';
        $log->entityId = $request->id;
        $log->outcome = 'success';
        $log->metadata = ['type' => $request->type->value] + $metadata;
        $this->em->persist($log);
    }
}

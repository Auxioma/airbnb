<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Entity\Audit\AuditLog;
use App\Entity\Catalog\Property;
use App\Entity\Compliance\RegistrationNumber;
use App\Enum\RegistrationStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Numéros d'enregistrement des logements : section 8.3 du cahier des charges des établissements indépendants.
 *
 * Le numéro est facultatif et son format n'est pas contrôlé par pays : les obligations locales
 * doivent être paramétrées et validées par un juriste (section 13.2 du cahier des charges de la base).
 */
final class RegistrationNumbers
{
    /** Lettres, chiffres et séparateurs, de 5 à 40 caractères. */
    public const PATTERN = '/^(?=.{5,40}$)[A-Z0-9]+(?:[ .\/-][A-Z0-9]+)*$/D';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly HostBookings $hosts,
        private readonly Notifier $notifier,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function normalize(string $number): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', ' ', trim($number)));
    }

    public function find(Property $property): ?RegistrationNumber
    {
        return $this->em->getRepository(RegistrationNumber::class)->findOneBy(['property' => $property]);
    }

    /** @return string|null numéro affiché sur l'annonce, null s'il est refusé */
    public function findPublic(Property $property): ?string
    {
        $registration = $this->find($property);

        return RegistrationStatus::Rejected === $registration?->status ? null : $registration?->number;
    }

    /** Un nouveau numéro est à vérifier. Le flush revient à l'appelant. */
    public function save(Property $property, string $number, User $user): void
    {
        $registration = $this->find($property);
        if ($number === ($registration->number ?? '')) {
            return;
        }
        $previous = $registration?->number;
        if ('' === $number) {
            $this->em->remove($registration);
            $this->log($user, 'registration_number.removed', $property, ['previous' => $previous]);

            return;
        }
        if (!$registration) {
            $registration = new RegistrationNumber();
            $registration->property = $property;
            $this->em->persist($registration);
        }
        $registration->number = $number;
        $registration->status = RegistrationStatus::Declared;
        $registration->declaredBy = $user;
        $registration->declaredAt = $this->clock->now();
        $registration->checkedAt = $registration->rejectionReason = null;
        $this->log($user, 'registration_number.declared', $property, ['number' => $number, 'previous' => $previous]);
    }

    /** @return list<array{registration: RegistrationNumber, listing: string}> les plus anciens d'abord */
    public function findUnchecked(): array
    {
        $registrations = $this->em->createQuery('SELECT r, p, a, c, o FROM '.RegistrationNumber::class.' r JOIN r.property p JOIN p.address a LEFT JOIN a.city c JOIN p.ownerProfile o WHERE r.status = :status AND p.deletedAt IS NULL ORDER BY r.declaredAt')
            ->setParameter('status', RegistrationStatus::Declared)->getResult();
        $references = $this->em->getConnection()->fetchAllKeyValue('SELECT r.id, MIN(l.public_reference) FROM registration_numbers r JOIN listings l ON l.property_id = r.property_id WHERE r.status = ? GROUP BY r.id', [RegistrationStatus::Declared->value]);

        return array_map(static fn (RegistrationNumber $r): array => ['registration' => $r, 'listing' => $references[(string) $r->id] ?? ''], $registrations);
    }

    /**
     * @param string $number numéro lu par le modérateur : l'hôte a pu le changer entre-temps
     *
     * @return bool faux si le numéro n'est plus à vérifier
     */
    public function decide(RegistrationNumber $registration, string $number, bool $accepted, ?string $reason, string $moderator): bool
    {
        if (RegistrationStatus::Declared !== $registration->status || $number !== $registration->number) {
            return false;
        }
        $registration->status = $accepted ? RegistrationStatus::Verified : RegistrationStatus::Rejected;
        $registration->checkedAt = $this->clock->now();
        $registration->rejectionReason = $accepted ? null : $reason;
        $this->log(null, $accepted ? 'registration_number.verified' : 'registration_number.rejected', $registration->property, ['number' => $number, 'moderator' => $moderator]);
        $this->em->flush();
        if (!$accepted) {
            $this->notifyRejection($registration);
        }

        return true;
    }

    private function notifyRejection(RegistrationNumber $registration): void
    {
        foreach ($this->hosts->findManagers($registration->property->ownerProfile) as $manager) {
            $this->notifier->send($manager, fn (): array => [
                'title' => $this->translator->trans('Numéro d’enregistrement refusé'),
                'text' => $this->translator->trans('Le numéro n’est plus affiché sur votre annonce. Corrigez-le dans le formulaire de l’annonce.'),
                'rows' => array_filter([
                    $this->translator->trans('Établissement') => $registration->property->ownerProfile->publicName,
                    $this->translator->trans('Numéro d’enregistrement') => $registration->number,
                    $this->translator->trans('Motif') => $registration->rejectionReason,
                ]),
                'button' => $this->translator->trans('Vos annonces'),
                'route' => 'app_host_listings',
            ]);
        }
    }

    /** @param array<string, ?string> $metadata */
    private function log(?User $user, string $action, Property $property, array $metadata): void
    {
        $log = new AuditLog();
        $log->actor = $user;
        $log->action = $action;
        $log->entityType = 'property';
        $log->entityId = $property->id;
        $log->outcome = 'success';
        $log->metadata = $metadata;
        $this->em->persist($log);
    }
}

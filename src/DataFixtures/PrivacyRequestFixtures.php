<?php

namespace App\DataFixtures;

use App\Entity\Account\User;
use App\Entity\Compliance\PrivacyRequest;
use App\Enum\PrivacyRequestStatus as Status;
use App\Enum\PrivacyRequestType as Type;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

final class PrivacyRequestFixtures extends Fixture implements DependentFixtureInterface
{
    /** Voyageur, type, message, état, réception, réponse. */
    private const REQUESTS = [
        ['visiteur01@visiteur.visiteur', Type::Rectification, 'Ma date de naissance est fausse.', Status::Open, '-25 days', null],
        ['visiteur08@visiteur.visiteur', Type::Deletion, null, Status::Open, '-2 days', null],
        ['visiteur02@visiteur.visiteur', Type::Access, 'Combien de temps gardez-vous mes messages ?', Status::Completed, '-2 months', 'Les messages sont gardés tant que votre compte existe.'],
        ['visiteur03@visiteur.visiteur', Type::Objection, 'Je ne veux plus que mon avis soit affiché.', Status::Rejected, '-2 months', 'Un avis publié aide les autres voyageurs. Il reste affiché sans votre nom de famille.'],
        ['visiteur04@visiteur.visiteur', Type::Deletion, null, Status::Cancelled, '-1 month', null],
    ];

    public function getDependencies(): array
    {
        return [UserFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        foreach (self::REQUESTS as [$email, $type, $message, $status, $received, $decision]) {
            $user = $manager->getRepository(User::class)->findOneBy(['emailNormalized' => $email]);
            if (!$user || $manager->getRepository(PrivacyRequest::class)->count(['requester' => $user, 'type' => $type])) {
                continue;
            }
            $request = new PrivacyRequest();
            $request->requester = $user;
            $request->type = $type;
            $request->message = $message;
            $request->status = $status;
            $request->receivedAt = new \DateTimeImmutable($received);
            $request->dueAt = $request->receivedAt->modify('+1 month');
            $request->closedAt = Status::Open === $status ? null : $request->receivedAt->modify('+4 days');
            $request->decision = $decision;
            $manager->persist($request);
        }
        $manager->flush();
    }
}

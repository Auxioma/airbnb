<?php

namespace App\Service;

use App\Entity\Account\User;
use Doctrine\DBAL\Connection;

/** Données d'un utilisateur dans un format lisible par une machine (droit d'accès et portabilité). */
final class PersonalDataExport
{
    /** Partie du fichier => requête. Les messages reçus et les données des autres personnes n'y sont pas. */
    private const QUERIES = [
        'coordonnees' => 'SELECT type, value_normalized AS valeur, is_verified AS verifiee FROM user_contact_methods WHERE user_id = :user ORDER BY id',
        'adresses' => 'SELECT ua.address_type AS type, a.address_line_1 AS rue, a.postal_code AS code_postal, c.canonical_name AS ville, k.iso2 AS pays FROM user_addresses ua JOIN addresses a ON a.id = ua.address_id JOIN countries k ON k.id = a.country_id LEFT JOIN cities c ON c.id = a.city_id WHERE ua.user_id = :user ORDER BY ua.id',
        'favoris' => 'SELECT l.public_reference AS annonce, f.created_at AS date FROM user_favorites f JOIN listings l ON l.id = f.listing_id WHERE f.user_id = :user ORDER BY f.id',
        'reservations' => 'SELECT b.public_reference AS reference, l.public_reference AS annonce, b.status AS etat, b.checkin_date AS arrivee, b.checkout_date AS depart, b.guest_count AS voyageurs, b.total_minor AS total_en_centimes, c.code AS devise, b.requested_at AS demandee_le FROM bookings b JOIN listings l ON l.id = b.listing_id JOIN currencies c ON c.id = b.currency_id WHERE b.guest_user_id = :user ORDER BY b.requested_at',
        'paiements' => 'SELECT p.public_reference AS reference, p.purpose AS objet, p.status AS etat, p.amount_minor AS montant_en_centimes, c.code AS devise, p.created_at AS date FROM payment_transactions p JOIN currencies c ON c.id = p.currency_id WHERE p.payer_user_id = :user ORDER BY p.created_at',
        'remboursements' => 'SELECT p.public_reference AS paiement, r.amount_minor AS montant_en_centimes, c.code AS devise, r.reason AS motif, r.status AS etat, r.created_at AS date FROM refunds r JOIN payment_transactions p ON p.id = r.payment_transaction_id JOIN currencies c ON c.id = p.currency_id WHERE p.payer_user_id = :user ORDER BY r.created_at',
        'avis' => 'SELECT l.public_reference AS annonce, r.rating AS note, r.body AS texte, r.status AS etat, r.created_at AS date FROM reviews r JOIN listings l ON l.id = r.listing_id WHERE r.author_user_id = :user ORDER BY r.created_at',
        'messages_envoyes' => 'SELECT l.public_reference AS annonce, m.body AS texte, m.sent_at AS date FROM messages m JOIN conversations v ON v.id = m.conversation_id LEFT JOIN listings l ON l.id = v.listing_id WHERE m.sender_user_id = :user AND m.deleted_at IS NULL ORDER BY m.sent_at',
        'signalements' => 'SELECT l.public_reference AS annonce, r.reason AS motif, r.details AS texte, r.status AS etat, r.created_at AS date FROM listing_reports r JOIN listings l ON l.id = r.listing_id WHERE r.reporter_id = :user ORDER BY r.created_at',
        'signalements_reservations' => 'SELECT b.public_reference AS reservation, r.reason AS motif, r.details AS texte, r.status AS etat, r.answer AS reponse, r.created_at AS date FROM booking_reports r JOIN bookings b ON b.id = r.booking_id WHERE b.guest_user_id = :user ORDER BY r.created_at',
        'signalements_avis' => 'SELECT l.public_reference AS annonce, r.reason AS motif, r.details AS texte, r.status AS etat, r.created_at AS date FROM review_reports r JOIN reviews v ON v.id = r.review_id JOIN listings l ON l.id = v.listing_id WHERE r.reporter_id = :user ORDER BY r.created_at',
        'reponses_aux_avis' => 'SELECT l.public_reference AS annonce, r.host_response AS texte, r.host_responded_at AS date FROM reviews r JOIN listings l ON l.id = r.listing_id WHERE r.host_response_author_id = :user ORDER BY r.host_responded_at',
        'etablissements' => 'SELECT COALESCE(o.public_name, g.display_name) AS nom, m.role, m.joined_at AS depuis, m.revoked_at AS jusqu_au FROM organization_members m JOIN organizations g ON g.id = m.organization_id LEFT JOIN owner_profiles o ON o.organization_id = g.id WHERE m.user_id = :user UNION ALL SELECT public_name, \'owner\', created_at, NULL FROM owner_profiles WHERE user_id = :user ORDER BY depuis',
        'conditions_acceptees' => 'SELECT version, accepted_at AS date FROM terms_acceptances WHERE user_id = :user ORDER BY accepted_at',
        'demandes' => 'SELECT type, status AS etat, message, decision AS reponse, received_at AS date FROM privacy_requests WHERE requester_id = :user ORDER BY received_at',
    ];

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed> */
    public function export(User $user): array
    {
        $date = static fn (?\DateTimeImmutable $value): ?string => $value?->format(\DATE_ATOM);
        $data = ['compte' => [
            'email' => $user->email,
            'prenom' => $user->profile?->firstName,
            'nom' => $user->profile?->lastName,
            'nom_affiche' => $user->profile?->displayName,
            'date_de_naissance' => $user->profile?->birthDate?->format('Y-m-d'),
            'presentation' => $user->profile?->bio,
            'langue' => $user->preferredLocale?->code,
            'devise' => $user->preferredCurrency?->code,
            'cree_le' => $date($user->createdAt),
            'derniere_connexion' => $date($user->lastLoginAt),
        ]];
        foreach (self::QUERIES as $name => $sql) {
            $data[$name] = $this->db->fetchAllAssociative($sql, ['user' => (string) $user->id]);
        }

        return $data;
    }
}

<?php

namespace App\Service;

use App\Enum\OrganizationRole;
use App\Enum\UserStatus;
use Doctrine\DBAL\Connection;

/** Liste des comptes pour l'administration. Un compte est professionnel s'il a le rôle d'hôte. */
final class AccountDirectory
{
    private const ROLES = [
        'owner' => 'Propriétaire',
        OrganizationRole::Admin->value => 'Administrateur',
        OrganizationRole::Manager->value => 'Gestionnaire',
        OrganizationRole::Agent->value => 'Agent',
        OrganizationRole::Accountant->value => 'Comptable',
    ];

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array{id: string, name: string, email: string, status: UserStatus, businesses: string, role: string, phone: ?string, location: ?string, editable: bool, first_name: ?string, last_name: ?string, personal_phone: ?string}> */
    public function findProfessionals(): array
    {
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            WITH jobs AS (
                SELECT m.user_id, m.role, COALESCE(o.public_name, g.display_name) AS business, o.id AS owner_id
                FROM organization_members m JOIN organizations g ON g.id = m.organization_id LEFT JOIN owner_profiles o ON o.organization_id = g.id
                WHERE m.revoked_at IS NULL
                UNION ALL
                SELECT o.user_id, 'owner', o.public_name, o.id FROM owner_profiles o WHERE o.user_id IS NOT NULL
            )
            SELECT u.id, u.email, u.status, u.deleted_at, p.first_name, p.last_name,
                string_agg(DISTINCT j.business, ', ') AS businesses,
                string_agg(DISTINCT j.role, ',') AS roles,
                MIN(c.value_normalized) AS personal_phone,
                COALESCE(MIN(c.value_normalized), string_agg(DISTINCT e.contact_phone, ', ')) AS phone,
                string_agg(DISTINCT concat_ws(', ', city.canonical_name, t.name), ' ; ') FILTER (WHERE e.id IS NOT NULL) AS location
            FROM users u
            JOIN user_roles ur ON ur.user_id = u.id
            JOIN roles r ON r.id = ur.role_id AND r.code = 'owner'
            LEFT JOIN jobs j ON j.user_id = u.id
            LEFT JOIN user_profiles p ON p.user_id = u.id
            LEFT JOIN user_contact_methods c ON c.user_id = u.id AND c.type = 'phone' AND c.is_primary
            LEFT JOIN establishments e ON e.owner_profile_id = j.owner_id
            LEFT JOIN addresses a ON a.id = e.address_id
            LEFT JOIN cities city ON city.id = a.city_id
            LEFT JOIN country_translations t ON t.country_id = a.country_id AND t.locale = 'fr'
            GROUP BY u.id, p.id
            ORDER BY MIN(j.business), u.email
            SQL);

        return array_map(self::toView(...), $rows);
    }

    /** @return list<array{id: string, name: string, email: string, status: UserStatus, businesses: string, role: string, phone: ?string, location: ?string, editable: bool, first_name: ?string, last_name: ?string, personal_phone: ?string}> */
    public function findTravelers(): array
    {
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT u.id, u.email, u.status, u.deleted_at, p.first_name, p.last_name, c.value_normalized AS phone, c.value_normalized AS personal_phone,
                NULLIF(concat_ws(', ', city.canonical_name, t.name), '') AS location
            FROM users u
            LEFT JOIN user_profiles p ON p.user_id = u.id
            LEFT JOIN user_contact_methods c ON c.user_id = u.id AND c.type = 'phone' AND c.is_primary
            LEFT JOIN user_addresses ua ON ua.user_id = u.id AND ua.address_type = 'billing' AND ua.is_primary
            LEFT JOIN addresses a ON a.id = ua.address_id
            LEFT JOIN cities city ON city.id = a.city_id
            LEFT JOIN country_translations t ON t.country_id = a.country_id AND t.locale = 'fr'
            WHERE NOT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id AND r.code = 'owner')
            ORDER BY p.last_name, p.first_name, u.email
            SQL);

        return array_map(self::toView(...), $rows);
    }

    /** @param array<string, ?string> $row */
    private static function toView(array $row): array
    {
        return [
            'id' => $row['id'],
            'name' => trim($row['first_name'].' '.$row['last_name']) ?: $row['email'],
            'email' => $row['email'],
            'status' => UserStatus::from($row['status']),
            'businesses' => $row['businesses'] ?? '',
            'role' => implode(', ', array_map(static fn (string $role): string => self::ROLES[$role], array_filter(explode(',', $row['roles'] ?? '')))),
            'phone' => $row['phone'],
            'location' => $row['location'],
            'editable' => !$row['deleted_at'],
            'first_name' => $row['first_name'],
            'last_name' => $row['last_name'],
            'personal_phone' => $row['personal_phone'],
        ];
    }
}

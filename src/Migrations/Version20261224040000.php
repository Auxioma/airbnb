<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224040000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rôle d’hôte pour les comptes qui gèrent déjà un établissement ou une annonce';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            INSERT INTO user_roles (id, created_at, user_id, role_id)
            SELECT gen_random_uuid(), NOW(), u.id, r.id
            FROM users u JOIN roles r ON r.code = 'owner'
            WHERE (
                EXISTS (SELECT 1 FROM organization_members m WHERE m.user_id = u.id AND m.revoked_at IS NULL)
                OR EXISTS (SELECT 1 FROM owner_profiles o WHERE o.user_id = u.id AND o.verification_status <> 'rejected')
            )
            ON CONFLICT (user_id, role_id) DO NOTHING
            SQL);
    }

    public function down(Schema $schema): void
    {
        // On ne sait plus quels rôles existaient avant la migration : ils restent.
    }
}

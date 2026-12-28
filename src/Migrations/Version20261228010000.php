<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Partie réservée, règlement et informations de sécurité des logements';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE properties ADD guest_space VARCHAR(30) DEFAULT NULL, ADD allowed JSONB DEFAULT NULL, ADD house_rules TEXT DEFAULT NULL, ADD safety_notices JSONB DEFAULT NULL');
        $this->addSql('ALTER TABLE properties ADD CONSTRAINT properties_guest_space_check CHECK (guest_space IN (\'entire\', \'private_room\', \'shared_room\'))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE properties DROP guest_space, DROP allowed, DROP house_rules, DROP safety_notices');
    }
}

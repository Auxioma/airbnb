<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220194354 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Slug de la page publique d’un établissement';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE owner_profiles ADD slug VARCHAR(200) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9DD03CF3989D9B62 ON owner_profiles (slug)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_9DD03CF3989D9B62');
        $this->addSql('ALTER TABLE owner_profiles DROP slug');
    }
}

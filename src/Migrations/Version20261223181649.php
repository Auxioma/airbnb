<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223181649 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Date du rappel avant l’échéance des déclarations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE owner_declarations ADD reminded_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE owner_declarations DROP reminded_at');
    }
}

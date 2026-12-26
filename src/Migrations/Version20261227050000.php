<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227050000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Retrait des déclarations « Hors grandes plateformes » et de leurs signalements';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP TABLE moderation_reports');
        $this->addSql('DROP TABLE owner_declarations');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Les déclarations supprimées ne sont que dans les sauvegardes de la base.');
    }
}

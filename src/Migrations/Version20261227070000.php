<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227070000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vues des annonces par jour';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE listing_daily_views (id UUID NOT NULL, day DATE NOT NULL, views INT NOT NULL, listing_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX listing_daily_views_unique ON listing_daily_views (listing_id, day)');
        $this->addSql('CREATE INDEX IDX_C6CF2401D4619D1A ON listing_daily_views (listing_id)');
        $this->addSql('ALTER TABLE listing_daily_views ADD CONSTRAINT FK_C6CF2401D4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE listing_daily_views');
    }
}

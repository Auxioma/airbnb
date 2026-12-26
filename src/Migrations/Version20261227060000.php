<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227060000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Acceptation des conditions d’utilisation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE terms_acceptances (id UUID NOT NULL, version VARCHAR(40) NOT NULL, accepted_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX terms_acceptances_unique ON terms_acceptances (user_id, version)');
        $this->addSql('CREATE INDEX IDX_8F6F67F1A76ED395 ON terms_acceptances (user_id)');
        $this->addSql('ALTER TABLE terms_acceptances ADD CONSTRAINT FK_8F6F67F1A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE terms_acceptances');
    }
}

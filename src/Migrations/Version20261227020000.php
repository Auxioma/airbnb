<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227020000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Codes promotionnels des abonnements';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE promotion_codes (id UUID NOT NULL, code VARCHAR(40) NOT NULL, percent_off SMALLINT NOT NULL, is_recurring BOOLEAN NOT NULL, max_redemptions INT DEFAULT NULL, expires_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, is_active BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_85ABB51077153098 ON promotion_codes (code)');
        $this->addSql('ALTER TABLE promotion_codes ADD CONSTRAINT promotion_codes_percent_check CHECK (percent_off BETWEEN 1 AND 100)');
        $this->addSql('ALTER TABLE promotion_codes ADD CONSTRAINT promotion_codes_max_check CHECK (max_redemptions > 0)');
        $this->addSql('ALTER TABLE subscriptions ADD promotion_code_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE subscriptions ADD CONSTRAINT FK_4778A017FA7082D FOREIGN KEY (promotion_code_id) REFERENCES promotion_codes (id)');
        $this->addSql('CREATE INDEX IDX_4778A017FA7082D ON subscriptions (promotion_code_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subscriptions DROP CONSTRAINT FK_4778A017FA7082D');
        $this->addSql('ALTER TABLE subscriptions DROP promotion_code_id');
        $this->addSql('DROP TABLE promotion_codes');
    }
}

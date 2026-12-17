<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261217204320 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Compte de paiement des propriétaires et échéance de paiement des réservations.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE owner_payment_accounts (id UUID NOT NULL, provider_account_id VARCHAR(180) NOT NULL, can_receive_payments BOOLEAN DEFAULT false NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, owner_profile_id UUID NOT NULL, provider_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX owner_payment_accounts_owner ON owner_payment_accounts (owner_profile_id, provider_id)');
        $this->addSql('CREATE UNIQUE INDEX owner_payment_accounts_account ON owner_payment_accounts (provider_id, provider_account_id)');
        $this->addSql('CREATE INDEX IDX_322EEFC39E908BFD ON owner_payment_accounts (owner_profile_id)');
        $this->addSql('CREATE INDEX IDX_322EEFC3A53A8AA ON owner_payment_accounts (provider_id)');
        $this->addSql('ALTER TABLE owner_payment_accounts ADD CONSTRAINT FK_322EEFC39E908BFD FOREIGN KEY (owner_profile_id) REFERENCES owner_profiles (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE owner_payment_accounts ADD CONSTRAINT FK_322EEFC3A53A8AA FOREIGN KEY (provider_id) REFERENCES payment_providers (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE bookings ADD payment_due_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE INDEX bookings_status_payment_due_at_idx ON bookings (status, payment_due_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE owner_payment_accounts DROP CONSTRAINT FK_322EEFC39E908BFD');
        $this->addSql('ALTER TABLE owner_payment_accounts DROP CONSTRAINT FK_322EEFC3A53A8AA');
        $this->addSql('DROP TABLE owner_payment_accounts');
        $this->addSql('DROP INDEX bookings_status_payment_due_at_idx');
        $this->addSql('ALTER TABLE bookings DROP payment_due_at');
    }
}

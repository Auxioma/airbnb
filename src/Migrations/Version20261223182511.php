<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223182511 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Dernier message lu de chaque participant, pour les lectures et réponses de la même seconde';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conversation_participants ADD last_read_message_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE conversation_participants ADD CONSTRAINT FK_21821ED3384BCFBF FOREIGN KEY (last_read_message_id) REFERENCES messages (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_21821ED3384BCFBF ON conversation_participants (last_read_message_id)');
        $this->addSql('UPDATE conversation_participants p SET last_read_message_id = (SELECT m.id FROM messages m WHERE m.conversation_id = p.conversation_id AND m.sent_at <= p.last_read_at ORDER BY m.sent_at DESC, m.id DESC LIMIT 1)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conversation_participants DROP CONSTRAINT FK_21821ED3384BCFBF');
        $this->addSql('DROP INDEX IDX_21821ED3384BCFBF');
        $this->addSql('ALTER TABLE conversation_participants DROP last_read_message_id');
    }
}

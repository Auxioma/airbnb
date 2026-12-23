<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223193919 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fiche des établissements : coordonnées, règlement, équipements et photos';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE establishment_media (id UUID NOT NULL, sort_order INT NOT NULL, establishment_id UUID NOT NULL, media_asset_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX establishment_media_unique ON establishment_media (establishment_id, media_asset_id)');
        $this->addSql('CREATE INDEX IDX_EE3D9D798565851 ON establishment_media (establishment_id)');
        $this->addSql('CREATE INDEX IDX_EE3D9D79ABB37F3 ON establishment_media (media_asset_id)');
        $this->addSql('CREATE TABLE establishments (id UUID NOT NULL, unit_count SMALLINT DEFAULT NULL, star_rating SMALLINT DEFAULT NULL, opening_year SMALLINT DEFAULT NULL, spoken_languages JSONB NOT NULL, contact_email VARCHAR(180) NOT NULL, contact_phone VARCHAR(30) NOT NULL, neighborhood TEXT DEFAULT NULL, directions TEXT DEFAULT NULL, checkin_from TIME(0) WITHOUT TIME ZONE DEFAULT NULL, checkin_until TIME(0) WITHOUT TIME ZONE DEFAULT NULL, checkout_until TIME(0) WITHOUT TIME ZONE DEFAULT NULL, quiet_from TIME(0) WITHOUT TIME ZONE DEFAULT NULL, quiet_until TIME(0) WITHOUT TIME ZONE DEFAULT NULL, children_allowed BOOLEAN NOT NULL, pets_allowed BOOLEAN NOT NULL, smoking_allowed BOOLEAN NOT NULL, events_allowed BOOLEAN NOT NULL, house_rules TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, owner_profile_id UUID NOT NULL, property_type_id UUID NOT NULL, address_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5C67EFC59E908BFD ON establishments (owner_profile_id)');
        $this->addSql('CREATE INDEX IDX_5C67EFC59C81C6EB ON establishments (property_type_id)');
        $this->addSql('CREATE INDEX IDX_5C67EFC5F5B7AF75 ON establishments (address_id)');
        $this->addSql('CREATE TABLE establishment_amenities (establishment_id UUID NOT NULL, amenity_id UUID NOT NULL, PRIMARY KEY (establishment_id, amenity_id))');
        $this->addSql('CREATE INDEX IDX_23EC7C048565851 ON establishment_amenities (establishment_id)');
        $this->addSql('CREATE INDEX IDX_23EC7C049F9F1305 ON establishment_amenities (amenity_id)');
        $this->addSql('ALTER TABLE establishment_media ADD CONSTRAINT FK_EE3D9D798565851 FOREIGN KEY (establishment_id) REFERENCES establishments (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE establishment_media ADD CONSTRAINT FK_EE3D9D79ABB37F3 FOREIGN KEY (media_asset_id) REFERENCES media_assets (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE establishments ADD CONSTRAINT FK_5C67EFC59E908BFD FOREIGN KEY (owner_profile_id) REFERENCES owner_profiles (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE establishments ADD CONSTRAINT FK_5C67EFC59C81C6EB FOREIGN KEY (property_type_id) REFERENCES property_types (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE establishments ADD CONSTRAINT FK_5C67EFC5F5B7AF75 FOREIGN KEY (address_id) REFERENCES addresses (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE establishment_amenities ADD CONSTRAINT FK_23EC7C048565851 FOREIGN KEY (establishment_id) REFERENCES establishments (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE establishment_amenities ADD CONSTRAINT FK_23EC7C049F9F1305 FOREIGN KEY (amenity_id) REFERENCES amenities (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE establishment_media DROP CONSTRAINT FK_EE3D9D798565851');
        $this->addSql('ALTER TABLE establishment_media DROP CONSTRAINT FK_EE3D9D79ABB37F3');
        $this->addSql('ALTER TABLE establishments DROP CONSTRAINT FK_5C67EFC59E908BFD');
        $this->addSql('ALTER TABLE establishments DROP CONSTRAINT FK_5C67EFC59C81C6EB');
        $this->addSql('ALTER TABLE establishments DROP CONSTRAINT FK_5C67EFC5F5B7AF75');
        $this->addSql('ALTER TABLE establishment_amenities DROP CONSTRAINT FK_23EC7C048565851');
        $this->addSql('ALTER TABLE establishment_amenities DROP CONSTRAINT FK_23EC7C049F9F1305');
        $this->addSql('DROP TABLE establishment_media');
        $this->addSql('DROP TABLE establishments');
        $this->addSql('DROP TABLE establishment_amenities');
    }
}

<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217163644 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Structure initiale : référentiels, comptes, catalogue, abonnements, facturation, réservations.';
    }

    public function up(Schema $schema): void
    {
        // Nécessaire aux contraintes d'exclusion, qui combinent un UUID et une période.
        $this->addSql('CREATE EXTENSION IF NOT EXISTS btree_gist');

        $this->addSql(<<<'SQL'
            CREATE TABLE address_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                formatted_address TEXT NOT NULL,
                address_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX address_translations_locale ON address_translations (address_id, locale)');
        $this->addSql('CREATE INDEX IDX_CA160E9CF5B7AF75 ON address_translations (address_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE addresses (
                id UUID NOT NULL,
                address_line_1 VARCHAR(200) DEFAULT NULL,
                address_line_2 VARCHAR(200) DEFAULT NULL,
                address_line_3 VARCHAR(200) DEFAULT NULL,
                building_name VARCHAR(150) DEFAULT NULL,
                building_number VARCHAR(50) DEFAULT NULL,
                street_name VARCHAR(180) DEFAULT NULL,
                postal_code VARCHAR(30) DEFAULT NULL,
                dependent_locality VARCHAR(150) DEFAULT NULL,
                sorting_code VARCHAR(30) DEFAULT NULL,
                formatted_address TEXT DEFAULT NULL,
                latitude NUMERIC(9, 6) DEFAULT NULL,
                longitude NUMERIC(9, 6) DEFAULT NULL,
                timezone_name VARCHAR(64) DEFAULT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    country_id UUID NOT NULL,
                    subdivision_id UUID DEFAULT NULL,
                    city_id UUID DEFAULT NULL,
                    district_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX addresses_country_postal_code_idx ON addresses (country_id, postal_code)');
        $this->addSql('CREATE INDEX addresses_latitude_longitude_idx ON addresses (latitude, longitude)');
        $this->addSql('CREATE INDEX IDX_6FCA7516F92F3E70 ON addresses (country_id)');
        $this->addSql('CREATE INDEX IDX_6FCA7516E05F13C ON addresses (subdivision_id)');
        $this->addSql('CREATE INDEX IDX_6FCA75168BAC62AF ON addresses (city_id)');
        $this->addSql('CREATE INDEX IDX_6FCA7516B08FA272 ON addresses (district_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE amenities (
                id UUID NOT NULL,
                code VARCHAR(60) NOT NULL,
                icon VARCHAR(60) DEFAULT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                sort_order INT DEFAULT 0 NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_EB70547777153098 ON amenities (code)');
        $this->addSql(<<<'SQL'
            CREATE TABLE amenity_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                name VARCHAR(120) NOT NULL,
                amenity_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX amenity_translations_locale ON amenity_translations (amenity_id, locale)');
        $this->addSql('CREATE INDEX IDX_975AD2C59F9F1305 ON amenity_translations (amenity_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE audit_logs (
                id UUID NOT NULL,
                action VARCHAR(80) NOT NULL,
                entity_type VARCHAR(80) NOT NULL,
                entity_id UUID DEFAULT NULL,
                outcome VARCHAR(30) NOT NULL,
                metadata JSONB DEFAULT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    actor_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX audit_logs_entity_type_entity_created_at_idx ON audit_logs (
                entity_type, entity_id, created_at
            )
        SQL);
        $this->addSql('CREATE INDEX audit_logs_created_at_idx ON audit_logs (created_at)');
        $this->addSql('CREATE INDEX IDX_D62F285810DAF24A ON audit_logs (actor_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE availability_blocks (
                id UUID NOT NULL,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                block_type VARCHAR(30) NOT NULL,
                reason VARCHAR(255) DEFAULT NULL,
                expires_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    calendar_id UUID NOT NULL,
                    booking_id UUID DEFAULT NULL,
                    created_by_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_BF98C1A43301C60 ON availability_blocks (booking_id)');
        $this->addSql('CREATE INDEX IDX_BF98C1A4B03A8386 ON availability_blocks (created_by_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE availability_calendars (
                id UUID NOT NULL,
                timezone_name VARCHAR(64) NOT NULL,
                default_checkin_time TIME(0) WITHOUT TIME ZONE DEFAULT NULL,
                default_checkout_time TIME(0) WITHOUT TIME ZONE DEFAULT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    listing_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_FEF453C9D4619D1A ON availability_calendars (listing_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE booking_price_lines (
                id UUID NOT NULL,
                line_type VARCHAR(30) NOT NULL,
                label VARCHAR(255) NOT NULL,
                quantity NUMERIC(12, 3) NOT NULL,
                unit_amount_minor BIGINT NOT NULL,
                total_amount_minor BIGINT NOT NULL,
                period_start DATE DEFAULT NULL,
                period_end DATE DEFAULT NULL,
                tax_rate NUMERIC(8, 5) DEFAULT NULL,
                sort_order INT DEFAULT 0 NOT NULL,
                booking_id UUID NOT NULL,
                currency_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_43535F3F3301C60 ON booking_price_lines (booking_id)');
        $this->addSql('CREATE INDEX IDX_43535F3F38248176 ON booking_price_lines (currency_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE booking_status_history (
                id UUID NOT NULL,
                from_status VARCHAR(30) DEFAULT NULL,
                to_status VARCHAR(30) NOT NULL,
                reason VARCHAR(255) DEFAULT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    booking_id UUID NOT NULL,
                    changed_by_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_B405FC3E3301C60 ON booking_status_history (booking_id)');
        $this->addSql('CREATE INDEX IDX_B405FC3E828AD0A0 ON booking_status_history (changed_by_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE booking_terms_snapshots (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                rules_version VARCHAR(40) NOT NULL,
                content TEXT NOT NULL,
                content_hash VARCHAR(128) DEFAULT NULL,
                accepted_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    booking_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_6B9DF063301C60 ON booking_terms_snapshots (booking_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE bookings (
                id UUID NOT NULL,
                public_reference VARCHAR(40) NOT NULL,
                status VARCHAR(30) DEFAULT 'draft' NOT NULL,
                booking_mode VARCHAR(30) NOT NULL,
                checkin_date DATE NOT NULL,
                checkout_date DATE NOT NULL,
                guest_count SMALLINT NOT NULL,
                listing_timezone VARCHAR(64) NOT NULL,
                subtotal_minor BIGINT NOT NULL,
                fees_total_minor BIGINT DEFAULT 0 NOT NULL,
                tax_total_minor BIGINT DEFAULT 0 NOT NULL,
                deposit_minor BIGINT DEFAULT NULL,
                total_minor BIGINT NOT NULL,
                owner_response_due_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    requested_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    accepted_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    confirmed_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    cancelled_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    completed_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    listing_id UUID NOT NULL,
                    owner_profile_id UUID NOT NULL,
                    guest_user_id UUID NOT NULL,
                    currency_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_7A853C3583849292 ON bookings (public_reference)');
        $this->addSql(<<<'SQL'
            CREATE INDEX bookings_listing_checkin_date_checkout_date_idx ON bookings (
                listing_id, checkin_date, checkout_date
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX bookings_status_owner_response_due_at_idx ON bookings (status, owner_response_due_at)
        SQL);
        $this->addSql('CREATE INDEX IDX_7A853C35D4619D1A ON bookings (listing_id)');
        $this->addSql('CREATE INDEX IDX_7A853C359E908BFD ON bookings (owner_profile_id)');
        $this->addSql('CREATE INDEX IDX_7A853C35E7AB17D9 ON bookings (guest_user_id)');
        $this->addSql('CREATE INDEX IDX_7A853C3538248176 ON bookings (currency_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE cities (
                id UUID NOT NULL,
                canonical_name VARCHAR(180) NOT NULL,
                slug VARCHAR(200) DEFAULT NULL,
                latitude NUMERIC(9, 6) DEFAULT NULL,
                longitude NUMERIC(9, 6) DEFAULT NULL,
                external_geoname_id VARCHAR(32) DEFAULT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                country_id UUID NOT NULL,
                subdivision_id UUID DEFAULT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_D95DB16B390BCDF9 ON cities (external_geoname_id)');
        $this->addSql('CREATE INDEX cities_country_canonical_name_idx ON cities (country_id, canonical_name)');
        $this->addSql('CREATE INDEX IDX_D95DB16BF92F3E70 ON cities (country_id)');
        $this->addSql('CREATE INDEX IDX_D95DB16BE05F13C ON cities (subdivision_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE city_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                name VARCHAR(180) NOT NULL,
                slug VARCHAR(200) DEFAULT NULL,
                city_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX city_translations_locale ON city_translations (city_id, locale)');
        $this->addSql('CREATE INDEX IDX_562B73088BAC62AF ON city_translations (city_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE conversation_participants (
                id UUID NOT NULL,
                last_read_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    conversation_id UUID NOT NULL,
                    user_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX conversation_participants_unique ON conversation_participants (conversation_id, user_id)
        SQL);
        $this->addSql('CREATE INDEX IDX_21821ED39AC0396 ON conversation_participants (conversation_id)');
        $this->addSql('CREATE INDEX IDX_21821ED3A76ED395 ON conversation_participants (user_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE conversations (
                id UUID NOT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    listing_id UUID DEFAULT NULL,
                    booking_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_C2521BF1D4619D1A ON conversations (listing_id)');
        $this->addSql('CREATE INDEX IDX_C2521BF13301C60 ON conversations (booking_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE countries (
                id UUID NOT NULL,
                iso2 CHAR(2) NOT NULL,
                iso3 CHAR(3) DEFAULT NULL,
                numeric_code CHAR(3) DEFAULT NULL,
                default_currency_code CHAR(3) DEFAULT NULL,
                default_locale VARCHAR(35) DEFAULT NULL,
                default_timezone VARCHAR(64) DEFAULT NULL,
                phone_calling_code VARCHAR(8) DEFAULT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                is_supported_for_listings BOOLEAN DEFAULT false NOT NULL,
                is_supported_for_bookings BOOLEAN DEFAULT false NOT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5D66EBAD1B6F9774 ON countries (iso2)');
        $this->addSql(<<<'SQL'
            CREATE TABLE country_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                name VARCHAR(150) NOT NULL,
                official_name VARCHAR(200) DEFAULT NULL,
                country_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX country_translations_locale ON country_translations (country_id, locale)');
        $this->addSql('CREATE INDEX IDX_CA145695F92F3E70 ON country_translations (country_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE currencies (
                id UUID NOT NULL,
                code CHAR(3) NOT NULL,
                numeric_code CHAR(3) DEFAULT NULL,
                name VARCHAR(100) NOT NULL,
                symbol VARCHAR(12) DEFAULT NULL,
                minor_unit SMALLINT NOT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                is_default BOOLEAN DEFAULT false NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_37C4469377153098 ON currencies (code)');
        $this->addSql('CREATE UNIQUE INDEX currencies_one_default ON currencies (is_default) WHERE is_default');
        $this->addSql(<<<'SQL'
            CREATE TABLE currency_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                display_name VARCHAR(100) NOT NULL,
                display_symbol VARCHAR(12) DEFAULT NULL,
                currency_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX currency_translations_locale ON currency_translations (currency_id, locale)
        SQL);
        $this->addSql('CREATE INDEX IDX_67D7A1F738248176 ON currency_translations (currency_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE district_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                name VARCHAR(180) NOT NULL,
                slug VARCHAR(200) DEFAULT NULL,
                district_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX district_translations_locale ON district_translations (district_id, locale)
        SQL);
        $this->addSql('CREATE INDEX IDX_999EE0A4B08FA272 ON district_translations (district_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE districts (
                id UUID NOT NULL,
                canonical_name VARCHAR(180) NOT NULL,
                slug VARCHAR(200) DEFAULT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                city_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_68E318DC8BAC62AF ON districts (city_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE exchange_rate_sources (
                id UUID NOT NULL,
                code VARCHAR(50) NOT NULL,
                name VARCHAR(120) NOT NULL,
                source_url TEXT DEFAULT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_A4269F2077153098 ON exchange_rate_sources (code)');
        $this->addSql(<<<'SQL'
            CREATE TABLE exchange_rates (
                id UUID NOT NULL,
                rate NUMERIC(24, 12) NOT NULL,
                rate_date DATE NOT NULL,
                fetched_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    base_currency_id UUID NOT NULL,
                    quote_currency_id UUID NOT NULL,
                    source_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX exchange_rates_daily ON exchange_rates (
                base_currency_id, quote_currency_id,
                rate_date, source_id
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_5AE3E7743101778E ON exchange_rates (base_currency_id)');
        $this->addSql('CREATE INDEX IDX_5AE3E7746427BC08 ON exchange_rates (quote_currency_id)');
        $this->addSql('CREATE INDEX IDX_5AE3E774953C1C61 ON exchange_rates (source_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE fee_type_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                name VARCHAR(120) NOT NULL,
                fee_type_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX fee_type_translations_locale ON fee_type_translations (fee_type_id, locale)
        SQL);
        $this->addSql('CREATE INDEX IDX_6FD286CF26FA54CF ON fee_type_translations (fee_type_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE fee_types (
                id UUID NOT NULL,
                code VARCHAR(60) NOT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_EA3FE51277153098 ON fee_types (code)');
        $this->addSql(<<<'SQL'
            CREATE TABLE invoice_lines (
                id UUID NOT NULL,
                description VARCHAR(255) NOT NULL,
                quantity NUMERIC(12, 3) NOT NULL,
                unit_amount_minor BIGINT NOT NULL,
                tax_rate NUMERIC(8, 5) DEFAULT NULL,
                tax_amount_minor BIGINT NOT NULL,
                line_total_minor BIGINT NOT NULL,
                source_type VARCHAR(50) DEFAULT NULL,
                source_id UUID DEFAULT NULL,
                invoice_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_72DBDC232989F1FD ON invoice_lines (invoice_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE invoices (
                id UUID NOT NULL,
                public_number VARCHAR(50) DEFAULT NULL,
                subtotal_minor BIGINT NOT NULL,
                tax_total_minor BIGINT NOT NULL,
                total_minor BIGINT NOT NULL,
                status VARCHAR(30) DEFAULT 'draft' NOT NULL,
                issued_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    due_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    paid_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    billing_address_snapshot JSONB NOT NULL,
                    created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    customer_user_id UUID DEFAULT NULL,
                    customer_organization_id UUID DEFAULT NULL,
                    currency_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_6A2F2F959661B0EB ON invoices (public_number)');
        $this->addSql('CREATE INDEX invoices_status_due_at_idx ON invoices (status, due_at)');
        $this->addSql('CREATE INDEX IDX_6A2F2F95BBB3772B ON invoices (customer_user_id)');
        $this->addSql('CREATE INDEX IDX_6A2F2F9549E0E544 ON invoices (customer_organization_id)');
        $this->addSql('CREATE INDEX IDX_6A2F2F9538248176 ON invoices (currency_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE listing_fees (
                id UUID NOT NULL,
                calculation_type VARCHAR(30) NOT NULL,
                amount_minor BIGINT DEFAULT NULL,
                percentage NUMERIC(8, 5) DEFAULT NULL,
                is_mandatory BOOLEAN DEFAULT true NOT NULL,
                valid_from DATE DEFAULT NULL,
                valid_to DATE DEFAULT NULL,
                listing_id UUID NOT NULL,
                fee_type_id UUID NOT NULL,
                currency_id UUID DEFAULT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_F76D16B9D4619D1A ON listing_fees (listing_id)');
        $this->addSql('CREATE INDEX IDX_F76D16B926FA54CF ON listing_fees (fee_type_id)');
        $this->addSql('CREATE INDEX IDX_F76D16B938248176 ON listing_fees (currency_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE listing_media (
                id UUID NOT NULL,
                sort_order INT DEFAULT 0 NOT NULL,
                is_cover BOOLEAN DEFAULT false NOT NULL,
                caption TEXT DEFAULT NULL,
                alt_text TEXT DEFAULT NULL,
                listing_id UUID NOT NULL,
                media_asset_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX listing_media_unique ON listing_media (listing_id, media_asset_id)');
        $this->addSql('CREATE UNIQUE INDEX listing_media_cover ON listing_media (listing_id) WHERE is_cover');
        $this->addSql('CREATE INDEX IDX_9CC27980D4619D1A ON listing_media (listing_id)');
        $this->addSql('CREATE INDEX IDX_9CC27980ABB37F3 ON listing_media (media_asset_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE listing_media_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                caption TEXT DEFAULT NULL,
                alt_text TEXT DEFAULT NULL,
                listing_media_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX listing_media_translations_locale ON listing_media_translations (listing_media_id, locale)
        SQL);
        $this->addSql('CREATE INDEX IDX_A737DB8ACE3BF0F ON listing_media_translations (listing_media_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE listing_price_rules (
                id UUID NOT NULL,
                amount_minor BIGINT NOT NULL,
                price_unit VARCHAR(30) NOT NULL,
                valid_from DATE DEFAULT NULL,
                valid_to DATE DEFAULT NULL,
                minimum_quantity INT DEFAULT NULL,
                maximum_quantity INT DEFAULT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    listing_id UUID NOT NULL,
                    currency_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_F54D480ED4619D1A ON listing_price_rules (listing_id)');
        $this->addSql('CREATE INDEX IDX_F54D480E38248176 ON listing_price_rules (currency_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE listing_purpose_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                name VARCHAR(120) NOT NULL,
                listing_purpose_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX listing_purpose_translations_locale ON listing_purpose_translations (listing_purpose_id, locale)
        SQL);
        $this->addSql('CREATE INDEX IDX_76AB431A9AE6645 ON listing_purpose_translations (listing_purpose_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE listing_purposes (
                id UUID NOT NULL,
                code VARCHAR(40) NOT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CA12113277153098 ON listing_purposes (code)');
        $this->addSql(<<<'SQL'
            CREATE TABLE listing_seasonal_prices (
                id UUID NOT NULL,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                amount_minor BIGINT NOT NULL,
                minimum_nights SMALLINT DEFAULT NULL,
                priority SMALLINT DEFAULT 0 NOT NULL,
                listing_id UUID NOT NULL,
                currency_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_CAE5133DD4619D1A ON listing_seasonal_prices (listing_id)');
        $this->addSql('CREATE INDEX IDX_CAE5133D38248176 ON listing_seasonal_prices (currency_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE listing_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                title VARCHAR(180) NOT NULL,
                slug VARCHAR(220) NOT NULL,
                short_description VARCHAR(500) DEFAULT NULL,
                description TEXT NOT NULL,
                location_description TEXT DEFAULT NULL,
                translation_status VARCHAR(30) DEFAULT 'untranslated' NOT NULL,
                translated_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    listing_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX listing_translations_slug ON listing_translations (locale, slug)');
        $this->addSql('CREATE UNIQUE INDEX listing_translations_locale ON listing_translations (listing_id, locale)');
        $this->addSql('CREATE INDEX IDX_4385F486D4619D1A ON listing_translations (listing_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE listings (
                id UUID NOT NULL,
                public_reference VARCHAR(32) NOT NULL,
                status VARCHAR(30) DEFAULT 'draft' NOT NULL,
                publication_locale VARCHAR(35) NOT NULL,
                price_amount_minor BIGINT DEFAULT NULL,
                price_period VARCHAR(30) DEFAULT NULL,
                minimum_stay_nights SMALLINT DEFAULT NULL,
                maximum_stay_nights SMALLINT DEFAULT NULL,
                booking_mode VARCHAR(30) DEFAULT NULL,
                published_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    expires_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    is_featured BOOLEAN DEFAULT false NOT NULL,
                    is_verified BOOLEAN DEFAULT false NOT NULL,
                    deleted_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    property_id UUID NOT NULL,
                    owner_profile_id UUID NOT NULL,
                    organization_id UUID DEFAULT NULL,
                    listing_purpose_id UUID NOT NULL,
                    country_id UUID NOT NULL,
                    currency_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9A7BD98E83849292 ON listings (public_reference)');
        $this->addSql('CREATE INDEX listings_status_published_at_idx ON listings (status, published_at)');
        $this->addSql(<<<'SQL'
            CREATE INDEX listings_country_listing_purpose_status_idx ON listings (
                country_id, listing_purpose_id, status
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX listings_currency_price_amount_minor_idx ON listings (currency_id, price_amount_minor)
        SQL);
        $this->addSql('CREATE INDEX listings_expires_at_idx ON listings (expires_at)');
        $this->addSql('CREATE INDEX IDX_9A7BD98E549213EC ON listings (property_id)');
        $this->addSql('CREATE INDEX IDX_9A7BD98E9E908BFD ON listings (owner_profile_id)');
        $this->addSql('CREATE INDEX IDX_9A7BD98E32C8A3DE ON listings (organization_id)');
        $this->addSql('CREATE INDEX IDX_9A7BD98E9AE6645 ON listings (listing_purpose_id)');
        $this->addSql('CREATE INDEX IDX_9A7BD98EF92F3E70 ON listings (country_id)');
        $this->addSql('CREATE INDEX IDX_9A7BD98E38248176 ON listings (currency_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE locales (
                id UUID NOT NULL,
                code VARCHAR(35) NOT NULL,
                language_code VARCHAR(8) NOT NULL,
                region_code VARCHAR(8) DEFAULT NULL,
                script_code VARCHAR(8) DEFAULT NULL,
                native_name VARCHAR(100) NOT NULL,
                english_name VARCHAR(100) DEFAULT NULL,
                text_direction VARCHAR(30) DEFAULT 'ltr' NOT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                is_default BOOLEAN DEFAULT false NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_E59B54BB77153098 ON locales (code)');
        $this->addSql('CREATE UNIQUE INDEX locales_one_default ON locales (is_default) WHERE is_default');
        $this->addSql(<<<'SQL'
            CREATE TABLE media_assets (
                id UUID NOT NULL,
                storage_provider VARCHAR(40) NOT NULL,
                storage_key TEXT NOT NULL,
                original_filename VARCHAR(255) DEFAULT NULL,
                mime_type VARCHAR(120) NOT NULL,
                file_size BIGINT NOT NULL,
                width INT DEFAULT NULL,
                height INT DEFAULT NULL,
                checksum VARCHAR(128) DEFAULT NULL,
                status VARCHAR(30) DEFAULT 'pending' NOT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    created_by_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX media_assets_key ON media_assets (storage_provider, storage_key)');
        $this->addSql('CREATE INDEX IDX_C5A8E750B03A8386 ON media_assets (created_by_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE messages (
                id UUID NOT NULL,
                body TEXT NOT NULL,
                message_type VARCHAR(30) DEFAULT 'text' NOT NULL,
                sent_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    edited_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    deleted_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    conversation_id UUID NOT NULL,
                    sender_user_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX messages_conversation_sent_at_idx ON messages (conversation_id, sent_at)');
        $this->addSql('CREATE INDEX IDX_DB021E969AC0396 ON messages (conversation_id)');
        $this->addSql('CREATE INDEX IDX_DB021E962A98155E ON messages (sender_user_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE money_conversion_snapshots (
                id UUID NOT NULL,
                source_amount_minor BIGINT NOT NULL,
                exchange_rate NUMERIC(24, 12) NOT NULL,
                target_amount_minor BIGINT NOT NULL,
                rate_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    source_currency_id UUID NOT NULL,
                    target_currency_id UUID NOT NULL,
                    rate_source_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_D9ED3D0545BD1D6 ON money_conversion_snapshots (source_currency_id)');
        $this->addSql('CREATE INDEX IDX_D9ED3D05BF1ECE7C ON money_conversion_snapshots (target_currency_id)');
        $this->addSql('CREATE INDEX IDX_D9ED3D05343A580F ON money_conversion_snapshots (rate_source_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE organization_members (
                id UUID NOT NULL,
                role VARCHAR(30) NOT NULL,
                permissions JSONB DEFAULT NULL,
                joined_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    revoked_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    organization_id UUID NOT NULL,
                    user_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX organization_members_active ON organization_members (organization_id, user_id)
            WHERE
                (revoked_at IS NULL)
        SQL);
        $this->addSql('CREATE INDEX IDX_88725ABC32C8A3DE ON organization_members (organization_id)');
        $this->addSql('CREATE INDEX IDX_88725ABCA76ED395 ON organization_members (user_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE organizations (
                id UUID NOT NULL,
                legal_name VARCHAR(200) NOT NULL,
                display_name VARCHAR(200) NOT NULL,
                organization_type VARCHAR(30) NOT NULL,
                registration_number VARCHAR(100) DEFAULT NULL,
                tax_identifier_encrypted TEXT DEFAULT NULL,
                website_url TEXT DEFAULT NULL,
                status VARCHAR(30) DEFAULT 'pending' NOT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    registration_country_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX organizations_registration_country_registration_number_idx ON organizations (
                registration_country_id, registration_number
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_427C1C7FC414F759 ON organizations (registration_country_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE owner_profiles (
                id UUID NOT NULL,
                public_name VARCHAR(180) NOT NULL,
                description TEXT DEFAULT NULL,
                verification_status VARCHAR(30) DEFAULT 'unverified' NOT NULL,
                response_time_minutes INT DEFAULT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    user_id UUID DEFAULT NULL,
                    organization_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9DD03CF3A76ED395 ON owner_profiles (user_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9DD03CF332C8A3DE ON owner_profiles (organization_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE payment_providers (
                id UUID NOT NULL,
                code VARCHAR(50) NOT NULL,
                name VARCHAR(120) NOT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_A10CFB3F77153098 ON payment_providers (code)');
        $this->addSql(<<<'SQL'
            CREATE TABLE payment_transactions (
                id UUID NOT NULL,
                public_reference VARCHAR(40) NOT NULL,
                purpose VARCHAR(30) NOT NULL,
                amount_minor BIGINT NOT NULL,
                status VARCHAR(30) DEFAULT 'pending' NOT NULL,
                provider_transaction_id VARCHAR(180) DEFAULT NULL,
                idempotency_key VARCHAR(120) NOT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    payer_user_id UUID NOT NULL,
                    subscription_id UUID DEFAULT NULL,
                    booking_id UUID DEFAULT NULL,
                    invoice_id UUID DEFAULT NULL,
                    currency_id UUID NOT NULL,
                    provider_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8C58AD5683849292 ON payment_transactions (public_reference)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8C58AD567FD1C147 ON payment_transactions (idempotency_key)');
        $this->addSql(<<<'SQL'
            CREATE INDEX payment_transactions_status_created_at_idx ON payment_transactions (status, created_at)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX payment_transactions_provider ON payment_transactions (
                provider_id, provider_transaction_id
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_8C58AD56DC87BFF1 ON payment_transactions (payer_user_id)');
        $this->addSql('CREATE INDEX IDX_8C58AD569A1887DC ON payment_transactions (subscription_id)');
        $this->addSql('CREATE INDEX IDX_8C58AD563301C60 ON payment_transactions (booking_id)');
        $this->addSql('CREATE INDEX IDX_8C58AD562989F1FD ON payment_transactions (invoice_id)');
        $this->addSql('CREATE INDEX IDX_8C58AD5638248176 ON payment_transactions (currency_id)');
        $this->addSql('CREATE INDEX IDX_8C58AD56A53A8AA ON payment_transactions (provider_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE properties (
                id UUID NOT NULL,
                internal_reference VARCHAR(80) DEFAULT NULL,
                bedroom_count SMALLINT DEFAULT NULL,
                bed_count SMALLINT DEFAULT NULL,
                bathroom_count NUMERIC(4, 1) DEFAULT NULL,
                room_count NUMERIC(5, 1) DEFAULT NULL,
                floor_number VARCHAR(20) DEFAULT NULL,
                floor_count SMALLINT DEFAULT NULL,
                construction_year SMALLINT DEFAULT NULL,
                living_area_value NUMERIC(12, 3) DEFAULT NULL,
                living_area_unit VARCHAR(30) DEFAULT NULL,
                land_area_value NUMERIC(12, 3) DEFAULT NULL,
                land_area_unit VARCHAR(30) DEFAULT NULL,
                max_guests SMALLINT DEFAULT NULL,
                parking_spaces SMALLINT DEFAULT NULL,
                is_furnished BOOLEAN DEFAULT NULL,
                deleted_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    owner_profile_id UUID NOT NULL,
                    address_id UUID NOT NULL,
                    property_type_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX properties_reference ON properties (owner_profile_id, internal_reference)');
        $this->addSql('CREATE INDEX IDX_87C331C79E908BFD ON properties (owner_profile_id)');
        $this->addSql('CREATE INDEX IDX_87C331C7F5B7AF75 ON properties (address_id)');
        $this->addSql('CREATE INDEX IDX_87C331C79C81C6EB ON properties (property_type_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE property_amenities (
                id UUID NOT NULL,
                property_id UUID NOT NULL,
                amenity_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX property_amenities_unique ON property_amenities (property_id, amenity_id)');
        $this->addSql('CREATE INDEX IDX_9A9F56CA549213EC ON property_amenities (property_id)');
        $this->addSql('CREATE INDEX IDX_9A9F56CA9F9F1305 ON property_amenities (amenity_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE property_type_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                name VARCHAR(120) NOT NULL,
                description TEXT DEFAULT NULL,
                property_type_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX property_type_translations_locale ON property_type_translations (property_type_id, locale)
        SQL);
        $this->addSql('CREATE INDEX IDX_B838D2F59C81C6EB ON property_type_translations (property_type_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE property_types (
                id UUID NOT NULL,
                code VARCHAR(60) NOT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                sort_order INT DEFAULT 0 NOT NULL,
                parent_id UUID DEFAULT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9F23483D77153098 ON property_types (code)');
        $this->addSql('CREATE INDEX IDX_9F23483D727ACA70 ON property_types (parent_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE provider_webhook_events (
                id UUID NOT NULL,
                provider_event_id VARCHAR(180) NOT NULL,
                event_type VARCHAR(120) NOT NULL,
                payload JSONB NOT NULL,
                status VARCHAR(30) DEFAULT 'received' NOT NULL,
                attempt_count SMALLINT DEFAULT 0 NOT NULL,
                received_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    processed_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    provider_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX provider_webhook_events_status_received_at_idx ON provider_webhook_events (status, received_at)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX provider_webhook_events_unique ON provider_webhook_events (provider_id, provider_event_id)
        SQL);
        $this->addSql('CREATE INDEX IDX_2209819FA53A8AA ON provider_webhook_events (provider_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE reference_imports (
                id UUID NOT NULL,
                reference VARCHAR(60) NOT NULL,
                source VARCHAR(120) NOT NULL,
                source_version VARCHAR(60) NOT NULL,
                added_count INT NOT NULL,
                updated_count INT NOT NULL,
                disabled_count INT NOT NULL,
                method VARCHAR(120) NOT NULL,
                errors JSONB DEFAULT NULL,
                imported_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX reference_imports_reference_imported_at_idx ON reference_imports (reference, imported_at)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE refunds (
                id UUID NOT NULL,
                amount_minor BIGINT NOT NULL,
                reason VARCHAR(255) DEFAULT NULL,
                status VARCHAR(30) DEFAULT 'pending' NOT NULL,
                provider_refund_id VARCHAR(180) DEFAULT NULL,
                idempotency_key VARCHAR(120) NOT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    payment_transaction_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_7EE53AD97FD1C147 ON refunds (idempotency_key)');
        $this->addSql('CREATE INDEX IDX_7EE53AD9CAE8710B ON refunds (payment_transaction_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE review_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                body TEXT NOT NULL,
                translation_status VARCHAR(30) DEFAULT 'untranslated' NOT NULL,
                review_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX review_translations_locale ON review_translations (review_id, locale)');
        $this->addSql('CREATE INDEX IDX_9F7A217C3E2E969B ON review_translations (review_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE reviews (
                id UUID NOT NULL,
                rating SMALLINT NOT NULL,
                body TEXT DEFAULT NULL,
                source_locale VARCHAR(35) NOT NULL,
                status VARCHAR(30) DEFAULT 'pending' NOT NULL,
                published_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    booking_id UUID NOT NULL,
                    listing_id UUID NOT NULL,
                    author_user_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX reviews_listing_status_idx ON reviews (listing_id, status)');
        $this->addSql('CREATE UNIQUE INDEX reviews_unique ON reviews (booking_id, author_user_id)');
        $this->addSql('CREATE INDEX IDX_6970EB0F3301C60 ON reviews (booking_id)');
        $this->addSql('CREATE INDEX IDX_6970EB0FD4619D1A ON reviews (listing_id)');
        $this->addSql('CREATE INDEX IDX_6970EB0FE2544CD6 ON reviews (author_user_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE roles (
                id UUID NOT NULL,
                code VARCHAR(40) NOT NULL,
                name VARCHAR(120) NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B63E2EC777153098 ON roles (code)');
        $this->addSql(<<<'SQL'
            CREATE TABLE subdivisions (
                id UUID NOT NULL,
                code VARCHAR(32) DEFAULT NULL,
                level SMALLINT NOT NULL,
                name VARCHAR(150) NOT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                country_id UUID NOT NULL,
                parent_id UUID DEFAULT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX subdivisions_code ON subdivisions (country_id, code)');
        $this->addSql('CREATE INDEX IDX_95ABA708F92F3E70 ON subdivisions (country_id)');
        $this->addSql('CREATE INDEX IDX_95ABA708727ACA70 ON subdivisions (parent_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE subscription_items (
                id UUID NOT NULL,
                started_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    ended_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    status VARCHAR(30) DEFAULT 'active' NOT NULL,
                    subscription_id UUID NOT NULL,
                    listing_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX subscription_items_active ON subscription_items (listing_id)
            WHERE
                (ended_at IS NULL)
        SQL);
        $this->addSql('CREATE INDEX IDX_1B26E83E9A1887DC ON subscription_items (subscription_id)');
        $this->addSql('CREATE INDEX IDX_1B26E83ED4619D1A ON subscription_items (listing_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE subscription_plan_translations (
                id UUID NOT NULL,
                locale VARCHAR(35) NOT NULL,
                name VARCHAR(120) NOT NULL,
                description TEXT DEFAULT NULL,
                subscription_plan_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX subscription_plan_translations_locale ON subscription_plan_translations (subscription_plan_id, locale)
        SQL);
        $this->addSql('CREATE INDEX IDX_F685DC839B8CE200 ON subscription_plan_translations (subscription_plan_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE subscription_plans (
                id UUID NOT NULL,
                code VARCHAR(60) NOT NULL,
                billing_interval VARCHAR(30) NOT NULL,
                interval_count SMALLINT DEFAULT 1 NOT NULL,
                price_amount_minor BIGINT NOT NULL,
                listing_quota INT DEFAULT NULL,
                photo_quota INT DEFAULT NULL,
                trial_days SMALLINT DEFAULT 0 NOT NULL,
                is_active BOOLEAN DEFAULT true NOT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    currency_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_CF5F99A277153098 ON subscription_plans (code)');
        $this->addSql('CREATE INDEX IDX_CF5F99A238248176 ON subscription_plans (currency_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE subscriptions (
                id UUID NOT NULL,
                status VARCHAR(30) DEFAULT 'pending' NOT NULL,
                unit_price_amount_minor BIGINT NOT NULL,
                started_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    current_period_start TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    current_period_end TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    trial_ends_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    cancel_at_period_end BOOLEAN DEFAULT false NOT NULL,
                    cancelled_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    provider VARCHAR(50) DEFAULT NULL,
                    provider_subscription_id VARCHAR(180) DEFAULT NULL,
                    created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    owner_profile_id UUID NOT NULL,
                    subscription_plan_id UUID NOT NULL,
                    currency_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX subscriptions_status_current_period_end_idx ON subscriptions (status, current_period_end)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX subscriptions_provider ON subscriptions (
                provider, provider_subscription_id
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_4778A019E908BFD ON subscriptions (owner_profile_id)');
        $this->addSql('CREATE INDEX IDX_4778A019B8CE200 ON subscriptions (subscription_plan_id)');
        $this->addSql('CREATE INDEX IDX_4778A0138248176 ON subscriptions (currency_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE translation_jobs (
                id UUID NOT NULL,
                entity_type VARCHAR(80) NOT NULL,
                entity_id UUID NOT NULL,
                source_locale VARCHAR(35) NOT NULL,
                target_locale VARCHAR(35) NOT NULL,
                status VARCHAR(30) DEFAULT 'pending' NOT NULL,
                provider VARCHAR(80) DEFAULT NULL,
                requested_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    completed_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    error_message TEXT DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX translation_jobs_entity_type_entity_idx ON translation_jobs (entity_type, entity_id)
        SQL);
        $this->addSql('CREATE INDEX translation_jobs_status_idx ON translation_jobs (status)');
        $this->addSql(<<<'SQL'
            CREATE TABLE user_addresses (
                id UUID NOT NULL,
                address_type VARCHAR(30) NOT NULL,
                is_primary BOOLEAN DEFAULT false NOT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    user_id UUID NOT NULL,
                    address_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX user_addresses_unique ON user_addresses (
                user_id, address_id, address_type
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX user_addresses_primary ON user_addresses (user_id, address_type)
            WHERE
                is_primary
        SQL);
        $this->addSql('CREATE INDEX IDX_6F2AF8F2A76ED395 ON user_addresses (user_id)');
        $this->addSql('CREATE INDEX IDX_6F2AF8F2F5B7AF75 ON user_addresses (address_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE user_contact_methods (
                id UUID NOT NULL,
                type VARCHAR(30) NOT NULL,
                value_encrypted TEXT DEFAULT NULL,
                value_normalized VARCHAR(255) DEFAULT NULL,
                is_verified BOOLEAN DEFAULT false NOT NULL,
                verified_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    is_primary BOOLEAN DEFAULT false NOT NULL,
                    created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    user_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX user_contact_methods_primary ON user_contact_methods (user_id, type)
            WHERE
                is_primary
        SQL);
        $this->addSql('CREATE INDEX IDX_DE11BA67A76ED395 ON user_contact_methods (user_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE user_currency_preferences (
                id UUID NOT NULL,
                is_primary BOOLEAN DEFAULT true NOT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    user_id UUID NOT NULL,
                    currency_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX user_currency_preferences_unique ON user_currency_preferences (user_id, currency_id)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX user_currency_preferences_primary ON user_currency_preferences (user_id)
            WHERE
                is_primary
        SQL);
        $this->addSql('CREATE INDEX IDX_E6F87B2BA76ED395 ON user_currency_preferences (user_id)');
        $this->addSql('CREATE INDEX IDX_E6F87B2B38248176 ON user_currency_preferences (currency_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE user_favorites (
                id UUID NOT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    user_id UUID NOT NULL,
                    listing_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX user_favorites_unique ON user_favorites (user_id, listing_id)');
        $this->addSql('CREATE INDEX IDX_E489ED11A76ED395 ON user_favorites (user_id)');
        $this->addSql('CREATE INDEX IDX_E489ED11D4619D1A ON user_favorites (listing_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE user_locale_preferences (
                id UUID NOT NULL,
                is_primary BOOLEAN DEFAULT false NOT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    user_id UUID NOT NULL,
                    locale_id UUID NOT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX user_locale_preferences_unique ON user_locale_preferences (user_id, locale_id)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX user_locale_preferences_primary ON user_locale_preferences (user_id)
            WHERE
                is_primary
        SQL);
        $this->addSql('CREATE INDEX IDX_17EBFE64A76ED395 ON user_locale_preferences (user_id)');
        $this->addSql('CREATE INDEX IDX_17EBFE64E559DFD1 ON user_locale_preferences (locale_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE user_profiles (
                id UUID NOT NULL,
                first_name VARCHAR(120) DEFAULT NULL,
                last_name VARCHAR(120) DEFAULT NULL,
                display_name VARCHAR(160) DEFAULT NULL,
                birth_date DATE DEFAULT NULL,
                bio TEXT DEFAULT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    user_id UUID NOT NULL,
                    profile_photo_media_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_6BBD6130A76ED395 ON user_profiles (user_id)');
        $this->addSql('CREATE INDEX IDX_6BBD6130E2E903EA ON user_profiles (profile_photo_media_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE user_roles (
                id UUID NOT NULL,
                created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    user_id UUID NOT NULL,
                    role_id UUID NOT NULL,
                    granted_by_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX user_roles_unique ON user_roles (user_id, role_id)');
        $this->addSql('CREATE INDEX IDX_54FCD59FA76ED395 ON user_roles (user_id)');
        $this->addSql('CREATE INDEX IDX_54FCD59FD60322AC ON user_roles (role_id)');
        $this->addSql('CREATE INDEX IDX_54FCD59F3151C11F ON user_roles (granted_by_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE users (
                id UUID NOT NULL,
                email VARCHAR(254) NOT NULL,
                email_normalized VARCHAR(254) NOT NULL,
                password_hash VARCHAR(255) DEFAULT NULL,
                status VARCHAR(30) DEFAULT 'pending' NOT NULL,
                email_verified_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    last_login_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    deleted_at TIMESTAMP(0)
                WITH
                    TIME ZONE DEFAULT NULL,
                    created_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    updated_at TIMESTAMP(0)
                WITH
                    TIME ZONE NOT NULL,
                    preferred_locale_id UUID DEFAULT NULL,
                    preferred_currency_id UUID DEFAULT NULL,
                    PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1483A5E9E7927C74 ON users (email)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1483A5E9D5AE72C8 ON users (email_normalized)');
        $this->addSql('CREATE INDEX IDX_1483A5E938426524 ON users (preferred_locale_id)');
        $this->addSql('CREATE INDEX IDX_1483A5E97A5B1307 ON users (preferred_currency_id)');
        $this->addSql(<<<'SQL'
            ALTER TABLE
                address_translations
            ADD
                CONSTRAINT FK_CA160E9CF5B7AF75 FOREIGN KEY (address_id) REFERENCES addresses (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                addresses
            ADD
                CONSTRAINT FK_6FCA7516F92F3E70 FOREIGN KEY (country_id) REFERENCES countries (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                addresses
            ADD
                CONSTRAINT FK_6FCA7516E05F13C FOREIGN KEY (subdivision_id) REFERENCES subdivisions (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                addresses
            ADD
                CONSTRAINT FK_6FCA75168BAC62AF FOREIGN KEY (city_id) REFERENCES cities (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                addresses
            ADD
                CONSTRAINT FK_6FCA7516B08FA272 FOREIGN KEY (district_id) REFERENCES districts (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                amenity_translations
            ADD
                CONSTRAINT FK_975AD2C59F9F1305 FOREIGN KEY (amenity_id) REFERENCES amenities (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                audit_logs
            ADD
                CONSTRAINT FK_D62F285810DAF24A FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE
            SET
                NULL NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                availability_blocks
            ADD
                CONSTRAINT FK_BF98C1A4A40A2C8 FOREIGN KEY (calendar_id) REFERENCES availability_calendars (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                availability_blocks
            ADD
                CONSTRAINT FK_BF98C1A43301C60 FOREIGN KEY (booking_id) REFERENCES bookings (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                availability_blocks
            ADD
                CONSTRAINT FK_BF98C1A4B03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) ON DELETE
            SET
                NULL NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                availability_calendars
            ADD
                CONSTRAINT FK_FEF453C9D4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                booking_price_lines
            ADD
                CONSTRAINT FK_43535F3F3301C60 FOREIGN KEY (booking_id) REFERENCES bookings (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                booking_price_lines
            ADD
                CONSTRAINT FK_43535F3F38248176 FOREIGN KEY (currency_id) REFERENCES currencies (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                booking_status_history
            ADD
                CONSTRAINT FK_B405FC3E3301C60 FOREIGN KEY (booking_id) REFERENCES bookings (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                booking_status_history
            ADD
                CONSTRAINT FK_B405FC3E828AD0A0 FOREIGN KEY (changed_by_id) REFERENCES users (id) ON DELETE
            SET
                NULL NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                booking_terms_snapshots
            ADD
                CONSTRAINT FK_6B9DF063301C60 FOREIGN KEY (booking_id) REFERENCES bookings (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                bookings
            ADD
                CONSTRAINT FK_7A853C35D4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                bookings
            ADD
                CONSTRAINT FK_7A853C359E908BFD FOREIGN KEY (owner_profile_id) REFERENCES owner_profiles (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                bookings
            ADD
                CONSTRAINT FK_7A853C35E7AB17D9 FOREIGN KEY (guest_user_id) REFERENCES users (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                bookings
            ADD
                CONSTRAINT FK_7A853C3538248176 FOREIGN KEY (currency_id) REFERENCES currencies (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                cities
            ADD
                CONSTRAINT FK_D95DB16BF92F3E70 FOREIGN KEY (country_id) REFERENCES countries (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                cities
            ADD
                CONSTRAINT FK_D95DB16BE05F13C FOREIGN KEY (subdivision_id) REFERENCES subdivisions (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                city_translations
            ADD
                CONSTRAINT FK_562B73088BAC62AF FOREIGN KEY (city_id) REFERENCES cities (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                conversation_participants
            ADD
                CONSTRAINT FK_21821ED39AC0396 FOREIGN KEY (conversation_id) REFERENCES conversations (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                conversation_participants
            ADD
                CONSTRAINT FK_21821ED3A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                conversations
            ADD
                CONSTRAINT FK_C2521BF1D4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE
            SET
                NULL NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                conversations
            ADD
                CONSTRAINT FK_C2521BF13301C60 FOREIGN KEY (booking_id) REFERENCES bookings (id) ON DELETE
            SET
                NULL NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                country_translations
            ADD
                CONSTRAINT FK_CA145695F92F3E70 FOREIGN KEY (country_id) REFERENCES countries (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                currency_translations
            ADD
                CONSTRAINT FK_67D7A1F738248176 FOREIGN KEY (currency_id) REFERENCES currencies (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                district_translations
            ADD
                CONSTRAINT FK_999EE0A4B08FA272 FOREIGN KEY (district_id) REFERENCES districts (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                districts
            ADD
                CONSTRAINT FK_68E318DC8BAC62AF FOREIGN KEY (city_id) REFERENCES cities (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                exchange_rates
            ADD
                CONSTRAINT FK_5AE3E7743101778E FOREIGN KEY (base_currency_id) REFERENCES currencies (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                exchange_rates
            ADD
                CONSTRAINT FK_5AE3E7746427BC08 FOREIGN KEY (quote_currency_id) REFERENCES currencies (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                exchange_rates
            ADD
                CONSTRAINT FK_5AE3E774953C1C61 FOREIGN KEY (source_id) REFERENCES exchange_rate_sources (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                fee_type_translations
            ADD
                CONSTRAINT FK_6FD286CF26FA54CF FOREIGN KEY (fee_type_id) REFERENCES fee_types (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                invoice_lines
            ADD
                CONSTRAINT FK_72DBDC232989F1FD FOREIGN KEY (invoice_id) REFERENCES invoices (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                invoices
            ADD
                CONSTRAINT FK_6A2F2F95BBB3772B FOREIGN KEY (customer_user_id) REFERENCES users (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                invoices
            ADD
                CONSTRAINT FK_6A2F2F9549E0E544 FOREIGN KEY (customer_organization_id) REFERENCES organizations (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                invoices
            ADD
                CONSTRAINT FK_6A2F2F9538248176 FOREIGN KEY (currency_id) REFERENCES currencies (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listing_fees
            ADD
                CONSTRAINT FK_F76D16B9D4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listing_fees
            ADD
                CONSTRAINT FK_F76D16B926FA54CF FOREIGN KEY (fee_type_id) REFERENCES fee_types (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listing_fees
            ADD
                CONSTRAINT FK_F76D16B938248176 FOREIGN KEY (currency_id) REFERENCES currencies (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listing_media
            ADD
                CONSTRAINT FK_9CC27980D4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listing_media
            ADD
                CONSTRAINT FK_9CC27980ABB37F3 FOREIGN KEY (media_asset_id) REFERENCES media_assets (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listing_media_translations
            ADD
                CONSTRAINT FK_A737DB8ACE3BF0F FOREIGN KEY (listing_media_id) REFERENCES listing_media (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listing_price_rules
            ADD
                CONSTRAINT FK_F54D480ED4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listing_price_rules
            ADD
                CONSTRAINT FK_F54D480E38248176 FOREIGN KEY (currency_id) REFERENCES currencies (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listing_purpose_translations
            ADD
                CONSTRAINT FK_76AB431A9AE6645 FOREIGN KEY (listing_purpose_id) REFERENCES listing_purposes (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listing_seasonal_prices
            ADD
                CONSTRAINT FK_CAE5133DD4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listing_seasonal_prices
            ADD
                CONSTRAINT FK_CAE5133D38248176 FOREIGN KEY (currency_id) REFERENCES currencies (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listing_translations
            ADD
                CONSTRAINT FK_4385F486D4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listings
            ADD
                CONSTRAINT FK_9A7BD98E549213EC FOREIGN KEY (property_id) REFERENCES properties (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listings
            ADD
                CONSTRAINT FK_9A7BD98E9E908BFD FOREIGN KEY (owner_profile_id) REFERENCES owner_profiles (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listings
            ADD
                CONSTRAINT FK_9A7BD98E32C8A3DE FOREIGN KEY (organization_id) REFERENCES organizations (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listings
            ADD
                CONSTRAINT FK_9A7BD98E9AE6645 FOREIGN KEY (listing_purpose_id) REFERENCES listing_purposes (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listings
            ADD
                CONSTRAINT FK_9A7BD98EF92F3E70 FOREIGN KEY (country_id) REFERENCES countries (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                listings
            ADD
                CONSTRAINT FK_9A7BD98E38248176 FOREIGN KEY (currency_id) REFERENCES currencies (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                media_assets
            ADD
                CONSTRAINT FK_C5A8E750B03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) ON DELETE
            SET
                NULL NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                messages
            ADD
                CONSTRAINT FK_DB021E969AC0396 FOREIGN KEY (conversation_id) REFERENCES conversations (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                messages
            ADD
                CONSTRAINT FK_DB021E962A98155E FOREIGN KEY (sender_user_id) REFERENCES users (id) ON DELETE
            SET
                NULL NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                money_conversion_snapshots
            ADD
                CONSTRAINT FK_D9ED3D0545BD1D6 FOREIGN KEY (source_currency_id) REFERENCES currencies (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                money_conversion_snapshots
            ADD
                CONSTRAINT FK_D9ED3D05BF1ECE7C FOREIGN KEY (target_currency_id) REFERENCES currencies (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                money_conversion_snapshots
            ADD
                CONSTRAINT FK_D9ED3D05343A580F FOREIGN KEY (rate_source_id) REFERENCES exchange_rate_sources (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                organization_members
            ADD
                CONSTRAINT FK_88725ABC32C8A3DE FOREIGN KEY (organization_id) REFERENCES organizations (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                organization_members
            ADD
                CONSTRAINT FK_88725ABCA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                organizations
            ADD
                CONSTRAINT FK_427C1C7FC414F759 FOREIGN KEY (registration_country_id) REFERENCES countries (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                owner_profiles
            ADD
                CONSTRAINT FK_9DD03CF3A76ED395 FOREIGN KEY (user_id) REFERENCES users (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                owner_profiles
            ADD
                CONSTRAINT FK_9DD03CF332C8A3DE FOREIGN KEY (organization_id) REFERENCES organizations (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                payment_transactions
            ADD
                CONSTRAINT FK_8C58AD56DC87BFF1 FOREIGN KEY (payer_user_id) REFERENCES users (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                payment_transactions
            ADD
                CONSTRAINT FK_8C58AD569A1887DC FOREIGN KEY (subscription_id) REFERENCES subscriptions (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                payment_transactions
            ADD
                CONSTRAINT FK_8C58AD563301C60 FOREIGN KEY (booking_id) REFERENCES bookings (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                payment_transactions
            ADD
                CONSTRAINT FK_8C58AD562989F1FD FOREIGN KEY (invoice_id) REFERENCES invoices (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                payment_transactions
            ADD
                CONSTRAINT FK_8C58AD5638248176 FOREIGN KEY (currency_id) REFERENCES currencies (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                payment_transactions
            ADD
                CONSTRAINT FK_8C58AD56A53A8AA FOREIGN KEY (provider_id) REFERENCES payment_providers (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                properties
            ADD
                CONSTRAINT FK_87C331C79E908BFD FOREIGN KEY (owner_profile_id) REFERENCES owner_profiles (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                properties
            ADD
                CONSTRAINT FK_87C331C7F5B7AF75 FOREIGN KEY (address_id) REFERENCES addresses (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                properties
            ADD
                CONSTRAINT FK_87C331C79C81C6EB FOREIGN KEY (property_type_id) REFERENCES property_types (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                property_amenities
            ADD
                CONSTRAINT FK_9A9F56CA549213EC FOREIGN KEY (property_id) REFERENCES properties (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                property_amenities
            ADD
                CONSTRAINT FK_9A9F56CA9F9F1305 FOREIGN KEY (amenity_id) REFERENCES amenities (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                property_type_translations
            ADD
                CONSTRAINT FK_B838D2F59C81C6EB FOREIGN KEY (property_type_id) REFERENCES property_types (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                property_types
            ADD
                CONSTRAINT FK_9F23483D727ACA70 FOREIGN KEY (parent_id) REFERENCES property_types (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                provider_webhook_events
            ADD
                CONSTRAINT FK_2209819FA53A8AA FOREIGN KEY (provider_id) REFERENCES payment_providers (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                refunds
            ADD
                CONSTRAINT FK_7EE53AD9CAE8710B FOREIGN KEY (payment_transaction_id) REFERENCES payment_transactions (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                review_translations
            ADD
                CONSTRAINT FK_9F7A217C3E2E969B FOREIGN KEY (review_id) REFERENCES reviews (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                reviews
            ADD
                CONSTRAINT FK_6970EB0F3301C60 FOREIGN KEY (booking_id) REFERENCES bookings (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                reviews
            ADD
                CONSTRAINT FK_6970EB0FD4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                reviews
            ADD
                CONSTRAINT FK_6970EB0FE2544CD6 FOREIGN KEY (author_user_id) REFERENCES users (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                subdivisions
            ADD
                CONSTRAINT FK_95ABA708F92F3E70 FOREIGN KEY (country_id) REFERENCES countries (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                subdivisions
            ADD
                CONSTRAINT FK_95ABA708727ACA70 FOREIGN KEY (parent_id) REFERENCES subdivisions (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                subscription_items
            ADD
                CONSTRAINT FK_1B26E83E9A1887DC FOREIGN KEY (subscription_id) REFERENCES subscriptions (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                subscription_items
            ADD
                CONSTRAINT FK_1B26E83ED4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                subscription_plan_translations
            ADD
                CONSTRAINT FK_F685DC839B8CE200 FOREIGN KEY (subscription_plan_id) REFERENCES subscription_plans (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                subscription_plans
            ADD
                CONSTRAINT FK_CF5F99A238248176 FOREIGN KEY (currency_id) REFERENCES currencies (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                subscriptions
            ADD
                CONSTRAINT FK_4778A019E908BFD FOREIGN KEY (owner_profile_id) REFERENCES owner_profiles (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                subscriptions
            ADD
                CONSTRAINT FK_4778A019B8CE200 FOREIGN KEY (subscription_plan_id) REFERENCES subscription_plans (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                subscriptions
            ADD
                CONSTRAINT FK_4778A0138248176 FOREIGN KEY (currency_id) REFERENCES currencies (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_addresses
            ADD
                CONSTRAINT FK_6F2AF8F2A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_addresses
            ADD
                CONSTRAINT FK_6F2AF8F2F5B7AF75 FOREIGN KEY (address_id) REFERENCES addresses (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_contact_methods
            ADD
                CONSTRAINT FK_DE11BA67A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_currency_preferences
            ADD
                CONSTRAINT FK_E6F87B2BA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_currency_preferences
            ADD
                CONSTRAINT FK_E6F87B2B38248176 FOREIGN KEY (currency_id) REFERENCES currencies (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_favorites
            ADD
                CONSTRAINT FK_E489ED11A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_favorites
            ADD
                CONSTRAINT FK_E489ED11D4619D1A FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_locale_preferences
            ADD
                CONSTRAINT FK_17EBFE64A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_locale_preferences
            ADD
                CONSTRAINT FK_17EBFE64E559DFD1 FOREIGN KEY (locale_id) REFERENCES locales (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_profiles
            ADD
                CONSTRAINT FK_6BBD6130A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_profiles
            ADD
                CONSTRAINT FK_6BBD6130E2E903EA FOREIGN KEY (profile_photo_media_id) REFERENCES media_assets (id) ON DELETE
            SET
                NULL NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_roles
            ADD
                CONSTRAINT FK_54FCD59FA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_roles
            ADD
                CONSTRAINT FK_54FCD59FD60322AC FOREIGN KEY (role_id) REFERENCES roles (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                user_roles
            ADD
                CONSTRAINT FK_54FCD59F3151C11F FOREIGN KEY (granted_by_id) REFERENCES users (id) ON DELETE
            SET
                NULL NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                users
            ADD
                CONSTRAINT FK_1483A5E938426524 FOREIGN KEY (preferred_locale_id) REFERENCES locales (id) ON DELETE
            SET
                NULL NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
                users
            ADD
                CONSTRAINT FK_1483A5E97A5B1307 FOREIGN KEY (preferred_currency_id) REFERENCES currencies (id) ON DELETE
            SET
                NULL NOT DEFERRABLE
        SQL);

        // Invariants que Doctrine ne décrit pas dans les entités.
        $this->addSql('ALTER TABLE locales ADD CONSTRAINT locales_text_direction_check CHECK (text_direction IN (\'ltr\', \'rtl\'))');
        $this->addSql('ALTER TABLE currencies ADD CONSTRAINT currencies_minor_unit_check CHECK (minor_unit BETWEEN 0 AND 4)');
        $this->addSql('ALTER TABLE currencies ADD CONSTRAINT currencies_code_check CHECK (code ~ \'^[A-Z]{3}$\')');
        $this->addSql('ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_rate_check CHECK (rate > 0)');
        $this->addSql('ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_currencies_check CHECK (base_currency_id <> quote_currency_id)');
        $this->addSql('ALTER TABLE money_conversion_snapshots ADD CONSTRAINT money_conversion_snapshots_exchange_rate_check CHECK (exchange_rate > 0)');
        $this->addSql('ALTER TABLE countries ADD CONSTRAINT countries_iso2_check CHECK (iso2 ~ \'^[A-Z]{2}$\')');
        $this->addSql('ALTER TABLE subdivisions ADD CONSTRAINT subdivisions_level_check CHECK (level > 0)');
        $this->addSql('ALTER TABLE cities ADD CONSTRAINT cities_coordinates_check CHECK ((latitude IS NULL) = (longitude IS NULL) AND latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)');
        $this->addSql('ALTER TABLE addresses ADD CONSTRAINT addresses_coordinates_check CHECK ((latitude IS NULL) = (longitude IS NULL) AND latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)');
        $this->addSql('ALTER TABLE translation_jobs ADD CONSTRAINT translation_jobs_status_check CHECK (status IN (\'pending\', \'running\', \'completed\', \'failed\'))');
        $this->addSql('ALTER TABLE translation_jobs ADD CONSTRAINT translation_jobs_locales_check CHECK (source_locale <> target_locale)');
        $this->addSql('ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN (\'pending\', \'active\', \'suspended\', \'closed\'))');
        $this->addSql('ALTER TABLE users ADD CONSTRAINT users_email_normalized_check CHECK (email_normalized = lower(btrim(email)))');
        $this->addSql('ALTER TABLE user_contact_methods ADD CONSTRAINT user_contact_methods_type_check CHECK (type IN (\'email\', \'phone\', \'other\'))');
        $this->addSql('ALTER TABLE user_contact_methods ADD CONSTRAINT user_contact_methods_value_check CHECK (num_nonnulls(value_encrypted, value_normalized) > 0)');
        $this->addSql('ALTER TABLE user_contact_methods ADD CONSTRAINT user_contact_methods_verified_check CHECK (NOT is_verified OR verified_at IS NOT NULL)');
        $this->addSql('ALTER TABLE user_addresses ADD CONSTRAINT user_addresses_address_type_check CHECK (address_type IN (\'billing\', \'residence\', \'correspondence\'))');
        $this->addSql('ALTER TABLE organizations ADD CONSTRAINT organizations_organization_type_check CHECK (organization_type IN (\'agency\', \'company\', \'owner_business\', \'other\'))');
        $this->addSql('ALTER TABLE organizations ADD CONSTRAINT organizations_status_check CHECK (status IN (\'pending\', \'active\', \'suspended\', \'closed\'))');
        $this->addSql('ALTER TABLE organization_members ADD CONSTRAINT organization_members_role_check CHECK (role IN (\'admin\', \'manager\', \'agent\', \'accountant\'))');
        $this->addSql('ALTER TABLE organization_members ADD CONSTRAINT organization_members_dates_check CHECK (revoked_at >= joined_at)');
        $this->addSql('ALTER TABLE owner_profiles ADD CONSTRAINT owner_profiles_verification_status_check CHECK (verification_status IN (\'unverified\', \'pending\', \'verified\', \'rejected\'))');
        $this->addSql('ALTER TABLE owner_profiles ADD CONSTRAINT owner_profiles_holder_check CHECK (num_nonnulls(user_id, organization_id) = 1)');
        $this->addSql('ALTER TABLE properties ADD CONSTRAINT properties_living_area_unit_check CHECK (living_area_unit IN (\'m2\', \'ft2\', \'acre\', \'hectare\'))');
        $this->addSql('ALTER TABLE properties ADD CONSTRAINT properties_land_area_unit_check CHECK (land_area_unit IN (\'m2\', \'ft2\', \'acre\', \'hectare\'))');
        $this->addSql('ALTER TABLE properties ADD CONSTRAINT properties_counts_check CHECK (LEAST(bedroom_count, bed_count, bathroom_count, room_count, parking_spaces) >= 0)');
        $this->addSql('ALTER TABLE properties ADD CONSTRAINT properties_max_guests_check CHECK (max_guests > 0)');
        $this->addSql('ALTER TABLE properties ADD CONSTRAINT properties_living_area_check CHECK (living_area_value IS NULL OR (living_area_value > 0 AND living_area_unit IS NOT NULL))');
        $this->addSql('ALTER TABLE properties ADD CONSTRAINT properties_land_area_check CHECK (land_area_value IS NULL OR (land_area_value > 0 AND land_area_unit IS NOT NULL))');
        $this->addSql('ALTER TABLE listings ADD CONSTRAINT listings_status_check CHECK (status IN (\'draft\', \'pending_payment\', \'pending_review\', \'published\', \'rejected\', \'suspended\', \'expired\', \'archived\'))');
        $this->addSql('ALTER TABLE listings ADD CONSTRAINT listings_price_period_check CHECK (price_period IN (\'night\', \'week\', \'month\', \'year\', \'total\'))');
        $this->addSql('ALTER TABLE listings ADD CONSTRAINT listings_booking_mode_check CHECK (booking_mode IN (\'request\', \'instant\', \'contact\'))');
        $this->addSql('ALTER TABLE listings ADD CONSTRAINT listings_price_check CHECK (price_amount_minor IS NULL OR (price_amount_minor >= 0 AND currency_id IS NOT NULL AND price_period IS NOT NULL))');
        $this->addSql('ALTER TABLE listings ADD CONSTRAINT listings_stay_check CHECK (minimum_stay_nights > 0 AND maximum_stay_nights >= COALESCE(minimum_stay_nights, 1))');
        $this->addSql('ALTER TABLE listings ADD CONSTRAINT listings_published_check CHECK (status <> \'published\' OR published_at IS NOT NULL)');
        $this->addSql('ALTER TABLE listings ADD CONSTRAINT listings_expires_check CHECK (expires_at > published_at)');
        $this->addSql('ALTER TABLE listing_translations ADD CONSTRAINT listing_translations_translation_status_check CHECK (translation_status IN (\'untranslated\', \'machine_translated\', \'review_required\', \'reviewed\', \'published\'))');
        $this->addSql('ALTER TABLE media_assets ADD CONSTRAINT media_assets_status_check CHECK (status IN (\'pending\', \'ready\', \'rejected\'))');
        $this->addSql('ALTER TABLE media_assets ADD CONSTRAINT media_assets_file_size_check CHECK (file_size >= 0)');
        $this->addSql('ALTER TABLE listing_price_rules ADD CONSTRAINT listing_price_rules_price_unit_check CHECK (price_unit IN (\'night\', \'week\', \'month\', \'year\', \'total\'))');
        $this->addSql('ALTER TABLE listing_price_rules ADD CONSTRAINT listing_price_rules_amount_check CHECK (amount_minor >= 0)');
        $this->addSql('ALTER TABLE listing_price_rules ADD CONSTRAINT listing_price_rules_dates_check CHECK (valid_to > valid_from)');
        $this->addSql('ALTER TABLE listing_price_rules ADD CONSTRAINT listing_price_rules_quantity_check CHECK (minimum_quantity > 0 AND maximum_quantity >= COALESCE(minimum_quantity, 1))');
        $this->addSql('ALTER TABLE listing_seasonal_prices ADD CONSTRAINT listing_seasonal_prices_amount_check CHECK (amount_minor >= 0)');
        $this->addSql('ALTER TABLE listing_seasonal_prices ADD CONSTRAINT listing_seasonal_prices_dates_check CHECK (end_date > start_date)');
        $this->addSql('ALTER TABLE listing_seasonal_prices ADD CONSTRAINT listing_seasonal_prices_minimum_nights_check CHECK (minimum_nights > 0)');
        $this->addSql('ALTER TABLE listing_fees ADD CONSTRAINT listing_fees_calculation_type_check CHECK (calculation_type IN (\'fixed\', \'per_night\', \'per_guest\', \'percentage\'))');
        $this->addSql('ALTER TABLE listing_fees ADD CONSTRAINT listing_fees_amount_check CHECK (CASE WHEN calculation_type = \'percentage\' THEN percentage IS NOT NULL AND percentage >= 0 AND amount_minor IS NULL ELSE amount_minor IS NOT NULL AND amount_minor >= 0 AND currency_id IS NOT NULL AND percentage IS NULL END)');
        $this->addSql('ALTER TABLE listing_fees ADD CONSTRAINT listing_fees_dates_check CHECK (valid_to > valid_from)');
        $this->addSql('ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_billing_interval_check CHECK (billing_interval IN (\'month\', \'year\'))');
        $this->addSql('ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_interval_count_check CHECK (interval_count > 0)');
        $this->addSql('ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_price_check CHECK (price_amount_minor >= 0)');
        $this->addSql('ALTER TABLE subscription_plans ADD CONSTRAINT subscription_plans_quotas_check CHECK (LEAST(listing_quota, photo_quota, trial_days) >= 0)');
        $this->addSql('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status_check CHECK (status IN (\'pending\', \'trialing\', \'active\', \'past_due\', \'suspended\', \'cancelled\', \'expired\'))');
        $this->addSql('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_price_check CHECK (unit_price_amount_minor >= 0)');
        $this->addSql('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_period_check CHECK (current_period_end > current_period_start)');
        $this->addSql('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_cancelled_check CHECK (status <> \'cancelled\' OR cancelled_at IS NOT NULL)');
        $this->addSql('ALTER TABLE subscription_items ADD CONSTRAINT subscription_items_status_check CHECK (status IN (\'active\', \'ended\'))');
        $this->addSql('ALTER TABLE subscription_items ADD CONSTRAINT subscription_items_dates_check CHECK (ended_at >= started_at)');
        $this->addSql('ALTER TABLE subscription_items ADD CONSTRAINT subscription_items_ended_check CHECK ((status = \'ended\') = (ended_at IS NOT NULL))');
        $this->addSql('ALTER TABLE payment_transactions ADD CONSTRAINT payment_transactions_purpose_check CHECK (purpose IN (\'subscription\', \'booking\', \'other\'))');
        $this->addSql('ALTER TABLE payment_transactions ADD CONSTRAINT payment_transactions_status_check CHECK (status IN (\'pending\', \'authorized\', \'succeeded\', \'failed\', \'cancelled\'))');
        $this->addSql('ALTER TABLE payment_transactions ADD CONSTRAINT payment_transactions_amount_check CHECK (amount_minor > 0)');
        $this->addSql('ALTER TABLE payment_transactions ADD CONSTRAINT payment_transactions_target_check CHECK ((purpose = \'subscription\') = (subscription_id IS NOT NULL) AND (purpose = \'booking\') = (booking_id IS NOT NULL))');
        $this->addSql('ALTER TABLE refunds ADD CONSTRAINT refunds_status_check CHECK (status IN (\'pending\', \'succeeded\', \'failed\'))');
        $this->addSql('ALTER TABLE refunds ADD CONSTRAINT refunds_amount_check CHECK (amount_minor > 0)');
        $this->addSql('ALTER TABLE invoices ADD CONSTRAINT invoices_status_check CHECK (status IN (\'draft\', \'issued\', \'paid\', \'void\'))');
        $this->addSql('ALTER TABLE invoices ADD CONSTRAINT invoices_customer_check CHECK (num_nonnulls(customer_user_id, customer_organization_id) = 1)');
        $this->addSql('ALTER TABLE invoices ADD CONSTRAINT invoices_total_check CHECK (total_minor = subtotal_minor + tax_total_minor)');
        $this->addSql('ALTER TABLE invoices ADD CONSTRAINT invoices_issued_check CHECK (status = \'draft\' OR (issued_at IS NOT NULL AND public_number IS NOT NULL))');
        $this->addSql('ALTER TABLE invoices ADD CONSTRAINT invoices_paid_check CHECK (status <> \'paid\' OR paid_at IS NOT NULL)');
        $this->addSql('ALTER TABLE invoice_lines ADD CONSTRAINT invoice_lines_tax_rate_check CHECK (tax_rate >= 0)');
        $this->addSql('ALTER TABLE provider_webhook_events ADD CONSTRAINT provider_webhook_events_status_check CHECK (status IN (\'received\', \'processed\', \'failed\', \'ignored\'))');
        $this->addSql('ALTER TABLE availability_blocks ADD CONSTRAINT availability_blocks_block_type_check CHECK (block_type IN (\'owner_block\', \'maintenance\', \'unavailable\', \'booking\', \'hold\'))');
        $this->addSql('ALTER TABLE availability_blocks ADD CONSTRAINT availability_blocks_dates_check CHECK (end_date > start_date)');
        $this->addSql('ALTER TABLE availability_blocks ADD CONSTRAINT availability_blocks_booking_check CHECK (block_type <> \'booking\' OR booking_id IS NOT NULL)');
        $this->addSql('ALTER TABLE availability_blocks ADD CONSTRAINT availability_blocks_hold_check CHECK ((block_type = \'hold\') = (expires_at IS NOT NULL))');
        $this->addSql('ALTER TABLE bookings ADD CONSTRAINT bookings_status_check CHECK (status IN (\'draft\', \'pending\', \'awaiting_owner\', \'accepted\', \'confirmed\', \'rejected\', \'expired\', \'cancelled_by_guest\', \'cancelled_by_owner\', \'completed\', \'disputed\'))');
        $this->addSql('ALTER TABLE bookings ADD CONSTRAINT bookings_booking_mode_check CHECK (booking_mode IN (\'request\', \'instant\', \'contact\'))');
        $this->addSql('ALTER TABLE bookings ADD CONSTRAINT bookings_dates_check CHECK (checkout_date > checkin_date)');
        $this->addSql('ALTER TABLE bookings ADD CONSTRAINT bookings_guest_count_check CHECK (guest_count > 0)');
        $this->addSql('ALTER TABLE bookings ADD CONSTRAINT bookings_amounts_check CHECK (LEAST(subtotal_minor, fees_total_minor, tax_total_minor, deposit_minor) >= 0)');
        $this->addSql('ALTER TABLE bookings ADD CONSTRAINT bookings_total_check CHECK (total_minor = subtotal_minor + fees_total_minor + tax_total_minor)');
        $this->addSql('ALTER TABLE bookings ADD CONSTRAINT bookings_accepted_check CHECK (status <> \'accepted\' OR accepted_at IS NOT NULL)');
        $this->addSql('ALTER TABLE bookings ADD CONSTRAINT bookings_confirmed_check CHECK (status <> \'confirmed\' OR confirmed_at IS NOT NULL)');
        $this->addSql('ALTER TABLE booking_price_lines ADD CONSTRAINT booking_price_lines_line_type_check CHECK (line_type IN (\'nightly\', \'fee\', \'tax\', \'discount\'))');
        $this->addSql('ALTER TABLE booking_price_lines ADD CONSTRAINT booking_price_lines_period_check CHECK (period_end > period_start)');
        $this->addSql('ALTER TABLE booking_status_history ADD CONSTRAINT booking_status_history_from_status_check CHECK (from_status IN (\'draft\', \'pending\', \'awaiting_owner\', \'accepted\', \'confirmed\', \'rejected\', \'expired\', \'cancelled_by_guest\', \'cancelled_by_owner\', \'completed\', \'disputed\'))');
        $this->addSql('ALTER TABLE booking_status_history ADD CONSTRAINT booking_status_history_to_status_check CHECK (to_status IN (\'draft\', \'pending\', \'awaiting_owner\', \'accepted\', \'confirmed\', \'rejected\', \'expired\', \'cancelled_by_guest\', \'cancelled_by_owner\', \'completed\', \'disputed\'))');
        $this->addSql('ALTER TABLE messages ADD CONSTRAINT messages_message_type_check CHECK (message_type IN (\'text\', \'system\'))');
        $this->addSql('ALTER TABLE reviews ADD CONSTRAINT reviews_status_check CHECK (status IN (\'pending\', \'published\', \'rejected\'))');
        $this->addSql('ALTER TABLE reviews ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5)');
        $this->addSql('ALTER TABLE review_translations ADD CONSTRAINT review_translations_translation_status_check CHECK (translation_status IN (\'untranslated\', \'machine_translated\', \'review_required\', \'reviewed\', \'published\'))');

        // Anti-double réservation : les intervalles sont semi-ouverts, un départ et une arrivée le même jour sont permis.
        $this->addSql('ALTER TABLE bookings ADD CONSTRAINT bookings_no_overlap EXCLUDE USING gist (listing_id WITH =, daterange(checkin_date, checkout_date, \'[)\') WITH &&) WHERE (status IN (\'accepted\', \'confirmed\', \'completed\', \'disputed\'))');
        $this->addSql('ALTER TABLE availability_blocks ADD CONSTRAINT availability_blocks_no_overlap EXCLUDE USING gist (calendar_id WITH =, daterange(start_date, end_date, \'[)\') WITH &&)');
        $this->addSql('ALTER TABLE listing_seasonal_prices ADD CONSTRAINT listing_seasonal_prices_no_overlap EXCLUDE USING gist (listing_id WITH =, priority WITH =, daterange(start_date, end_date, \'[)\') WITH &&)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE address_translations DROP CONSTRAINT FK_CA160E9CF5B7AF75');
        $this->addSql('ALTER TABLE addresses DROP CONSTRAINT FK_6FCA7516F92F3E70');
        $this->addSql('ALTER TABLE addresses DROP CONSTRAINT FK_6FCA7516E05F13C');
        $this->addSql('ALTER TABLE addresses DROP CONSTRAINT FK_6FCA75168BAC62AF');
        $this->addSql('ALTER TABLE addresses DROP CONSTRAINT FK_6FCA7516B08FA272');
        $this->addSql('ALTER TABLE amenity_translations DROP CONSTRAINT FK_975AD2C59F9F1305');
        $this->addSql('ALTER TABLE audit_logs DROP CONSTRAINT FK_D62F285810DAF24A');
        $this->addSql('ALTER TABLE availability_blocks DROP CONSTRAINT FK_BF98C1A4A40A2C8');
        $this->addSql('ALTER TABLE availability_blocks DROP CONSTRAINT FK_BF98C1A43301C60');
        $this->addSql('ALTER TABLE availability_blocks DROP CONSTRAINT FK_BF98C1A4B03A8386');
        $this->addSql('ALTER TABLE availability_calendars DROP CONSTRAINT FK_FEF453C9D4619D1A');
        $this->addSql('ALTER TABLE booking_price_lines DROP CONSTRAINT FK_43535F3F3301C60');
        $this->addSql('ALTER TABLE booking_price_lines DROP CONSTRAINT FK_43535F3F38248176');
        $this->addSql('ALTER TABLE booking_status_history DROP CONSTRAINT FK_B405FC3E3301C60');
        $this->addSql('ALTER TABLE booking_status_history DROP CONSTRAINT FK_B405FC3E828AD0A0');
        $this->addSql('ALTER TABLE booking_terms_snapshots DROP CONSTRAINT FK_6B9DF063301C60');
        $this->addSql('ALTER TABLE bookings DROP CONSTRAINT FK_7A853C35D4619D1A');
        $this->addSql('ALTER TABLE bookings DROP CONSTRAINT FK_7A853C359E908BFD');
        $this->addSql('ALTER TABLE bookings DROP CONSTRAINT FK_7A853C35E7AB17D9');
        $this->addSql('ALTER TABLE bookings DROP CONSTRAINT FK_7A853C3538248176');
        $this->addSql('ALTER TABLE cities DROP CONSTRAINT FK_D95DB16BF92F3E70');
        $this->addSql('ALTER TABLE cities DROP CONSTRAINT FK_D95DB16BE05F13C');
        $this->addSql('ALTER TABLE city_translations DROP CONSTRAINT FK_562B73088BAC62AF');
        $this->addSql('ALTER TABLE conversation_participants DROP CONSTRAINT FK_21821ED39AC0396');
        $this->addSql('ALTER TABLE conversation_participants DROP CONSTRAINT FK_21821ED3A76ED395');
        $this->addSql('ALTER TABLE conversations DROP CONSTRAINT FK_C2521BF1D4619D1A');
        $this->addSql('ALTER TABLE conversations DROP CONSTRAINT FK_C2521BF13301C60');
        $this->addSql('ALTER TABLE country_translations DROP CONSTRAINT FK_CA145695F92F3E70');
        $this->addSql('ALTER TABLE currency_translations DROP CONSTRAINT FK_67D7A1F738248176');
        $this->addSql('ALTER TABLE district_translations DROP CONSTRAINT FK_999EE0A4B08FA272');
        $this->addSql('ALTER TABLE districts DROP CONSTRAINT FK_68E318DC8BAC62AF');
        $this->addSql('ALTER TABLE exchange_rates DROP CONSTRAINT FK_5AE3E7743101778E');
        $this->addSql('ALTER TABLE exchange_rates DROP CONSTRAINT FK_5AE3E7746427BC08');
        $this->addSql('ALTER TABLE exchange_rates DROP CONSTRAINT FK_5AE3E774953C1C61');
        $this->addSql('ALTER TABLE fee_type_translations DROP CONSTRAINT FK_6FD286CF26FA54CF');
        $this->addSql('ALTER TABLE invoice_lines DROP CONSTRAINT FK_72DBDC232989F1FD');
        $this->addSql('ALTER TABLE invoices DROP CONSTRAINT FK_6A2F2F95BBB3772B');
        $this->addSql('ALTER TABLE invoices DROP CONSTRAINT FK_6A2F2F9549E0E544');
        $this->addSql('ALTER TABLE invoices DROP CONSTRAINT FK_6A2F2F9538248176');
        $this->addSql('ALTER TABLE listing_fees DROP CONSTRAINT FK_F76D16B9D4619D1A');
        $this->addSql('ALTER TABLE listing_fees DROP CONSTRAINT FK_F76D16B926FA54CF');
        $this->addSql('ALTER TABLE listing_fees DROP CONSTRAINT FK_F76D16B938248176');
        $this->addSql('ALTER TABLE listing_media DROP CONSTRAINT FK_9CC27980D4619D1A');
        $this->addSql('ALTER TABLE listing_media DROP CONSTRAINT FK_9CC27980ABB37F3');
        $this->addSql('ALTER TABLE listing_media_translations DROP CONSTRAINT FK_A737DB8ACE3BF0F');
        $this->addSql('ALTER TABLE listing_price_rules DROP CONSTRAINT FK_F54D480ED4619D1A');
        $this->addSql('ALTER TABLE listing_price_rules DROP CONSTRAINT FK_F54D480E38248176');
        $this->addSql('ALTER TABLE listing_purpose_translations DROP CONSTRAINT FK_76AB431A9AE6645');
        $this->addSql('ALTER TABLE listing_seasonal_prices DROP CONSTRAINT FK_CAE5133DD4619D1A');
        $this->addSql('ALTER TABLE listing_seasonal_prices DROP CONSTRAINT FK_CAE5133D38248176');
        $this->addSql('ALTER TABLE listing_translations DROP CONSTRAINT FK_4385F486D4619D1A');
        $this->addSql('ALTER TABLE listings DROP CONSTRAINT FK_9A7BD98E549213EC');
        $this->addSql('ALTER TABLE listings DROP CONSTRAINT FK_9A7BD98E9E908BFD');
        $this->addSql('ALTER TABLE listings DROP CONSTRAINT FK_9A7BD98E32C8A3DE');
        $this->addSql('ALTER TABLE listings DROP CONSTRAINT FK_9A7BD98E9AE6645');
        $this->addSql('ALTER TABLE listings DROP CONSTRAINT FK_9A7BD98EF92F3E70');
        $this->addSql('ALTER TABLE listings DROP CONSTRAINT FK_9A7BD98E38248176');
        $this->addSql('ALTER TABLE media_assets DROP CONSTRAINT FK_C5A8E750B03A8386');
        $this->addSql('ALTER TABLE messages DROP CONSTRAINT FK_DB021E969AC0396');
        $this->addSql('ALTER TABLE messages DROP CONSTRAINT FK_DB021E962A98155E');
        $this->addSql('ALTER TABLE money_conversion_snapshots DROP CONSTRAINT FK_D9ED3D0545BD1D6');
        $this->addSql('ALTER TABLE money_conversion_snapshots DROP CONSTRAINT FK_D9ED3D05BF1ECE7C');
        $this->addSql('ALTER TABLE money_conversion_snapshots DROP CONSTRAINT FK_D9ED3D05343A580F');
        $this->addSql('ALTER TABLE organization_members DROP CONSTRAINT FK_88725ABC32C8A3DE');
        $this->addSql('ALTER TABLE organization_members DROP CONSTRAINT FK_88725ABCA76ED395');
        $this->addSql('ALTER TABLE organizations DROP CONSTRAINT FK_427C1C7FC414F759');
        $this->addSql('ALTER TABLE owner_profiles DROP CONSTRAINT FK_9DD03CF3A76ED395');
        $this->addSql('ALTER TABLE owner_profiles DROP CONSTRAINT FK_9DD03CF332C8A3DE');
        $this->addSql('ALTER TABLE payment_transactions DROP CONSTRAINT FK_8C58AD56DC87BFF1');
        $this->addSql('ALTER TABLE payment_transactions DROP CONSTRAINT FK_8C58AD569A1887DC');
        $this->addSql('ALTER TABLE payment_transactions DROP CONSTRAINT FK_8C58AD563301C60');
        $this->addSql('ALTER TABLE payment_transactions DROP CONSTRAINT FK_8C58AD562989F1FD');
        $this->addSql('ALTER TABLE payment_transactions DROP CONSTRAINT FK_8C58AD5638248176');
        $this->addSql('ALTER TABLE payment_transactions DROP CONSTRAINT FK_8C58AD56A53A8AA');
        $this->addSql('ALTER TABLE properties DROP CONSTRAINT FK_87C331C79E908BFD');
        $this->addSql('ALTER TABLE properties DROP CONSTRAINT FK_87C331C7F5B7AF75');
        $this->addSql('ALTER TABLE properties DROP CONSTRAINT FK_87C331C79C81C6EB');
        $this->addSql('ALTER TABLE property_amenities DROP CONSTRAINT FK_9A9F56CA549213EC');
        $this->addSql('ALTER TABLE property_amenities DROP CONSTRAINT FK_9A9F56CA9F9F1305');
        $this->addSql('ALTER TABLE property_type_translations DROP CONSTRAINT FK_B838D2F59C81C6EB');
        $this->addSql('ALTER TABLE property_types DROP CONSTRAINT FK_9F23483D727ACA70');
        $this->addSql('ALTER TABLE provider_webhook_events DROP CONSTRAINT FK_2209819FA53A8AA');
        $this->addSql('ALTER TABLE refunds DROP CONSTRAINT FK_7EE53AD9CAE8710B');
        $this->addSql('ALTER TABLE review_translations DROP CONSTRAINT FK_9F7A217C3E2E969B');
        $this->addSql('ALTER TABLE reviews DROP CONSTRAINT FK_6970EB0F3301C60');
        $this->addSql('ALTER TABLE reviews DROP CONSTRAINT FK_6970EB0FD4619D1A');
        $this->addSql('ALTER TABLE reviews DROP CONSTRAINT FK_6970EB0FE2544CD6');
        $this->addSql('ALTER TABLE subdivisions DROP CONSTRAINT FK_95ABA708F92F3E70');
        $this->addSql('ALTER TABLE subdivisions DROP CONSTRAINT FK_95ABA708727ACA70');
        $this->addSql('ALTER TABLE subscription_items DROP CONSTRAINT FK_1B26E83E9A1887DC');
        $this->addSql('ALTER TABLE subscription_items DROP CONSTRAINT FK_1B26E83ED4619D1A');
        $this->addSql('ALTER TABLE subscription_plan_translations DROP CONSTRAINT FK_F685DC839B8CE200');
        $this->addSql('ALTER TABLE subscription_plans DROP CONSTRAINT FK_CF5F99A238248176');
        $this->addSql('ALTER TABLE subscriptions DROP CONSTRAINT FK_4778A019E908BFD');
        $this->addSql('ALTER TABLE subscriptions DROP CONSTRAINT FK_4778A019B8CE200');
        $this->addSql('ALTER TABLE subscriptions DROP CONSTRAINT FK_4778A0138248176');
        $this->addSql('ALTER TABLE user_addresses DROP CONSTRAINT FK_6F2AF8F2A76ED395');
        $this->addSql('ALTER TABLE user_addresses DROP CONSTRAINT FK_6F2AF8F2F5B7AF75');
        $this->addSql('ALTER TABLE user_contact_methods DROP CONSTRAINT FK_DE11BA67A76ED395');
        $this->addSql('ALTER TABLE user_currency_preferences DROP CONSTRAINT FK_E6F87B2BA76ED395');
        $this->addSql('ALTER TABLE user_currency_preferences DROP CONSTRAINT FK_E6F87B2B38248176');
        $this->addSql('ALTER TABLE user_favorites DROP CONSTRAINT FK_E489ED11A76ED395');
        $this->addSql('ALTER TABLE user_favorites DROP CONSTRAINT FK_E489ED11D4619D1A');
        $this->addSql('ALTER TABLE user_locale_preferences DROP CONSTRAINT FK_17EBFE64A76ED395');
        $this->addSql('ALTER TABLE user_locale_preferences DROP CONSTRAINT FK_17EBFE64E559DFD1');
        $this->addSql('ALTER TABLE user_profiles DROP CONSTRAINT FK_6BBD6130A76ED395');
        $this->addSql('ALTER TABLE user_profiles DROP CONSTRAINT FK_6BBD6130E2E903EA');
        $this->addSql('ALTER TABLE user_roles DROP CONSTRAINT FK_54FCD59FA76ED395');
        $this->addSql('ALTER TABLE user_roles DROP CONSTRAINT FK_54FCD59FD60322AC');
        $this->addSql('ALTER TABLE user_roles DROP CONSTRAINT FK_54FCD59F3151C11F');
        $this->addSql('ALTER TABLE users DROP CONSTRAINT FK_1483A5E938426524');
        $this->addSql('ALTER TABLE users DROP CONSTRAINT FK_1483A5E97A5B1307');
        $this->addSql('DROP TABLE address_translations');
        $this->addSql('DROP TABLE addresses');
        $this->addSql('DROP TABLE amenities');
        $this->addSql('DROP TABLE amenity_translations');
        $this->addSql('DROP TABLE audit_logs');
        $this->addSql('DROP TABLE availability_blocks');
        $this->addSql('DROP TABLE availability_calendars');
        $this->addSql('DROP TABLE booking_price_lines');
        $this->addSql('DROP TABLE booking_status_history');
        $this->addSql('DROP TABLE booking_terms_snapshots');
        $this->addSql('DROP TABLE bookings');
        $this->addSql('DROP TABLE cities');
        $this->addSql('DROP TABLE city_translations');
        $this->addSql('DROP TABLE conversation_participants');
        $this->addSql('DROP TABLE conversations');
        $this->addSql('DROP TABLE countries');
        $this->addSql('DROP TABLE country_translations');
        $this->addSql('DROP TABLE currencies');
        $this->addSql('DROP TABLE currency_translations');
        $this->addSql('DROP TABLE district_translations');
        $this->addSql('DROP TABLE districts');
        $this->addSql('DROP TABLE exchange_rate_sources');
        $this->addSql('DROP TABLE exchange_rates');
        $this->addSql('DROP TABLE fee_type_translations');
        $this->addSql('DROP TABLE fee_types');
        $this->addSql('DROP TABLE invoice_lines');
        $this->addSql('DROP TABLE invoices');
        $this->addSql('DROP TABLE listing_fees');
        $this->addSql('DROP TABLE listing_media');
        $this->addSql('DROP TABLE listing_media_translations');
        $this->addSql('DROP TABLE listing_price_rules');
        $this->addSql('DROP TABLE listing_purpose_translations');
        $this->addSql('DROP TABLE listing_purposes');
        $this->addSql('DROP TABLE listing_seasonal_prices');
        $this->addSql('DROP TABLE listing_translations');
        $this->addSql('DROP TABLE listings');
        $this->addSql('DROP TABLE locales');
        $this->addSql('DROP TABLE media_assets');
        $this->addSql('DROP TABLE messages');
        $this->addSql('DROP TABLE money_conversion_snapshots');
        $this->addSql('DROP TABLE organization_members');
        $this->addSql('DROP TABLE organizations');
        $this->addSql('DROP TABLE owner_profiles');
        $this->addSql('DROP TABLE payment_providers');
        $this->addSql('DROP TABLE payment_transactions');
        $this->addSql('DROP TABLE properties');
        $this->addSql('DROP TABLE property_amenities');
        $this->addSql('DROP TABLE property_type_translations');
        $this->addSql('DROP TABLE property_types');
        $this->addSql('DROP TABLE provider_webhook_events');
        $this->addSql('DROP TABLE reference_imports');
        $this->addSql('DROP TABLE refunds');
        $this->addSql('DROP TABLE review_translations');
        $this->addSql('DROP TABLE reviews');
        $this->addSql('DROP TABLE roles');
        $this->addSql('DROP TABLE subdivisions');
        $this->addSql('DROP TABLE subscription_items');
        $this->addSql('DROP TABLE subscription_plan_translations');
        $this->addSql('DROP TABLE subscription_plans');
        $this->addSql('DROP TABLE subscriptions');
        $this->addSql('DROP TABLE translation_jobs');
        $this->addSql('DROP TABLE user_addresses');
        $this->addSql('DROP TABLE user_contact_methods');
        $this->addSql('DROP TABLE user_currency_preferences');
        $this->addSql('DROP TABLE user_favorites');
        $this->addSql('DROP TABLE user_locale_preferences');
        $this->addSql('DROP TABLE user_profiles');
        $this->addSql('DROP TABLE user_roles');
        $this->addSql('DROP TABLE users');
    }
}

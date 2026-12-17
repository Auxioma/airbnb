<?php

namespace App\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\ToolEvents;

/**
 * Déclare les contraintes d'exclusion créées par la première migration.
 *
 * Doctrine les lit dans la base comme des index ordinaires. Sans cette
 * déclaration, doctrine:migrations:diff propose de les supprimer, et la base
 * n'empêche plus les doubles réservations.
 */
#[AsDoctrineListener(ToolEvents::postGenerateSchema)]
final class ExclusionConstraintListener
{
    public function postGenerateSchema(GenerateSchemaEventArgs $args): void
    {
        $schema = $args->getSchema();
        $schema->getTable('bookings')->addIndex(['listing_id'], 'bookings_no_overlap', [], [
            'where' => "((status)::text = ANY ((ARRAY['accepted'::character varying, 'confirmed'::character varying, 'completed'::character varying, 'disputed'::character varying])::text[]))",
        ]);
        $schema->getTable('availability_blocks')->addIndex(['calendar_id'], 'availability_blocks_no_overlap');
        $schema->getTable('listing_seasonal_prices')->addIndex(['listing_id', 'priority'], 'listing_seasonal_prices_no_overlap');
    }
}

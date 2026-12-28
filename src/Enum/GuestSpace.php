<?php

namespace App\Enum;

/** Partie du logement réservée aux voyageurs. */
enum GuestSpace: string
{
    case Entire = 'entire';
    case PrivateRoom = 'private_room';
    case SharedRoom = 'shared_room';

    public function label(): string
    {
        return match ($this) {
            self::Entire => 'Logement entier',
            self::PrivateRoom => 'Chambre privée',
            self::SharedRoom => 'Chambre partagée',
        };
    }
}

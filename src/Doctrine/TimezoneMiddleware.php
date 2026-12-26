<?php

namespace App\Doctrine;

use App\Kernel;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/** PostgreSQL rend les dates dans le fuseau de la connexion. Sans ce réglage, il dépend du serveur. */
#[AsMiddleware]
final class TimezoneMiddleware implements Middleware
{
    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(#[\SensitiveParameter] array $params): Connection
            {
                $connection = parent::connect($params);
                $connection->exec("SET TIME ZONE '".Kernel::TIMEZONE."'");

                return $connection;
            }
        };
    }
}

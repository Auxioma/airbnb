<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reconnaît les adresses jetables (Yopmail, Mailinator...).
 *
 * Pour mettre la liste à jour, remplacer les domaines du fichier par ceux de
 * https://raw.githubusercontent.com/disposable-email-domains/disposable-email-domains/main/disposable_email_blocklist.conf
 */
final class DisposableEmails
{
    public const ERROR = 'Les adresses e-mail jetables ne sont pas acceptées.';

    public function __construct(
        private readonly MxResolver $mxResolver,
        #[Autowire('%kernel.project_dir%/config/disposable_email_domains.txt')]
        private readonly string $listPath,
    ) {
    }

    public function isDisposable(string $email): bool
    {
        $domain = substr(strrchr($email, '@'), 1);
        // Git peut enregistrer le fichier avec des fins de ligne Windows.
        $list = str_replace("\r", '', file_get_contents($this->listPath))."\n";
        if (self::isListed($domain, $list)) {
            return true;
        }

        // Ces services ouvrent souvent de nouveaux domaines, mais gardent le même serveur de messagerie.
        return array_any($this->mxResolver->find($domain), static fn (string $host): bool => self::isListed($host, $list));
    }

    /** Un sous-domaine d'un domaine de la liste est aussi refusé. */
    private static function isListed(string $domain, string $list): bool
    {
        $domain = strtolower($domain);
        while (str_contains($domain, '.')) {
            if (str_contains($list, "\n".$domain."\n")) {
                return true;
            }
            $domain = explode('.', $domain, 2)[1];
        }

        return false;
    }
}

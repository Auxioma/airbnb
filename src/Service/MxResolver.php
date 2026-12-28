<?php

namespace App\Service;

/** Serveurs de messagerie d'un domaine. Service à part pour que les tests n'appellent pas le DNS. */
class MxResolver
{
    /** @return list<string> vide si le DNS ne répond pas */
    public function find(string $domain): array
    {
        // Le point final empêche le système d'ajouter son propre suffixe au domaine.
        return array_column(@dns_get_record($domain.'.', \DNS_MX) ?: [], 'target');
    }
}

<?php

namespace App\Tests\Controller;

use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LegalTest extends WebTestCase
{
    #[TestWith(['/fr-fr/mentions-legales', 'Mentions légales'])]
    #[TestWith(['/fr-fr/confidentialite', 'Confidentialité'])]
    #[TestWith(['/fr-fr/conditions', 'Conditions d’utilisation'])]
    #[TestWith(['/gb-en/conditions', 'Terms of use'])]
    public function testDraftIsMarkedAndNotIndexed(string $url, string $title): void
    {
        $client = self::createClient();
        $client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', $title);
        $this->assertSelectorExists('.site-footer a[href="'.$url.'"]');
        // À retirer quand un juriste a validé les pages (app.legal_approved).
        $this->assertSelectorExists('.legal__draft');
        $this->assertResponseHeaderSame('X-Robots-Tag', 'noindex');
        str_starts_with($url, '/gb-en') ? $this->assertSelectorTextContains('.legal', 'only available in French') : $this->assertSelectorTextNotContains('.legal', 'seulement en français');
    }
}

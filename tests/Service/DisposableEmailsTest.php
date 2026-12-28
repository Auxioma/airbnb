<?php

namespace App\Tests\Service;

use App\Service\DisposableEmails;
use App\Tests\FakeMxResolver;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DisposableEmailsTest extends TestCase
{
    #[TestWith(['ana@yopmail.com', true])]
    #[TestWith(['ana@YOPmail.fr', true])]
    #[TestWith(['ana@mailinator.com', true])]
    #[TestWith(['ana@sous.domaine.yopmail.com', true])]
    #[TestWith(['ana@nouveau-jetable.test', true])]
    #[TestWith(['ana@gmail.com', false])]
    #[TestWith(['ana@orange.fr', false])]
    #[TestWith(['ana@pasyopmail.com', false])]
    #[TestWith(['yopmail.com@example.com', false])]
    public function testDisposableAddressesAreRecognized(string $email, bool $expected): void
    {
        $emails = new DisposableEmails(new FakeMxResolver(), \dirname(__DIR__, 2).'/config/disposable_email_domains.txt');

        $this->assertSame($expected, $emails->isDisposable($email));
    }
}

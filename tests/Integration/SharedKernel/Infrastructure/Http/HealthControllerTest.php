<?php

declare(strict_types=1);

namespace App\Tests\Integration\SharedKernel\Infrastructure\Http;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthControllerTest extends WebTestCase
{
    public function testItReportsThatTheApplicationAndTheDatabaseAreUp(): void
    {
        $client = self::createClient();

        $client->request('GET', '/health');

        self::assertResponseStatusCodeSame(200);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertSame('{"status":"ok","database":"ok"}', $client->getResponse()->getContent());
    }
}

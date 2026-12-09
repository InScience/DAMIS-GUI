<?php

namespace App\Tests\Functional;

/** Public AWStats pages (help menu); DAMIS_AWSTATS_DIR points to tests/fixtures/awstats (phpunit.xml.dist). */
class StatisticsTest extends DamisWebTestCase
{
    public function testAnonymousVisitorSeesLatestMonth(): void
    {
        $this->client->request('GET', '/statistics');
        self::assertResponseRedirects('/statistics/lt/2026-01');

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/statistics/en/2026-01/awstats.damis.html');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('fixture statistics page', $this->client->getInternalResponse()->getContent());
    }

    public function testHelpMenuLinksToStatistics(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.dropdown-menu a[href="/statistics"]'));
    }

    public function testOnlyStatisticsFilesAreServed(): void
    {
        $this->client->request('GET', '/statistics/en/2025-12');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/statistics/en/2026-01/awstats.damis.missing.html');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/statistics/en/2026-01/..%2F..%2F..%2Fphpunit.xml.dist');
        self::assertResponseStatusCodeSame(404);
    }
}

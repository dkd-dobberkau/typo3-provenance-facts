<?php

declare(strict_types=1);

namespace CmsProvenance\ProvenanceFacts\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class FactsTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['cms-provenance/provenance', 'cms-provenance/provenance-facts'];
    protected array $coreExtensionsToLoad = ['rte_ckeditor'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/FactsScenario.csv');
        $this->setUpFrontendRootPage(1, ['EXT:provenance_facts/Tests/Functional/Fixtures/page.typoscript']);
        $this->get(SiteWriter::class)->createNewBasicSite('main', 1, 'http://localhost/');
    }

    #[Test]
    public function quotedTextIsAnchoredOnThePage(): void
    {
        $html = $this->body($this->request('http://localhost/'));

        self::assertStringContainsString(
            'Revenue grew to <span id="fact-revenue-2025" class="cps-fact" itemscope itemtype="https://schema.org/Claim"><span itemprop="text">12.4 million EUR</span></span> in 2025.',
            $html
        );
        self::assertStringNotContainsString('fact-draft-fact', $html);
    }

    #[Test]
    public function recordListsTheVisibleFactsAsClaims(): void
    {
        $record = $this->record($this->body($this->request('http://localhost/')));

        self::assertCount(1, $record->claim);
        self::assertSame('http://localhost/#fact-revenue-2025', $record->claim[0]->{'@id'});
        self::assertSame('https://schema.org/revenue', $record->claim[0]->predicate);
        self::assertSame('12400000', $record->claim[0]->object);
        self::assertSame(2, $record->cpsConformance, 'facts alone do not raise the level; L4 needs a signature as well');
    }

    #[Test]
    public function factIsPublishedAsWebAnnotation(): void
    {
        $response = $this->request('http://localhost/.well-known/content-provenance/facts/revenue-2025');
        $annotation = json_decode($this->body($response), false, 512, JSON_THROW_ON_ERROR);

        self::assertStringStartsWith('application/ld+json', $response->getHeaderLine('Content-Type'));
        self::assertSame('http://localhost/.well-known/content-provenance/facts/revenue-2025', $annotation->id);
        self::assertSame('Annotation', $annotation->type);
        self::assertSame('http://localhost/', $annotation->target->source);
        self::assertSame('fact-revenue-2025', $annotation->target->selector[0]->value);
        self::assertSame('12.4 million EUR', $annotation->target->selector[1]->exact);
        self::assertSame('https://example.org/annual-report.pdf', $annotation->body->evidence);
    }

    #[Test]
    public function duplicateFactIdIsResolvedWithinTheRequestingSite(): void
    {
        // Imported directly, bypassing the DataHandler that keeps ids unique.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SecondSite.csv');
        $this->get(SiteWriter::class)->createNewBasicSite('second', 3, 'http://second.localhost/');

        $first = json_decode($this->body($this->request('http://localhost/.well-known/content-provenance/facts/revenue-2025')), false, 512, JSON_THROW_ON_ERROR);
        $second = json_decode($this->body($this->request('http://second.localhost/.well-known/content-provenance/facts/revenue-2025')), false, 512, JSON_THROW_ON_ERROR);

        self::assertSame('12.4 million EUR', $first->target->selector[1]->exact);
        self::assertSame('9 million EUR', $second->target->selector[1]->exact);
        self::assertSame('http://second.localhost/', $second->target->source);
    }

    #[Test]
    public function hiddenFactsAndFactsOnHiddenPagesAreNotPublished(): void
    {
        self::assertSame(404, $this->request('http://localhost/.well-known/content-provenance/facts/draft-fact')->getStatusCode());
        self::assertSame(404, $this->request('http://localhost/.well-known/content-provenance/facts/secret')->getStatusCode());
        self::assertSame(404, $this->request('http://localhost/.well-known/content-provenance/facts/unknown')->getStatusCode());
    }

    #[Test]
    public function takenFactIdIsRefusedInsteadOfRenamed(): void
    {
        $dataHandler = $this->dataHandler([
            'NEW1' => ['pid' => 1, 'content_uid' => 1, 'fact_id' => 'Revenue-2025', 'quote' => 'x', 'subject' => 'https://example.org', 'predicate' => 'name'],
        ]);

        self::assertArrayNotHasKey('NEW1', $dataHandler->substNEWwithIDs);
        self::assertStringContainsString('"revenue-2025" is already used', implode(' ', $dataHandler->errorLog));
    }

    #[Test]
    public function factKeepingItsOwnIdIsSaved(): void
    {
        $dataHandler = $this->dataHandler([1 => ['fact_id' => 'revenue-2025', 'quote' => '12.4 million']]);

        self::assertSame([], $dataHandler->errorLog);
        self::assertSame('12.4 million', BackendUtility::getRecord('tx_provenancefacts_fact', 1)['quote']);
    }

    #[Test]
    public function freeFactIdIsSavedUnchanged(): void
    {
        $dataHandler = $this->dataHandler([
            'NEW1' => ['pid' => 1, 'content_uid' => 1, 'fact_id' => 'founding-year', 'quote' => 'x', 'subject' => 'https://example.org', 'predicate' => 'name'],
        ]);

        self::assertSame('founding-year', BackendUtility::getRecord('tx_provenancefacts_fact', (int)$dataHandler->substNEWwithIDs['NEW1'])['fact_id']);
    }

    private function dataHandler(array $facts): DataHandler
    {
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['tx_provenancefacts_fact' => $facts], []);
        $dataHandler->process_datamap();

        return $dataHandler;
    }

    private function request(string $url): ResponseInterface
    {
        return $this->executeFrontendSubRequest(new InternalRequest($url));
    }

    private function body(ResponseInterface $response): string
    {
        return (string)$response->getBody();
    }

    private function record(string $html): \stdClass
    {
        self::assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches));
        return json_decode($matches[1], false, 512, JSON_THROW_ON_ERROR);
    }
}

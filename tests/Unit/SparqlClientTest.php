<?php

namespace Wexample\SymfonyRemoteSparql\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Wexample\PhpApi\Common\ClientOptions;
use Wexample\PhpRemote\Enum\RemoteState;
use Wexample\PhpRemote\Exception\RemoteException;
use Wexample\SymfonyRemote\Tests\Traits\TestCase\RemoteTestCaseTrait;
use Wexample\SymfonyRemoteSparql\DependencyInjection\WexampleSymfonyRemoteSparqlExtension;
use Wexample\SymfonyRemoteSparql\Helper\SparqlValueHelper;
use Wexample\SymfonyRemoteSparql\Service\SparqlClient;

class SparqlClientTest extends TestCase
{
    use RemoteTestCaseTrait;

    private function client(HttpClientInterface $httpClient): SparqlClient
    {
        return new SparqlClient($httpClient, 'sparql_wikidata', 'Wikidata', 'https://query.example/sparql', 'tests/1.0', 'http://www.wikidata.org/entity/', new ClientOptions(timeout: 5, retries: 2, retryDelay: 0));
    }

    public function testItFollowsTheNormOfTheRemotes(): void
    {
        // One client per endpoint: the key is the endpoint's, not the class's.
        $this->assertRemoteIsNamed($this->client(new MockHttpClient([])), 'sparql_wikidata');
        $this->assertRemoteChecksOnce($this->client(...));
    }

    public function testTheExtensionBuildsAClientPerEndpoint(): void
    {
        $wikidata = $this->buildRemoteService(new WexampleSymfonyRemoteSparqlExtension(), SparqlClient::class);

        $this->assertSame('sparql_wikidata', $wikidata->getKey());
        $this->assertEquals(new ClientOptions(timeout: 120, retries: 2, retryDelay: 10), (new ReflectionProperty($wikidata, 'options'))->getValue($wikidata));

        $other = $this->buildRemoteService(new WexampleSymfonyRemoteSparqlExtension(), 'wexample_symfony_remote_sparql.endpoint.parliament', [
            'user_agent' => 'app/2.0',
            'endpoints' => ['parliament' => ['url' => 'https://data.example/sparql', 'options' => ['retries' => 0]]],
        ]);

        $this->assertSame('sparql_parliament', $other->getKey());
        $this->assertSame('parliament SPARQL endpoint', $other->getLabel());
        $this->assertSame(0, (new ReflectionProperty($other, 'options'))->getValue($other)->retries);
        $this->assertSame(['User-Agent' => 'app/2.0'], (new ReflectionProperty($other, 'headers'))->getValue($other));
    }

    private function answer(): MockResponse
    {
        return new MockResponse(json_encode(['head' => ['vars' => ['person', 'label', 'start']], 'results' => ['bindings' => [
            [
                'person' => ['type' => 'uri', 'value' => 'http://www.wikidata.org/entity/Q3052772'],
                'label' => ['type' => 'literal', 'value' => 'Emmanuel Macron', 'xml:lang' => 'fr'],
                'start' => ['type' => 'literal', 'value' => '2017-05-14T00:00:00Z'],
            ],
            ['person' => ['type' => 'uri', 'value' => 'http://example.org/other/1']],
        ]]]));
    }

    public function testRowsAreReadPlainTheEntitiesShort(): void
    {
        $requests = [];
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$url, $options['normalized_headers']['user-agent'][0] ?? null];

            return $this->answer();
        });

        $rows = $this->client($httpClient)->select('SELECT ?person WHERE {}');

        $this->assertSame([
            ['person' => 'Q3052772', 'label' => 'Emmanuel Macron', 'start' => '2017-05-14T00:00:00Z'],
            ['person' => 'http://example.org/other/1'],
        ], $rows);
        $this->assertStringStartsWith('https://query.example/sparql?query=SELECT', $requests[0][0]);
        $this->assertSame('User-Agent: tests/1.0', $requests[0][1]);
    }

    public function testAFailureIsTriedAgain(): void
    {
        $httpClient = new MockHttpClient([new MockResponse('', ['http_code' => 502]), $this->answer()]);

        $this->assertCount(2, $this->client($httpClient)->select('SELECT ?person WHERE {}'));
    }

    public function testTheLastFailureIsARemoteException(): void
    {
        $httpClient = new MockHttpClient(array_fill(0, 3, new MockResponse('', ['http_code' => 503])));

        try {
            $this->client($httpClient)->select('SELECT ?person WHERE {}');
            $this->fail('No exception.');
        } catch (RemoteException $exception) {
            $this->assertSame('sparql_wikidata', $exception->remoteKey);
        }
    }

    public function testAnAnswerOfAnotherFormatIsARemoteException(): void
    {
        $this->expectException(RemoteException::class);

        $this->client(new MockHttpClient(array_fill(0, 3, new MockResponse('{"error": "maintenance"}'))))->select('SELECT ?person WHERE {}');
    }

    public function testTheStatusAsksOnce(): void
    {
        $this->assertSame(RemoteState::Up, $this->client(new MockHttpClient(new MockResponse('{"head": {}, "boolean": true}')))->checkStatus()->state);
    }

    public function testDatesAreDays(): void
    {
        $this->assertSame('2017-05-14', SparqlValueHelper::toDate('2017-05-14T00:00:00Z')?->format('Y-m-d'));
        $this->assertNull(SparqlValueHelper::toDate('t1234567'));
        $this->assertNull(SparqlValueHelper::toDate(null));
    }
}

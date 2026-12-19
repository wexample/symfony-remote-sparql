<?php

namespace Wexample\SymfonyRemoteSparql\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Wexample\PhpApi\Common\ClientOptions;
use Wexample\PhpRemote\Class\RemoteStatus;
use Wexample\PhpRemote\Exception\RemoteException;
use Wexample\SymfonyRemote\Class\AbstractHttpRemote;

/**
 * One SPARQL endpoint, asked over HTTP GET and read as plain rows: a value per
 * variable, the unbound ones left out, the entity URIs short (`Q42`) when the
 * endpoint names a prefix to cut.
 *
 * A failure — the endpoint unreachable, an error status, an answer that is no
 * SPARQL JSON — is tried again as the options say, then raised as a
 * RemoteException.
 */
class SparqlClient extends AbstractHttpRemote
{
    /**
     * @param string $userAgent who asks: Wikidata's service turns away requests that do not say
     */
    public function __construct(
        HttpClientInterface $httpClient,
        private readonly string $key,
        private readonly string $label,
        private readonly string $url,
        string $userAgent,
        private readonly ?string $entityPrefix = null,
        ClientOptions $options = new ClientOptions(timeout: 120, retries: 2, retryDelay: 10),
    ) {
        parent::__construct($httpClient, $options, ['User-Agent' => $userAgent]);
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    protected function probe(): RemoteStatus
    {
        $this->query('ASK {}');

        return RemoteStatus::up();
    }

    /**
     * @return list<array<string, string>> one row per result
     *
     * @throws RemoteException when the endpoint still fails after the last attempt
     */
    public function select(string $sparql): array
    {
        $rows = [];

        foreach ($this->query($sparql)['results']['bindings'] ?? [] as $binding) {
            $row = [];

            foreach ($binding as $variable => $value) {
                $row[$variable] = 'uri' === $value['type'] && null !== $this->entityPrefix && str_starts_with($value['value'], $this->entityPrefix)
                    ? substr($value['value'], strlen($this->entityPrefix))
                    : $value['value'];
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @return array<string, mixed> the decoded SPARQL JSON
     */
    private function query(string $sparql): array
    {
        // Public endpoints drop or cut a long answer now and then: asked again, they give it.
        return $this->request('GET', $this->url, [
            'query' => ['query' => $sparql],
            'headers' => ['Accept' => 'application/sparql-results+json'],
        ], function (ResponseInterface $response): array {
            $answer = $response->toArray();

            if (! isset($answer['results']['bindings']) && ! isset($answer['boolean'])) {
                throw new RemoteException($this->key, 'The answer is no SPARQL JSON result.');
            }

            return $answer;
        });
    }
}

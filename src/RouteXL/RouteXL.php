<?php

declare(strict_types=1);

namespace RouteXL;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use RouteXL\Exception\NotEnoughLocationsException;
use RouteXL\Exception\RequestException;

/*
 * This file is part of the RouteXL package.
 *
 * (c) Tom Coonen <tom@creacoon.nl>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
class RouteXL
{
    public const API_ENDPOINT = 'https://api.routexl.com/';

    /** @var array<int, string> */
    protected const HTTP_MESSAGES = [
        200 => 'OK',
        204 => 'No distance matrix, tour or route was found',
        401 => 'Authentication problem',
        403 => 'Too many locations for your subscription',
        409 => 'No input or no locations found',
        429 => 'Another route in progress',
    ];

    /** @var array<int, array<string, mixed>> */
    protected array $itinerary = [];

    protected bool $skipItineraryOptimization = false;

    protected string $result = '';

    protected int $httpCode = 0;

    protected ClientInterface $client;

    public function __construct(
        protected string $username,
        protected string $password,
        ?ClientInterface $client = null,
    ) {
        $this->client = $client ?? new Client([
            'base_uri' => self::API_ENDPOINT,
            'timeout' => 60,
        ]);
    }

    /**
     * @throws RequestException when the API is unreachable or the credentials are wrong
     */
    public function apiStatus(): bool
    {
        $this->doRequest('GET', 'status/creacoon');

        if (($this->getResult()->echo ?? null) !== 'creacoon') {
            throw new RequestException('Unexpected status response from RouteXL', $this->httpCode);
        }

        return true;
    }

    /**
     * @param array<int, array<string, mixed>> $locations
     */
    public function addLocations(array $locations): void
    {
        foreach ($locations as $location) {
            $this->itinerary[] = $location;
        }
    }

    public function skipOptimization(): void
    {
        $this->skipItineraryOptimization = true;
    }

    /**
     * @throws NotEnoughLocationsException
     * @throws RequestException
     */
    public function tour(): bool
    {
        if (count($this->itinerary) < 2) {
            throw new NotEnoughLocationsException('Not enough locations available to route (min 2).');
        }

        $formParams = ['locations' => json_encode($this->itinerary, JSON_THROW_ON_ERROR)];

        if ($this->skipItineraryOptimization) {
            $formParams['skipOptimisation'] = 'true';
        }

        $this->doRequest('POST', 'tour', ['form_params' => $formParams]);

        return true;
    }

    public function getResult(): mixed
    {
        return json_decode($this->result);
    }

    public function getHttpCode(): int
    {
        return $this->httpCode;
    }

    public function getHttpMessage(): string
    {
        return self::HTTP_MESSAGES[$this->httpCode] ?? "Unexpected HTTP status {$this->httpCode}";
    }

    /**
     * @param array<string, mixed> $options
     *
     * @throws RequestException
     */
    protected function doRequest(string $type, string $method, array $options = []): void
    {
        $this->result = '';
        $this->httpCode = 0;

        try {
            $response = $this->client->request($type, self::API_ENDPOINT . $method, [
                'auth' => [$this->username, $this->password],
                'http_errors' => false,
                ...$options,
            ]);
        } catch (GuzzleException $exception) {
            throw new RequestException("RouteXL request failed: {$exception->getMessage()}", 0, $exception);
        }

        $this->httpCode = $response->getStatusCode();

        if ($this->httpCode !== 200) {
            throw new RequestException($this->getHttpMessage(), $this->httpCode);
        }

        $this->result = (string) $response->getBody();
    }
}

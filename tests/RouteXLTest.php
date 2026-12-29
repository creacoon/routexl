<?php

declare(strict_types=1);

namespace Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use RouteXL\Exception\NotEnoughLocationsException;
use RouteXL\Exception\RequestException;
use RouteXL\Exception\RouteXLException;
use RouteXL\RouteXL;

class RouteXLTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $history = [];

    private function routeXL(Response|\Throwable ...$responses): RouteXL
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new RouteXL('user', 'secret', new Client(['handler' => $stack]));
    }

    private const LOCATIONS = [
        ['name' => '1', 'lat' => 52.3702, 'lng' => 4.8951],
        ['name' => 'A & B', 'lat' => 52.0907, 'lng' => 5.1214, 'restrictions' => ['due' => 60]],
    ];

    public function test_tour_posts_the_locations_as_a_form_and_returns_the_decoded_result(): void
    {
        $routeXL = $this->routeXL(new Response(200, [], '{"feasible":true,"count":2,"route":{"0":{"name":"1","arrival":0,"distance":0}}}'));
        $routeXL->addLocations(self::LOCATIONS);

        $this->assertTrue($routeXL->tour());

        $request = $this->history[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.routexl.com/tour', (string) $request->getUri());
        $this->assertSame('Basic ' . base64_encode('user:secret'), $request->getHeaderLine('Authorization'));
        $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));

        parse_str((string) $request->getBody(), $form);
        $this->assertSame(self::LOCATIONS, json_decode($form['locations'], true));
        $this->assertArrayNotHasKey('skipOptimisation', $form);

        $result = $routeXL->getResult();
        $this->assertTrue($result->feasible);
        $this->assertSame('1', $result->route->{'0'}->name);
    }

    public function test_skip_optimization_is_sent_to_the_api(): void
    {
        $routeXL = $this->routeXL(new Response(200, [], '{}'));
        $routeXL->addLocations(self::LOCATIONS);
        $routeXL->skipOptimization();
        $routeXL->tour();

        parse_str((string) $this->history[0]['request']->getBody(), $form);
        $this->assertSame('true', $form['skipOptimisation']);
    }

    public function test_a_tour_needs_at_least_two_locations(): void
    {
        $routeXL = $this->routeXL();
        $routeXL->addLocations([self::LOCATIONS[0]]);

        $this->expectException(NotEnoughLocationsException::class);
        $routeXL->tour();
    }

    public function test_an_api_error_throws_a_request_exception_with_the_routexl_message(): void
    {
        $routeXL = $this->routeXL(new Response(429));
        $routeXL->addLocations(self::LOCATIONS);

        try {
            $routeXL->tour();
            $this->fail('No exception thrown');
        } catch (RequestException $exception) {
            $this->assertInstanceOf(RouteXLException::class, $exception);
            $this->assertSame('Another route in progress', $exception->getMessage());
            $this->assertSame(429, $exception->getCode());
            $this->assertSame(429, $routeXL->getHttpCode());
        }
    }

    public function test_an_unknown_status_still_gets_a_message(): void
    {
        $routeXL = $this->routeXL(new Response(500));
        $routeXL->addLocations(self::LOCATIONS);

        $this->expectExceptionObject(new RequestException('Unexpected HTTP status 500', 500));
        $routeXL->tour();
    }

    public function test_a_connection_error_throws_a_request_exception(): void
    {
        $routeXL = $this->routeXL(new ConnectException('timed out', new Request('POST', 'tour')));
        $routeXL->addLocations(self::LOCATIONS);

        $this->expectException(RequestException::class);
        $this->expectExceptionMessage('RouteXL request failed: timed out');
        $routeXL->tour();
    }

    public function test_api_status_checks_the_echo(): void
    {
        $this->assertTrue($this->routeXL(new Response(200, [], '{"echo":"creacoon"}'))->apiStatus());
        $this->assertSame('https://api.routexl.com/status/creacoon', (string) $this->history[0]['request']->getUri());

        $this->expectException(RequestException::class);
        $this->routeXL(new Response(200, [], '{"echo":"other"}'))->apiStatus();
    }

    public function test_api_status_with_wrong_credentials(): void
    {
        $this->expectExceptionObject(new RequestException('Authentication problem', 401));
        $this->routeXL(new Response(401))->apiStatus();
    }
}

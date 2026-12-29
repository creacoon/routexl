# RouteXL

A small PHP wrapper for the [RouteXL API](https://www.routexl.com/blog/api/): it orders a list of locations into the
shortest tour, optionally with time windows.

Requires PHP 8.2 or newer and Guzzle 7.

## Installation

```bash
composer require creacoon/routexl
```

## Usage

```php
use RouteXL\Exception\RouteXLException;
use RouteXL\RouteXL;

$routeXL = new RouteXL($username, $password);

$routeXL->addLocations([
    ['name' => 'Depot', 'lat' => 52.3702, 'lng' => 4.8951],
    ['name' => 'Customer', 'lat' => 52.0907, 'lng' => 5.1214, 'servicetime' => 5, 'restrictions' => ['ready' => 15, 'due' => 60]],
]);

// Keep the locations in the given order and only calculate times and distances.
// $routeXL->skipOptimization();

try {
    $routeXL->tour();
} catch (RouteXLException $exception) {
    // NotEnoughLocationsException (fewer than two locations) or RequestException (connection or API error,
    // with the HTTP status as the code, for example 429 when another route is still being calculated).
}

$tour = $routeXL->getResult(); // feasible, count and route, as returned by RouteXL
```

`$routeXL->apiStatus()` returns `true` when the API is reachable and the credentials work.

Pass your own `GuzzleHttp\ClientInterface` as the third constructor argument to change timeouts or to mock the API in
tests.

## Tests

```bash
composer install
composer test
```

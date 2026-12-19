<?php

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Test double for outgoing HTTP (Gotenberg screenshots): returns a tiny fake PNG.
 */
final class GotenbergMock
{
    public function __invoke(string $method, string $url): MockResponse
    {
        if (!str_ends_with($url, '/forms/chromium/screenshot/html')) {
            return new MockResponse('', ['http_code' => 404]);
        }

        return new MockResponse("\x89PNG fake", ['response_headers' => ['content-type' => 'image/png']]);
    }
}

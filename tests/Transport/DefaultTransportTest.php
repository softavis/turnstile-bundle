<?php

declare(strict_types=1);

namespace Softavis\TurnstileBundle\Tests\Transport;

use Composer\InstalledVersions;
use GuzzleHttp\Psr7\HttpFactory;
use PHPUnit\Framework\TestCase;
use Softavis\Turnstile\Exception\ResponseException;
use Softavis\Turnstile\HttpTurnstileVerifier;
use Softavis\Turnstile\VerificationRequest;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DefaultTransportTest extends TestCase
{
    public function testGuzzleFactoriesAndPsr18ClientSendSiteverifyRequest(): void
    {
        $captured = [];
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$captured) {
            $captured = ['method' => $method, 'url' => $url, 'headers' => $options['normalized_headers'], 'body' => $options['body']];

            return new MockResponse('{"success":true,"hostname":"example.com","action":"login"}', [
                'response_headers' => ['Content-Type: application/json'],
            ]);
        });
        $factory = new HttpFactory();
        $verifier = new HttpTurnstileVerifier('secret', new Psr18Client($httpClient, $factory, $factory), $factory, $factory);

        $result = $verifier->verify(new VerificationRequest(
            response: 'token',
            expectedAction: 'login',
            expectedHostnames: ['example.com'],
        ));

        self::assertTrue($result->isAccepted());
        self::assertSame('POST', $captured['method']);
        self::assertSame('https://challenges.cloudflare.com/turnstile/v0/siteverify', $captured['url']);
        self::assertSame('secret=secret&response=token', self::body($captured['body']));
        self::assertStringContainsString('application/x-www-form-urlencoded', implode(',', $captured['headers']['content-type']));
    }

    public function testMalformedSiteverifyResponseFailsWithoutRetrying(): void
    {
        $client = new MockHttpClient(new MockResponse('invalid-json'));
        $factory = new HttpFactory();
        $verifier = new HttpTurnstileVerifier('secret', new Psr18Client($client, $factory, $factory), $factory, $factory);

        try {
            $verifier->verify(new VerificationRequest(response: 'token'));
            self::fail('Invalid JSON must fail verification.');
        } catch (ResponseException $exception) {
            self::assertSame(1, $client->getRequestsCount());
            self::assertStringNotContainsString('invalid-json', $exception->getMessage());
            if (version_compare(InstalledVersions::getVersion('softavis/turnstile') ?? '0', '2.0.0', '>=')) {
                self::assertNull($exception->getPrevious());
            }
        }
    }

    private static function body(mixed $body): string
    {
        if (is_string($body)) {
            return $body;
        }

        $contents = '';
        while (($chunk = $body()) !== '') {
            $contents .= $chunk;
        }

        return $contents;
    }
}

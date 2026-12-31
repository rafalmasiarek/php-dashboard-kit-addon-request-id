<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKitRequestId\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use rafalmasiarek\DashboardKitRequestId\RequestIdMiddleware;
use rafalmasiarek\DashboardKitRequestId\RequestProcessor;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Asserts which inbound correlation IDs are kept and which are replaced.
 *
 * @package rafalmasiarek\DashboardKitRequestId\Tests
 *
 * @since 2.0.0
 */
#[CoversClass(RequestIdMiddleware::class)]
final class RequestIdMiddlewareTest extends TestCase
{
    /**
     * UUID v4 shape of a generated ID.
     *
     * @var string
     */
    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    /**
     * Runs the middleware with an optional inbound header value.
     *
     * @param string|null $inbound Inbound X-Request-ID, or null to omit it.
     *
     * @return array{string, string} ID booted into the processor, and the response header.
     */
    private function handleWith(?string $inbound): array
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/');
        if ($inbound !== null) {
            $request = $request->withHeader('X-Request-ID', $inbound);
        }

        $processor = new RequestProcessor();
        $handler   = new class implements RequestHandlerInterface {
            /**
             * Returns an empty 200 response.
             *
             * @param ServerRequestInterface $request Request.
             *
             * @return ResponseInterface
             */
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return (new ResponseFactory())->createResponse();
            }
        };

        $response = (new RequestIdMiddleware($processor))->process($request, $handler);

        return [$processor->getRequestId(), $response->getHeaderLine('X-Request-ID')];
    }

    /**
     * Asserts a safe client ID is kept and echoed back.
     *
     * @since 2.0.0
     *
     * @return void
     */
    public function testSafeInboundIdIsKept(): void
    {
        self::assertSame(['cf_req-2026.12:31', 'cf_req-2026.12:31'], $this->handleWith('cf_req-2026.12:31'));
    }

    /**
     * Provides inbound values that must be replaced.
     *
     * @since 2.0.0
     *
     * @return array<string, array{string|null}>
     */
    public static function unsafeIdProvider(): array
    {
        return [
            'absent'           => [null],
            'empty'            => [''],
            'whitespace'       => ['abc def'],
            'log line forgery' => ["abc\tlevel=error"],
            'too long'         => [\str_repeat('a', 129)],
            'non-ascii'        => ['żółć'],
        ];
    }

    /**
     * Asserts an unsafe or missing ID is replaced by a generated UUID v4, used consistently.
     *
     * @since 2.0.0
     *
     * @param string|null $inbound Inbound header value.
     *
     * @return void
     */
    #[DataProvider('unsafeIdProvider')]
    public function testUnsafeInboundIdIsReplaced(?string $inbound): void
    {
        [$booted, $echoed] = $this->handleWith($inbound);

        self::assertMatchesRegularExpression(self::UUID_V4, $booted);
        self::assertSame($booted, $echoed);
    }
}

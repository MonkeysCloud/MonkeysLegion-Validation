<?php

declare(strict_types=1);

namespace MonkeysLegion\Validation\Tests;

use GuzzleHttp\Psr7\HttpFactory;
use MonkeysLegion\Validation\Attributes\NotBlank;
use MonkeysLegion\Validation\DtoBinder;
use MonkeysLegion\Validation\Middleware\PrecognitiveValidationMiddleware;
use MonkeysLegion\Validation\Validator;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class PrecognitiveValidationMiddlewareTest extends TestCase
{
    #[TestWith(['{"name":"Ada"}', ['true'], 204, null])]
    #[TestWith(['{"name":""}', ['true'], 422, 'name'])]
    #[TestWith(['{}', ['true'], 422, 'name'])]
    #[TestWith(['{', ['true'], 400, 'body'])]
    #[TestWith(['{"name":"Ada"}', ['true', 'true'], 400, 'Precognition'])]
    #[TestWith(['{"name":"Ada"}', ['false'], 400, 'Precognition'])]
    #[TestWith(['{"name":""}', [], 422, 'name'])]
    public function testPreviewAndRejectedRequestsNeverInvokeTheAction(
        string $body, array $header, int $status, ?string $field,
    ): void {
        $factory = new HttpFactory();
        $request = $factory->createServerRequest('POST', '/users')->withBody($factory->createStream($body));
        if ($header !== []) {
            $request = $request->withHeader('Precognition', $header);
        }
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');

        $response = $this->middleware($factory)->process($request, $handler);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame('Precognition', $response->getHeaderLine('Vary'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame($header === ['true'] ? 'true' : '', $response->getHeaderLine('Precognition'));
        self::assertSame($status === 204 ? 'true' : '', $response->getHeaderLine('Precognition-Success'));
        if ($field === null) {
            self::assertSame('', (string) $response->getBody());
        } else {
            self::assertSame($field, json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['errors'][0]['field']);
        }
    }

    public function testSubmissionGetsValidatedDtoAndPreservesVary(): void
    {
        $factory = new HttpFactory();
        $request = $factory->createServerRequest('POST', '/users')->withParsedBody(['name' => 'Ada']);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())->method('handle')->willReturnCallback(
            static function (ServerRequestInterface $request) use ($factory): ResponseInterface {
                $dto = $request->getAttribute('dto');
                self::assertInstanceOf(PreviewRequest::class, $dto);
                self::assertSame('Ada', $dto->name);
                return $factory->createResponse(201)->withHeader('Vary', 'Accept');
            },
        );
        $response = $this->middleware($factory)->process($request, $handler);
        self::assertSame(201, $response->getStatusCode());
        self::assertSame(['Accept', 'Precognition'], $response->getHeader('Vary'));
        self::assertFalse($response->hasHeader('Precognition-Success'));
    }

    private function middleware(HttpFactory $factory): PrecognitiveValidationMiddleware
    {
        return new PrecognitiveValidationMiddleware(new DtoBinder(new Validator()), $factory, $factory, PreviewRequest::class);
    }
}

final readonly class PreviewRequest
{
    public function __construct(#[NotBlank] public string $name) {}
}

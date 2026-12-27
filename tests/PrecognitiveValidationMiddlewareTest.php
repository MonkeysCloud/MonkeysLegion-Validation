<?php

declare(strict_types=1);

namespace MonkeysLegion\Validation\Tests;

use GuzzleHttp\Psr7\HttpFactory;
use MonkeysLegion\Validation\Attributes\NotBlank;
use MonkeysLegion\Validation\Contracts\ValidatorInterface;
use MonkeysLegion\Validation\DtoBinder;
use MonkeysLegion\Validation\Middleware\PrecognitiveValidationMiddleware;
use MonkeysLegion\Validation\Validator;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TypeError;

final class PrecognitiveValidationMiddlewareTest extends TestCase
{
    #[TestWith(['{"name":"Ada"}', ['true'], 204, null])]
    #[TestWith(['{"name":""}', ['true'], 422, 'name'])]
    #[TestWith(['{}', ['true'], 422, 'name'])]
    #[TestWith(['{', ['true'], 400, 'body'])]
    #[TestWith(['{"name":"Ada"}', ['true', 'true'], 400, 'Precognition'])]
    #[TestWith(['{"name":"Ada"}', ['false'], 400, 'Precognition'])]
    #[TestWith(['{"name":""}', [], 422, 'name'])]
    #[TestWith(['{"name":null}', ['true'], 422, 'name', 'This field has an invalid type.'])]
    #[TestWith(['{"name":[]}', ['true'], 422, 'name', 'This field has an invalid type.'])]
    #[TestWith(['{"name":[]}', [], 422, 'name', 'This field has an invalid type.'])]
    public function testPreviewAndRejectedRequestsNeverInvokeTheAction(
        string $body, array $header, int $status, ?string $field, ?string $message = null,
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
            $error = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['errors'][0];
            self::assertSame($field, $error['field']);
            if ($message !== null) {
                self::assertSame($message, $error['message']);
            }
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

    #[TestWith([2, 204])]
    #[TestWith(['2', 422])]
    public function testNumericInputMustBeTypedButAnIntegerCanWidenToFloat(int|string $amount, int $status): void
    {
        $factory = new HttpFactory();
        $binder = new DtoBinder(new Validator());
        $middleware = new PrecognitiveValidationMiddleware($binder, $factory, $factory, AmountPreviewRequest::class);
        $request = $factory->createServerRequest('POST', '/orders')->withParsedBody(['amount' => $amount])
            ->withHeader('Precognition', 'true');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');

        self::assertSame($status, $middleware->process($request, $handler)->getStatusCode());
        self::assertSame(2.0, $binder->bind(AmountPreviewRequest::class, $request)['dto']->amount);
    }

    public function testConstructorTypeErrorIsNotTranslated(): void
    {
        $factory = new HttpFactory();
        $middleware = new PrecognitiveValidationMiddleware(
            new DtoBinder(new Validator()), $factory, $factory, FaultyPreviewRequest::class,
        );
        $request = $factory->createServerRequest('POST', '/users')->withParsedBody(['name' => 'Ada'])
            ->withHeader('Precognition', 'true');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');

        $this->expectException(TypeError::class);
        $this->expectExceptionMessage('Unexpected constructor error');
        $middleware->process($request, $handler);
    }

    public function testValidatorTypeErrorIsNotTranslated(): void
    {
        $factory = new HttpFactory();
        $validator = $this->createStub(ValidatorInterface::class);
        $validator->method('validate')->willThrowException(new TypeError('Unexpected validator error'));
        $middleware = new PrecognitiveValidationMiddleware(
            new DtoBinder($validator), $factory, $factory, PreviewRequest::class,
        );
        $request = $factory->createServerRequest('POST', '/users')->withParsedBody(['name' => 'Ada'])
            ->withHeader('Precognition', 'true');
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');

        $this->expectException(TypeError::class);
        $this->expectExceptionMessage('Unexpected validator error');
        $middleware->process($request, $handler);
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

final readonly class AmountPreviewRequest
{
    public function __construct(public float $amount) {}
}

final readonly class FaultyPreviewRequest
{
    public function __construct(public string $name)
    {
        throw new TypeError('Unexpected constructor error');
    }
}

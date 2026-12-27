<?php

declare(strict_types=1);

namespace MonkeysLegion\Validation\Middleware;

use LogicException;
use MonkeysLegion\Validation\DtoBinder;
use MonkeysLegion\Validation\Exceptions\InvalidFieldTypesException;
use MonkeysLegion\Validation\Exceptions\InvalidPayloadJsonException;
use MonkeysLegion\Validation\Exceptions\MissingFieldsException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Route-local DTO validation. Install after authorization, CSRF and throttling. */
final readonly class PrecognitiveValidationMiddleware implements MiddlewareInterface
{
    /** @param class-string $dtoClass */
    public function __construct(
        private DtoBinder $binder,
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
        private string $dtoClass,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!in_array(strtoupper($request->getMethod()), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new LogicException('Precognitive validation must be configured on a write route.');
        }

        $header = $request->getHeader('Precognition');
        if ($header !== [] && (count($header) !== 1 || trim($header[0], " \t") !== 'true')) {
            return $this->errors(400, [['field' => 'Precognition', 'message' => 'Expected a single true value.']], false);
        }
        $preview = $header !== [];

        try {
            ['dto' => $dto, 'result' => $result] = $this->binder->bind($this->dtoClass, $request, strictTypes: true);
        } catch (InvalidPayloadJsonException) {
            return $this->errors(400, [['field' => 'body', 'message' => 'Invalid JSON body.']], $preview);
        } catch (MissingFieldsException $error) {
            return $this->errors(422, array_map(
                static fn (string $field): array => ['field' => $field, 'message' => 'This field is required.'],
                $error->fields,
            ), $preview);
        } catch (InvalidFieldTypesException $error) {
            return $this->errors(422, array_map(
                static fn (string $field): array => ['field' => $field, 'message' => 'This field has an invalid type.'],
                $error->fields,
            ), $preview);
        }

        if (!$result->isValid) {
            return $this->errors(422, $result->toArray(), $preview);
        }

        if ($preview) {
            return $this->preview($this->responses->createResponse(204))->withHeader('Precognition-Success', 'true');
        }

        $response = $handler->handle($request->withAttribute('dto', $dto));
        $vary = array_map(static fn (string $value): string => strtolower(trim($value)), explode(',', $response->getHeaderLine('Vary')));

        return array_intersect(['*', 'precognition'], $vary) === []
            ? $response->withAddedHeader('Vary', 'Precognition')
            : $response;
    }

    /** @param list<array{field: string, message: string}> $errors */
    private function errors(int $status, array $errors, bool $preview): ResponseInterface
    {
        $response = $this->responses->createResponse($status)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Vary', 'Precognition')
            ->withBody($this->streams->createStream(json_encode(['errors' => $errors], JSON_THROW_ON_ERROR)));

        return $preview ? $this->preview($response) : $response;
    }

    private function preview(ResponseInterface $response): ResponseInterface
    {
        return $response->withHeader('Precognition', 'true')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Vary', 'Precognition');
    }
}

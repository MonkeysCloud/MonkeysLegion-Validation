<?php

declare(strict_types=1);

namespace MonkeysLegion\Validation\Exceptions;

use JsonException;

/** The incoming body, not application code, failed JSON decoding. */
final class InvalidPayloadJsonException extends JsonException {}

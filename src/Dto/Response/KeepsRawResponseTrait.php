<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Dto\Response;

use Polkurier\Webservice\Api\ParsedResponseInterface;
use Symfony\Component\Serializer\Attribute\Ignore;

/**
 * Implements {@see ParsedResponseInterface} for a class whose constructor promotes the body to a
 * `$rawResponse` property.
 *
 * The property cannot be declared here: every class that takes it promotes it in its constructor,
 * and PHP refuses a trait property of the same name as a promoted one. A class that uses this and
 * declares no such property is reported by static analysis as reading an undefined property.
 *
 * @phpstan-require-implements ParsedResponseInterface
 *
 * @api
 */
trait KeepsRawResponseTrait
{
    /**
     * @return string|null
     */
    #[Ignore]
    public function getRawResponse(): ?string
    {
        return $this->rawResponse;
    }
}

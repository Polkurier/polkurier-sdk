<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Http\Request;

use Polkurier\Webservice\Api\Http\ApiMethodInterface;
use Polkurier\Webservice\Api\MessageInterface;
use Polkurier\Webservice\Dto\Request\AuthorizationMessage;
use Psr\Http\Message\RequestInterface;

/**
 * Builds a PSR-7 request from an API method, a payload and the credentials to use.
 */
interface RequestFactoryInterface
{
    /**
     * @param ApiMethodInterface $apiMethod
     * @param MessageInterface|null $payload
     * @param AuthorizationMessage|bool|null $authorization
     *
     * @return RequestInterface
     */
    public function create(
        ApiMethodInterface $apiMethod,
        ?MessageInterface $payload = null,
        AuthorizationMessage|bool|null $authorization = null
    ): RequestInterface;

    /**
     * The credentials {@see self::create()} sends for this argument.
     *
     * `null` means the configured credentials and `false` means none, which this turns into the
     * message the request carries, or null for a call that sends none. A caller that checks the
     * credentials before the call asks here, so it checks the ones that go on the wire rather
     * than a copy of the rule.
     *
     * @param AuthorizationMessage|bool|null $authorization
     *
     * @return AuthorizationMessage|null
     */
    public function resolveAuthorization(AuthorizationMessage|bool|null $authorization): ?AuthorizationMessage;
}

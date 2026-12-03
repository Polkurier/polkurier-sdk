<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Exception;

use Polkurier\Webservice\Enum\Http\ApiErrorCodeEnum;

/**
 * The API refused the call for a reason expected to clear on its own.
 *
 * Raised for the rate limit, the maintenance window and a server-side failure. Nothing about the
 * request, the account or the data has to change for the next attempt to get through.
 *
 * Detected from `status_code` or `error_code`, whichever the response has. Either one can be
 * missing.
 *
 * The fault clearing is not the same as the call being safe to repeat: a write has no idempotency
 * key, so one that failed this way may still have gone through. The chapter on retrying in
 * `docs/errors.md` says how to find out before sending it again.
 *
 * @api
 */
class TransientException extends WebserviceException
{
    /**
     * The codes this exception is raised for.
     *
     * {@see ApiErrorCodeEnum::isTransient()} decides; this lists the same cases for a caller that
     * wants them as strings.
     */
    public const array ERROR_CODES = [
        ApiErrorCodeEnum::TooManyRequests->value,
        ApiErrorCodeEnum::MaintenanceMode->value,
        ApiErrorCodeEnum::InternalServerError->value,
    ];

    /**
     * @param int $status
     *
     * @return bool
     */
    public static function isTransientStatus(int $status): bool
    {
        return ApiErrorCodeEnum::findByStatusCode($status)?->isTransient() === true;
    }

    /**
     * @param string $code
     *
     * @return bool
     */
    public static function isTransientCode(string $code): bool
    {
        return ApiErrorCodeEnum::tryFrom($code)?->isTransient() === true;
    }
}

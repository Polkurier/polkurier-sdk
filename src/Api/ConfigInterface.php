<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Api;

use Polkurier\Webservice\Api\Http\ApiMethodInterface;
use Polkurier\Webservice\Dto\Request\AuthorizationMessage;

/**
 * How the SDK should talk to the API.
 *
 * @see \Polkurier\Webservice\Config for the standard implementation and its defaults.
 *
 * @api
 */
interface ConfigInterface
{
    /**
     * @return AuthorizationMessage
     */
    public function getAuthorization(): AuthorizationMessage;

    /**
     * @return string
     */
    public function getApiUrl(): string;

    /**
     * @return int
     */
    public function getApiTimeout(): int;

    /**
     * @return string
     */
    public function getPlatform(): string;

    /**
     * @return string
     */
    public function getPlatformVersion(): string;

    /**
     * @return bool
     */
    public function isSandbox(): bool;

    /**
     * Whether basic logging is enabled (used for error logging).
     *
     * @return bool
     */
    public function isLoggingEnabled(): bool;

    /**
     * Whether the given method's requests and responses are logged in full: basic logging is on
     * and the method is in {@see self::getMethodsToLog()}.
     *
     * @param ApiMethodInterface $apiMethod
     *
     * @return bool
     */
    public function isExtendedLoggingEnabled(ApiMethodInterface $apiMethod): bool;

    /**
     * API methods to log. Empty by default.
     *
     * @return ApiMethodInterface[]
     */
    public function getMethodsToLog(): array;

    /**
     * Whether secrets are logged as they are.
     *
     * Off by default: every field marked {@see \Polkurier\Webservice\Log\Attribute\Sensitive} is
     * replaced with `***` in logged bodies. On, it logs the full payloads, and the logs are then as
     * sensitive as the credentials in them.
     *
     * Objects that could hold a secret, such as the payload and the parsed response, are left out
     * of the log context until this and {@see self::isPersonalDataLoggingEnabled()} are both on:
     * they cannot be prepared field by field, so either flag left off keeps them out.
     *
     * @return bool
     */
    public function isSensitiveDataLoggingEnabled(): bool;

    /**
     * Whether personal data is logged as it is.
     *
     * Off by default: every field marked {@see \Polkurier\Webservice\Log\Attribute\PersonalData} is
     * replaced with `***` in logged bodies. It also gates the log context together with
     * {@see self::isSensitiveDataLoggingEnabled()}: objects that could hold personal data stay out
     * until both are on.
     *
     * @return bool
     */
    public function isPersonalDataLoggingEnabled(): bool;

    /**
     * Whether files in requests and responses are saved for the log.
     *
     * File contents, such as labels and attachments, are never written into a log entry. When this
     * is on, each file is saved in {@see self::getLogFilesDirectory()} and the entry gives its
     * path. When it is off, which is the default, the entry only gives its size.
     *
     * @return bool
     */
    public function isFileLoggingEnabled(): bool;

    /**
     * Where files are saved when {@see self::isFileLoggingEnabled()} is on.
     *
     * Naming one is the application's job. Without it the files go to `polkurier-log-files` in
     * the system's temporary directory, under a name this repository states; a directory already
     * there is written to as it is found, whoever owns it and wherever a link points. A saved
     * file is a customer's document, so on a machine shared with other users this needs to be
     * somewhere only the application reaches.
     *
     * @return string
     */
    public function getLogFilesDirectory(): string;

    /**
     * Whether outgoing payloads are checked before they are sent.
     *
     * On by default. When off, the client-side rules are skipped and only the API checks the
     * payload. A disagreement between the SDK's rules and the API is a bug in the SDK.
     *
     * @return bool
     */
    public function isPayloadValidationEnabled(): bool;
}

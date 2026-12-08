<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice;

use Polkurier\Webservice\Api\ConfigInterface;
use Polkurier\Webservice\Api\Http\ApiMethodInterface;
use Polkurier\Webservice\Dto\Request\AuthorizationMessage;

/**
 * How the SDK should talk to the API.
 *
 * Only the credentials and the platform name and version are required. Everything else has a
 * default. The platform name and version go into the `User-Agent` header of every request, so use
 * something stable and recognisable.
 *
 * Endpoint: if apiUrl is set, it is used. Otherwise the sandbox flag picks the sandbox or the
 * production host.
 *
 * @todo 3.0.0 drop @api, see docs/changelog/planned.md
 *
 * @api
 */
readonly class Config implements ConfigInterface
{
    public const string API_URL = 'https://api.polkurier.pl';
    public const string SANDBOX_API_URL = 'https://api-sandbox.polkurier.pl';
    public const string LOG_FILES_DIRECTORY = 'polkurier-log-files';

    /**
     * @param AuthorizationMessage $authorization
     * @param string $platform
     * @param string $platformVersion
     * @param string|null $apiUrl
     * @param int $apiTimeout
     * @param bool $sandbox
     * @param bool $loggingEnabled
     * @param ApiMethodInterface[] $methodsToLog
     * @param bool $validatePayloads
     * @param bool $logSensitiveData log secrets as they are instead of hiding them. Off by
     *        default, and while it is off every field marked
     *        {@see \Polkurier\Webservice\Log\Attribute\Sensitive} is hidden wherever it
     *        appears in a logged body
     * @param bool $logPersonalData log personal data as it is instead of hiding it. Off by default
     * @param bool $logFiles save files from requests and responses, and point to them from the log.
     *        Off by default
     * @param string|null $logFilesDirectory where to save them, which the application names.
     *        Defaults to `polkurier-log-files` in the system's temporary directory, shared with
     *        every other user of the machine, see
     *        {@see \Polkurier\Webservice\Api\ConfigInterface::getLogFilesDirectory()}
     */
    public function __construct(
        /**
         * @var AuthorizationMessage
         */
        protected AuthorizationMessage $authorization,

        /**
         * @var string
         */
        protected string $platform,

        /**
         * @var string
         */
        protected string $platformVersion,

        /**
         * @var string|null
         */
        protected ?string $apiUrl = null,

        /**
         * @var int
         */
        protected int $apiTimeout = 30,

        /**
         * @var bool
         */
        protected bool $sandbox = false,

        /**
         * @var bool
         */
        protected bool $loggingEnabled = true,

        /**
         * @var ApiMethodInterface[]
         */
        protected array $methodsToLog = [],

        /**
         * @var bool
         */
        protected bool $validatePayloads = true,

        /**
         * @var bool
         */
        protected bool $logSensitiveData = false,

        /**
         * @var bool
         */
        protected bool $logPersonalData = false,

        /**
         * @var bool
         */
        protected bool $logFiles = false,

        /**
         * @var string|null
         */
        protected ?string $logFilesDirectory = null,
    ) {}

    /**
     * @return AuthorizationMessage
     */
    public function getAuthorization(): AuthorizationMessage
    {
        return $this->authorization;
    }

    /**
     * @return string
     */
    public function getPlatform(): string
    {
        return $this->platform;
    }

    /**
     * @return string
     */
    public function getPlatformVersion(): string
    {
        return $this->platformVersion;
    }

    /**
     * @return string
     */
    public function getApiUrl(): string
    {
        return $this->apiUrl ?? ($this->isSandbox() ? static::SANDBOX_API_URL : static::API_URL);
    }

    /**
     * @return int
     */
    public function getApiTimeout(): int
    {
        return $this->apiTimeout;
    }

    /**
     * @return bool
     */
    public function isSandbox(): bool
    {
        return $this->sandbox;
    }

    /**
     * @return bool
     */
    public function isLoggingEnabled(): bool
    {
        return $this->loggingEnabled;
    }

    /**
     * @param ApiMethodInterface $apiMethod
     *
     * @return bool
     */
    public function isExtendedLoggingEnabled(ApiMethodInterface $apiMethod): bool
    {
        return $this->isLoggingEnabled() && \in_array($apiMethod, $this->getMethodsToLog());
    }

    /**
     * @return ApiMethodInterface[]
     */
    public function getMethodsToLog(): array
    {
        return $this->methodsToLog;
    }

    /**
     * @return bool
     */
    public function isSensitiveDataLoggingEnabled(): bool
    {
        return $this->logSensitiveData;
    }

    /**
     * @return bool
     */
    public function isPersonalDataLoggingEnabled(): bool
    {
        return $this->logPersonalData;
    }

    /**
     * @return bool
     */
    public function isFileLoggingEnabled(): bool
    {
        return $this->logFiles;
    }

    /**
     * @return string
     */
    public function getLogFilesDirectory(): string
    {
        return $this->logFilesDirectory
            ?? \sys_get_temp_dir() . \DIRECTORY_SEPARATOR . static::LOG_FILES_DIRECTORY;
    }

    /**
     * @return bool
     */
    public function isPayloadValidationEnabled(): bool
    {
        return $this->validatePayloads;
    }
}

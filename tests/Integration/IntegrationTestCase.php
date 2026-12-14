<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Test\Integration;

use PHPUnit\Framework\TestCase;
use Polkurier\Webservice\Config;
use Polkurier\Webservice\Dto\Request\AuthorizationMessage;
use Polkurier\Webservice\Dto\Request\Order\CreateOrderMessage;
use Polkurier\Webservice\Dto\Response\ErrorMessage;
use Polkurier\Webservice\Entity\Order;
use Polkurier\Webservice\Entity\Order\Address;
use Polkurier\Webservice\Entity\Order\PackItem;
use Polkurier\Webservice\Entity\Order\Pickup;
use Polkurier\Webservice\Enum\Order\PackTypeEnum;
use Polkurier\Webservice\Enum\Order\ShipmentTypeEnum;
use Polkurier\Webservice\Exception\WebserviceException;
use Polkurier\Webservice\PolkurierWebservice;
use Polkurier\Webservice\Serializer\SerializerConfig;

/**
 * Runs the SDK against a real Polkurier API.
 *
 * Skipped unless POLKURIER_API_URL is set, so the default test run stays offline:
 *
 *     POLKURIER_API_URL=https://api-sandbox.polkurier.pl POLKURIER_API_LOGIN=… POLKURIER_API_TOKEN=… \
 *         composer test:integration
 *
 * Responses are read in strict mode, so a field the SDK doesn't map fails the test. Calls that
 * change data run only against the sandbox. Calls that can't be undone, need a code from a phone
 * or move money are sent with a value the API rejects, and the test checks the SDK's exception.
 */
abstract class IntegrationTestCase extends TestCase
{
    /** Set to 1 for a service whose every account is test data, so tests that change data may run. */
    private const string DISPOSABLE_DATA = 'POLKURIER_API_DISPOSABLE_DATA';

    /** Set to 1 to allow calls that send a two-factor code over the account's own transport. */
    private const string SEND_CODES = 'POLKURIER_API_SEND_CODES';

    protected PolkurierWebservice $sdk;

    protected function setUp(): void
    {
        if (self::url() === '') {
            self::markTestSkipped('Set POLKURIER_API_URL to run the integration suite.');
        }
        if ($this->needsCredentials() && self::token() === '') {
            self::markTestSkipped('Set POLKURIER_API_LOGIN and POLKURIER_API_TOKEN for the authenticated methods.');
        }

        $this->sdk = self::client();
    }

    /**
     * @return bool
     */
    protected function needsCredentials(): bool
    {
        return true;
    }

    /**
     * A client reading responses in strict mode.
     *
     * @param bool $validatePayloads false to let a payload the API rejects reach it
     *
     * @return PolkurierWebservice
     */
    protected static function client(bool $validatePayloads = true): PolkurierWebservice
    {
        return new PolkurierWebservice(
            config: new Config(
                authorization: new AuthorizationMessage(token: self::token(), login: self::login()),
                platform: 'polkurier-sdk-tests',
                platformVersion: '2.0.0',
                apiUrl: self::url(),
                validatePayloads: $validatePayloads,
            ),
            serializerConfig: new SerializerConfig(strictResponses: true),
        );
    }

    /**
     * A two-factor code valid at the moment of the run, from POLKURIER_API_TWO_FACTOR_CODE. A code
     * lives for one short window, so it is read per call and never kept. Verifying a token on its own
     * does not spend the requirement: the call the token belongs to is refused without a code too.
     *
     * @return string the code, or '' when none is set
     */
    protected static function twoFactorCode(): string
    {
        return (string)(\getenv('POLKURIER_API_TWO_FACTOR_CODE') ?: '');
    }

    /**
     * Skips a test that changes data unless the service holds data that may be changed: the sandbox,
     * or a service POLKURIER_API_DISPOSABLE_DATA marks as holding test data only. A URL on the
     * production host is refused whatever that variable says, whichever scheme, port or path it
     * carries, so a stray export cannot point a writing test at a real account.
     *
     * @return void
     */
    protected static function requireDisposableData(): void
    {
        $url = \rtrim(self::url(), '/');
        if ($url === Config::SANDBOX_API_URL) {
            return;
        }

        if (!self::isHostOf($url, Config::API_URL) && \getenv(self::DISPOSABLE_DATA) === '1') {
            return;
        }

        self::markTestSkipped(
            'Changes data, so it runs against ' . Config::SANDBOX_API_URL . ' or a service '
            . self::DISPOSABLE_DATA . '=1 marks as holding test data only.',
        );
    }

    /**
     * Whether a URL names the same host as another, so that a different scheme, port or path does
     * not read as a different service. A URL without a scheme is taken as a bare host.
     *
     * @param string $url
     * @param string $other
     *
     * @return bool
     */
    private static function isHostOf(string $url, string $other): bool
    {
        return \strcasecmp(self::hostOf($url), self::hostOf($other)) === 0;
    }

    /**
     * @param string $url
     *
     * @return string the host alone, lowercased, or '' when the URL names none
     */
    private static function hostOf(string $url): string
    {
        $url = \trim($url);
        if ($url !== '' && \preg_match('#^[a-z][a-z0-9+.\-]*://#i', $url) !== 1) {
            $url = 'https://' . $url;
        }

        return \strtolower((string)\parse_url($url, \PHP_URL_HOST));
    }

    /**
     * Skips a test that registers or resends a two-factor token unless POLKURIER_API_SEND_CODES=1.
     *
     * Registering puts a code on the account's transport: an SMS or an e-mail goes out, reaching a
     * real phone or inbox, while an authenticator is only marked as delivered and nothing leaves
     * the service. Having a code to send with the request says nothing about which it is, since an
     * operator can read one from any of them, so the gate covers the call rather than the account.
     *
     * @return void
     */
    protected static function requireCodeSending(): void
    {
        if (\getenv(self::SEND_CODES) !== '1') {
            self::markTestSkipped('Sends a code; set ' . self::SEND_CODES . '=1 to run it.');
        }
    }

    /**
     * Skips a test that depends on the sandbox answering as it does, rather than merely needing a
     * service whose data may be changed. A call that reaches people or systems outside the service
     * belongs here: the sandbox refuses it, and another service may carry it out.
     *
     * @return void
     */
    protected static function requireSandbox(): void
    {
        if (\rtrim(self::url(), '/') !== Config::SANDBOX_API_URL) {
            self::markTestSkipped('Checks how ' . Config::SANDBOX_API_URL . ' answers, so it runs only there.');
        }
    }

    /**
     * Asserts that a call completes and its response maps in strict mode.
     *
     * @param callable(): mixed $call
     *
     * @return void
     */
    protected function assertReads(callable $call): void
    {
        $call();
        $this->addToAssertionCount(1);
    }

    /**
     * Asserts that the API rejects a call with the given error code.
     *
     * @param callable(): mixed $call
     * @param string|int|null $code `error_code`, or `status_code` for an error that has no
     *        `error_code`; null asserts only that the refusal carries an `error_code`
     *
     * @return ErrorMessage
     */
    protected static function assertApiError(callable $call, string|int|null $code = null): ErrorMessage
    {
        try {
            $call();
        } catch (WebserviceException $e) {
            $error = $e->getErrorMessage();
            if ($code === null) {
                self::assertNotNull($error->errorCode, $e->getMessage());

                return $error;
            }

            $actual = \is_int($code) ? $error->statusCode : $error->errorCode;
            self::assertSame($code, $actual, $e->getMessage());

            return $error;
        }
        self::fail('The API accepted the call.');
    }

    /**
     * Makes a call the account may not be allowed to complete. A refusal carrying `$code` is
     * asserted, and what the test would go on to check is skipped; any other code fails the suite
     * instead of being passed over. An account the call is allowed for completes it, and the test
     * carries on with the result.
     *
     * @template T
     *
     * @param callable(): T $call
     * @param list<string> $codes the `error_code` values a refusal may carry, one per service state
     *        the call is legitimately refused in
     * @param string $reason what the rest of the test needs, as the skip reports it
     *
     * @return T
     */
    protected static function completeOrAssertRefusal(callable $call, array $codes, string $reason): mixed
    {
        try {
            return $call();
        } catch (WebserviceException $e) {
            self::assertContains($e->getErrorMessage()->errorCode, $codes, $e->getMessage());
        }

        self::markTestSkipped($reason);
    }

    /**
     * @return \DateTimeImmutable
     */
    protected static function nextWorkday(): \DateTimeImmutable
    {
        $day = new \DateTimeImmutable('tomorrow');
        while ((int)$day->format('N') > 5) {
            $day = $day->modify('+1 day');
        }

        return $day;
    }

    /**
     * A DPD parcel from Poznań to Warsaw, collected on the next working day.
     *
     * @return CreateOrderMessage
     */
    protected static function order(): CreateOrderMessage
    {
        return new CreateOrderMessage(order: new Order(
            courier: 'DPD',
            shipmentType: ShipmentTypeEnum::Box,
            packs: [self::pack()],
            sender: new Address(
                person: 'Jan Kowalski',
                street: 'Długa',
                city: 'Poznań',
                postcode: '61-001',
                email: 'jan.kowalski@example.com',
                phone: '500600700',
                company: 'Acme sp. z o.o.',
                houseNumber: '12',
            ),
            recipient: new Address(
                person: 'Anna Nowak',
                street: 'Krucza',
                city: 'Warszawa',
                postcode: '00-001',
                email: 'anna.nowak@example.com',
                phone: '600700800',
                houseNumber: '5',
            ),
            pickup: new Pickup(
                pickupDate: self::nextWorkday(),
                pickupTimeFrom: self::nextWorkday()->setTime(10, 0),
                pickupTimeTo: self::nextWorkday()->setTime(14, 0),
            ),
            description: 'Books',
        ));
    }

    /**
     * @return PackItem
     */
    protected static function pack(): PackItem
    {
        return new PackItem(length: 30, width: 20, height: 15, weight: 2.5, type: PackTypeEnum::Standard);
    }

    /**
     * @return string
     */
    protected static function url(): string
    {
        return (string)(\getenv('POLKURIER_API_URL') ?: '');
    }

    /**
     * @return string
     */
    protected static function login(): string
    {
        return (string)(\getenv('POLKURIER_API_LOGIN') ?: '');
    }

    /**
     * @return string
     */
    protected static function token(): string
    {
        return (string)(\getenv('POLKURIER_API_TOKEN') ?: '');
    }
}

<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Test\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Polkurier\Webservice\Enum\Http\ApiErrorCodeEnum;
use Polkurier\Webservice\Exception\AuthorizationException;
use Polkurier\Webservice\Exception\TransientException;

/**
 * The enum backing values are the literal strings and numbers the API emits. A typo in one of them
 * silently misclassifies errors, e.g. `TOKEN_IS_NO_ACTIVE` with a trailing E the API never sends
 * would stop expired tokens being recognised as authorization failures.
 */
#[CoversClass(ApiErrorCodeEnum::class)]
#[CoversClass(AuthorizationException::class)]
#[CoversClass(TransientException::class)]
final class ApiCodeEnumTest extends TestCase
{
    public function testRecognisesTheErrorCodeTheApiSendsForAnInactiveToken(): void
    {
        self::assertSame(ApiErrorCodeEnum::TokenNotActive, ApiErrorCodeEnum::from('TOKEN_IS_NO_ACTIV'));
        self::assertTrue(AuthorizationException::isAuthorizationErrorCode('TOKEN_IS_NO_ACTIV'));
    }

    public function testClassifiesEveryAuthorizationStatusCode(): void
    {
        foreach (self::rejectingCases() as $case) {
            self::assertTrue(
                AuthorizationException::isAuthorizationErrorStatus($case->getStatusCode()),
                \sprintf('Status %d should be an authorization error.', $case->getStatusCode())
            );
        }
    }

    /**
     * {@see ApiErrorCodeEnum::rejectsCredentials()} decides which codes mean the credentials were
     * refused; {@see AuthorizationException::ERROR_CODES} repeats them for a caller that wants
     * strings. A case added to one and not the other would stop being reported as an
     * authorization failure.
     *
     * @return void
     */
    public function testTheListedErrorCodesAreTheOnesTheEnumRejectsCredentialsFor(): void
    {
        $fromEnum = \array_map(static fn(ApiErrorCodeEnum $case): string => $case->value, self::rejectingCases());

        self::assertEqualsCanonicalizing($fromEnum, AuthorizationException::ERROR_CODES);
    }

    /**
     * @return list<ApiErrorCodeEnum>
     */
    private static function rejectingCases(): array
    {
        return \array_values(\array_filter(
            ApiErrorCodeEnum::cases(),
            static fn(ApiErrorCodeEnum $case): bool => $case->rejectsCredentials(),
        ));
    }

    /**
     * {@see ApiErrorCodeEnum::isTransient()} decides which conditions the next attempt can get
     * past. A case added to it changes which failures the SDK reports as
     * {@see TransientException}, and so what a caller retries, so the set is named here.
     *
     * @return void
     */
    public function testOnlyTheRateLimitMaintenanceAndAServerFailureClearOnTheirOwn(): void
    {
        $transient = \array_values(\array_filter(
            ApiErrorCodeEnum::cases(),
            static fn(ApiErrorCodeEnum $case): bool => $case->isTransient(),
        ));

        self::assertEqualsCanonicalizing(
            [
                ApiErrorCodeEnum::MaintenanceMode,
                ApiErrorCodeEnum::TooManyRequests,
                ApiErrorCodeEnum::InternalServerError,
            ],
            $transient,
        );
    }

    /**
     * {@see ApiErrorCodeEnum::isTransient()} decides which codes mean a fault that clears on its
     * own; {@see TransientException::ERROR_CODES} repeats them for a caller that wants strings. A
     * case added to one and not the other would stop being reported as transient.
     *
     * @return void
     */
    public function testTheListedErrorCodesAreTheOnesTheEnumCallsTransient(): void
    {
        $fromEnum = \array_map(
            static fn(ApiErrorCodeEnum $case): string => $case->value,
            \array_values(\array_filter(
                ApiErrorCodeEnum::cases(),
                static fn(ApiErrorCodeEnum $case): bool => $case->isTransient(),
            )),
        );

        self::assertEqualsCanonicalizing($fromEnum, TransientException::ERROR_CODES);
    }

    public function testClassifiesEveryTransientFaultFromEitherCode(): void
    {
        foreach (ApiErrorCodeEnum::cases() as $case) {
            if (!$case->isTransient()) {
                continue;
            }
            self::assertTrue(
                TransientException::isTransientCode($case->value),
                \sprintf('%s should be a fault that clears on its own.', $case->value),
            );
            self::assertTrue(
                TransientException::isTransientStatus($case->getStatusCode()),
                \sprintf('Status %d should be a fault that clears on its own.', $case->getStatusCode()),
            );
        }
    }

    public function testCredentialsRefusedIsNeverAFaultThatClearsOnItsOwn(): void
    {
        foreach (self::rejectingCases() as $case) {
            self::assertFalse(
                $case->isTransient(),
                \sprintf('%s needs the credentials to change, so repeating the call cannot help.', $case->value),
            );
        }
    }

    public function testDoesNotClassifyUnrelatedStatusCodesAsAuthorizationErrors(): void
    {
        foreach ([2, 3, 9, 26, 32, 33, 429] as $status) {
            self::assertFalse(
                AuthorizationException::isAuthorizationErrorStatus($status),
                \sprintf('Status %d should not be an authorization error.', $status)
            );
        }
    }

    public function testEveryCaseMapsBackFromItsStatusCodeUnlessTheCodeIsShared(): void
    {
        $codes = \array_map(static fn(ApiErrorCodeEnum $c): int => $c->getStatusCode(), ApiErrorCodeEnum::cases());
        $counts = \array_count_values($codes);

        foreach (ApiErrorCodeEnum::cases() as $case) {
            $expected = $counts[$case->getStatusCode()] === 1 ? $case : null;
            self::assertSame($expected, ApiErrorCodeEnum::findByStatusCode($case->getStatusCode()));
        }
        self::assertSame(15, ApiErrorCodeEnum::ParamsIsEmpty->getStatusCode());
        self::assertSame(ApiErrorCodeEnum::TwoFactorCodeRequired, ApiErrorCodeEnum::findByStatusCode(506001));
        self::assertNull(ApiErrorCodeEnum::findByStatusCode(506006));
        self::assertNull(ApiErrorCodeEnum::findByStatusCode(999));
    }

    public function testRecognisesTheCodesApi116Documents(): void
    {
        self::assertSame(ApiErrorCodeEnum::PinAttemptsExceeded, ApiErrorCodeEnum::findByStatusCode(32));
        self::assertSame(ApiErrorCodeEnum::PinVerificationBusy, ApiErrorCodeEnum::findByStatusCode(33));
        self::assertSame(
            ApiErrorCodeEnum::TwoFactorCannotDeleteProtectedTransportMethod,
            ApiErrorCodeEnum::findByStatusCode(506008)
        );
        self::assertSame(
            ApiErrorCodeEnum::TwoFactorCannotCreateTransportMethodOfType,
            ApiErrorCodeEnum::findByStatusCode(506011)
        );
        self::assertSame(ApiErrorCodeEnum::PinAttemptsExceeded, ApiErrorCodeEnum::from('PIN_ATTEMPTS_EXCEEDED'));
        self::assertFalse(ApiErrorCodeEnum::PinAttemptsExceeded->rejectsCredentials());
        self::assertFalse(ApiErrorCodeEnum::PinVerificationBusy->rejectsCredentials());
    }

    public function testRecognisesTheCodesApi118Documents(): void
    {
        $byStatusCode = [
            34 => ApiErrorCodeEnum::BankAccountOwnershipStatementRequired,
            35 => ApiErrorCodeEnum::BankAccountNotVerified,
            36 => ApiErrorCodeEnum::BankAccountRequired,
            37 => ApiErrorCodeEnum::BankAccountInUse,
            38 => ApiErrorCodeEnum::BankAccountPendingPayout,
            39 => ApiErrorCodeEnum::BankAccountDefaultMoneyBoxPayout,
            40 => ApiErrorCodeEnum::BankAccountLastWithMoneyBoxFunds,
            41 => ApiErrorCodeEnum::MoneyBoxPayoutInProgress,
        ];

        foreach ($byStatusCode as $statusCode => $case) {
            self::assertSame($statusCode, $case->getStatusCode());
            self::assertSame($case, ApiErrorCodeEnum::findByStatusCode($statusCode));
            self::assertSame($case, ApiErrorCodeEnum::from($case->value));
            self::assertFalse($case->rejectsCredentials());
        }
    }
}

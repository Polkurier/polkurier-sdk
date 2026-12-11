<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Test\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;
use Polkurier\Webservice\Dto\Request\TwoFactorToken\ChangeTransportMethodMessage;
use Polkurier\Webservice\Dto\Request\TwoFactorToken\RegisterMessage;
use Polkurier\Webservice\Dto\Request\TwoFactorToken\ResendMessage;
use Polkurier\Webservice\Dto\Request\TwoFactorToken\VerifyMessage;
use Polkurier\Webservice\Dto\Response\TwoFactorToken;
use Polkurier\Webservice\Dto\Response\TwoFactorToken\TransportMethodMessage;
use Polkurier\Webservice\Enum\TwoFactorToken\TwoFactorNamespaceEnum;
use Polkurier\Webservice\Enum\TwoFactorToken\TwoFactorTransportTypeEnum;

/**
 * Registering a token sends a code to the account's phone or e-mail, so those tests run only with
 * POLKURIER_API_SEND_CODES=1. The others send requests the API refuses or rejects.
 *
 * The tests that follow registering run within the resend window: a message went out on
 * registering, so another one is refused with TWO_FACTOR_ALREADY_SENT, while an authenticator app
 * never waits. They expect the rule of API 1.16, which reports `message_sent_at`.
 */
#[Group('integration')]
#[CoversNothing]
final class TwoFactorTokenTest extends IntegrationTestCase
{
    private const string UNKNOWN_TOKEN = '00000000-0000-4000-8000-000000000000';

    public function testATokenIsRegistered(): TwoFactorToken
    {
        self::requireDisposableData();
        if (\getenv('POLKURIER_API_SEND_CODES') !== '1') {
            self::markTestSkipped('Sends a code; set POLKURIER_API_SEND_CODES=1 to run it.');
        }

        $token = $this->sdk->twoFactorToken()->register(
            new RegisterMessage(namespace: TwoFactorNamespaceEnum::ChangeDefaultPhoneNumber),
        );

        self::assertNotSame('', $token->id);

        return $token;
    }

    #[Depends('testATokenIsRegistered')]
    public function testTheCodeIsSentAgainOnlyAfterTheWindow(TwoFactorToken $token): void
    {
        if ($token->messageSentAt !== null) {
            self::assertApiError(
                fn() => $this->sdk->twoFactorToken()->resend(new ResendMessage(token: $token->id)),
                'TWO_FACTOR_ALREADY_SENT',
            );

            return;
        }

        $resent = $this->sdk->twoFactorToken()->resend(new ResendMessage(token: $token->id));

        self::assertSame($token->id, $resent->id);
        self::assertNull($resent->messageSentAt);
    }

    #[Depends('testATokenIsRegistered')]
    public function testTheChannelIsSwitched(TwoFactorToken $token): void
    {
        $other = \array_values(\array_filter(
            $token->availableMethods,
            static fn(TransportMethodMessage $method): bool => $method->id !== $token->transportMethod?->id,
        ));
        if ($other === []) {
            self::markTestSkipped('The account has one channel only.');
        }
        // An authenticator app never waits, so it is the one to switch to when there is one.
        \usort(
            $other,
            static fn(TransportMethodMessage $a, TransportMethodMessage $b): int
                => ($b->type === TwoFactorTransportTypeEnum::Authenticator) <=> ($a->type === TwoFactorTransportTypeEnum::Authenticator),
        );
        $target = $other[0];
        $switch = fn(): TwoFactorToken => $this->sdk->twoFactorToken()->changeTransportMethod(
            new ChangeTransportMethodMessage(token: $token->id, method: $target->id),
        );

        if ($target->type !== TwoFactorTransportTypeEnum::Authenticator && $token->messageSentAt !== null) {
            self::assertApiError($switch, 'TWO_FACTOR_ALREADY_SENT');

            return;
        }

        self::assertSame($target->id, $switch()->transportMethod?->id);
    }

    #[Depends('testATokenIsRegistered')]
    public function testChangingTheChannelNeedsAMethod(TwoFactorToken $token): void
    {
        self::assertApiError(
            fn() => self::client(validatePayloads: false)->twoFactorToken()->changeTransportMethod(
                new ChangeTransportMethodMessage(token: $token->id, method: ''),
            ),
            'PARAMS_IS_EMPTY',
        );
    }

    public function testAWrongCodeForAnUnknownTokenIsInvalid(): void
    {
        $validity = $this->sdk->twoFactorToken()->verify(
            new VerifyMessage(token: self::UNKNOWN_TOKEN, code: '123456'),
        );

        self::assertFalse($validity->valid);
    }

    public function testResendingNeedsAToken(): void
    {
        self::assertApiError(
            fn() => self::client(validatePayloads: false)->twoFactorToken()->resend(
                new ResendMessage(token: ''),
            ),
            'PARAMS_IS_EMPTY',
        );
    }

    /**
     * Two faults in one call, an unknown token and an empty `method`, and the code expected is
     * the token's. {@see self::testResendingNeedsAToken()} expects PARAMS_IS_EMPTY, where the
     * empty parameter is the token itself.
     */
    public function testChangingTheChannelOfAnUnknownTokenIsNotFound(): void
    {
        self::assertApiError(
            fn() => self::client(validatePayloads: false)->twoFactorToken()->changeTransportMethod(
                new ChangeTransportMethodMessage(token: self::UNKNOWN_TOKEN, method: ''),
            ),
            'NOT_FOUND',
        );
    }
}

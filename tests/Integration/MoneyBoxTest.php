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
use Polkurier\Webservice\Dto\Request\MoneyBox\CancelMoneyBoxPayoutMessage;
use Polkurier\Webservice\Dto\Request\MoneyBox\CreateMoneyBoxPayoutMessage;
use Polkurier\Webservice\Dto\Request\MoneyBox\GetMoneyBoxPayoutsMessage;
use Polkurier\Webservice\Enum\MoneyBox\MoneyBoxPayoutTypeEnum;

#[Group('integration')]
#[CoversNothing]
final class MoneyBoxTest extends IntegrationTestCase
{
    public function testTheConfigReads(): void
    {
        $this->assertReads(fn() => $this->sdk->moneyBox()->getMoneyBoxConfig());
    }

    public function testThePayoutFeeIsQuoted(): void
    {
        self::assertGreaterThanOrEqual(0.0, $this->sdk->moneyBox()->calculatePayoutFee()->fee);
    }

    public function testPayoutsRead(): void
    {
        $this->assertReads(
            fn() => $this->sdk->moneyBox()->getPayouts(new GetMoneyBoxPayoutsMessage(pageSize: 100, page: 1)),
        );
    }

    /**
     * An account the payout may not go to is refused before the balance is looked at.
     */
    public function testAPayoutToAnAccountNotOnFileIsRefused(): void
    {
        self::assertApiError(
            fn() => self::client(validatePayloads: false)->moneyBox()->createPayout(new CreateMoneyBoxPayoutMessage(
                payoutType: MoneyBoxPayoutTypeEnum::Account,
                bankAccountNumber: '34102010260000000000000001',
            )),
            'FORBIDDEN',
        );
    }

    public function testCancellingAnUnknownPayoutIsNotFound(): void
    {
        self::assertApiError(
            fn() => $this->sdk->moneyBox()->cancelPayout(
                new CancelMoneyBoxPayoutMessage(payoutNumber: 'WP/2026/999999'),
            ),
            'NOT_FOUND',
        );
    }

    /**
     * To the account the money box is configured to pay out to, so that the payout is one the
     * account is allowed to ask for. An account with nothing to pay out has no number configured.
     */
    public function testAPayoutIsCreated(): string
    {
        self::requireSandbox();

        $configured = $this->sdk->moneyBox()->getMoneyBoxConfig()->bankAccountNumber;
        if ($configured === '') {
            self::markTestSkipped('The money box has no bank account configured to pay out to.');
        }

        $payout = $this->sdk->moneyBox()->createPayout(new CreateMoneyBoxPayoutMessage(
            payoutType: MoneyBoxPayoutTypeEnum::Account,
            bankAccountNumber: $configured,
        ));

        self::assertNotSame('', $payout->number);

        return $payout->number;
    }

    #[Depends('testAPayoutIsCreated')]
    public function testThePayoutIsCancelled(string $payoutNumber): void
    {
        $cancelled = $this->sdk->moneyBox()->cancelPayout(
            new CancelMoneyBoxPayoutMessage(payoutNumber: $payoutNumber),
        );

        self::assertSame($payoutNumber, $cancelled->number);
        self::assertFalse($cancelled->cancellable);
    }
}

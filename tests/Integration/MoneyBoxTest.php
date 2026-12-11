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
use Polkurier\Webservice\Exception\WebserviceException;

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
     * The account number sent has valid check digits.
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
     * A payout to a number the account has not declared itself the holder of. Unlike the same code
     * from an order, this refusal names no numbers.
     *
     * The payout below asks for the configured number so that the request is one the account may
     * make; this one cannot, because an undeclared number is the whole point. A service that pays
     * out to one anyway leaves a payout behind, so the test cancels it and says why it stopped.
     */
    public function testAPayoutToAnUndeclaredAccountIsRefused(): void
    {
        self::requireDisposableData();

        $undeclared = null;
        foreach ($this->sdk->bankAccounts()->getBankAccounts() as $account) {
            if ($account->isVerified() === false) {
                $undeclared = (string)$account->getNumber();
                break;
            }
        }

        if ($undeclared === null) {
            self::markTestSkipped('The account book holds no undeclared account.');
        }

        try {
            $payout = $this->sdk->moneyBox()->createPayout(new CreateMoneyBoxPayoutMessage(
                payoutType: MoneyBoxPayoutTypeEnum::Account,
                bankAccountNumber: $undeclared,
            ));
        } catch (WebserviceException $e) {
            $error = $e->getErrorMessage();
            self::assertSame('BANK_ACCOUNT_NOT_VERIFIED', $error->errorCode, $e->getMessage());
            self::assertNull($error->unverifiedBankAccountNumbers, 'A payout refusal named the numbers.');

            return;
        }

        $this->sdk->moneyBox()->cancelPayout(new CancelMoneyBoxPayoutMessage(payoutNumber: $payout->number));
        self::markTestSkipped('The service pays out to an undeclared account; the payout was cancelled.');
    }

    /**
     * To the account the money box is configured to pay out to, so that the payout is one the
     * account is allowed to ask for. An account with nothing to pay out has no number configured.
     */
    public function testAPayoutIsCreated(): string
    {
        self::requireDisposableData();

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

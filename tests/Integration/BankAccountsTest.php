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
use Polkurier\Webservice\Dto\Request\BankAccount\DeleteBankAccountMessage;
use Polkurier\Webservice\Dto\Request\BankAccount\SaveBankAccountMessage;
use Polkurier\Webservice\Entity\BankAccount;

/**
 * One account registered, found in the list and removed again. Without a confirmed two-factor
 * token the API answers TWO_FACTOR_CODE_REQUIRED, which is asserted before the chain skips;
 * POLKURIER_API_TWO_FACTOR_TOKEN is sent as that token when it holds one. A number whose checksum
 * is wrong is refused by the API, which that test reaches by turning the SDK's own check off.
 */
#[Group('integration')]
#[CoversNothing]
final class BankAccountsTest extends IntegrationTestCase
{
    private const string NAME = 'SDK test account';

    /**
     * A Polish IBAN whose checksum is correct, so the SDK's own check passes it to the API.
     */
    private const string NUMBER = 'PL34109010140000071219812875';

    public function testTheAccountsRead(): void
    {
        $this->assertReads(fn() => $this->sdk->bankAccounts()->getBankAccounts());
    }

    public function testAnInvalidNumberIsRefused(): void
    {
        self::assertApiError(
            fn() => self::client(validatePayloads: false)->bankAccounts()->saveBankAccount(
                new SaveBankAccountMessage(bankAccount: new BankAccount(
                    name: self::NAME,
                    number: 'PL61 1090 1014 0000 0712 1981 2875',
                )),
            ),
            'PARAMETER_INVALID',
        );
    }

    public function testDeletingAnUnknownAccountSucceeds(): void
    {
        self::assertTrue($this->sdk->bankAccounts()->deleteBankAccount(new DeleteBankAccountMessage(id: 'zzzzzz')));
    }

    public function testAnAccountIsRegistered(): string
    {
        self::requireDisposableData();

        $token = (string)(\getenv('POLKURIER_API_TWO_FACTOR_TOKEN') ?: '');

        $account = self::completeOrAssertRefusal(
            fn() => $this->sdk->bankAccounts()->saveBankAccount(new SaveBankAccountMessage(
                bankAccount: new BankAccount(name: self::NAME, number: self::NUMBER),
                twoFactorToken: $token ?: null,
            )),
            ['TWO_FACTOR_CODE_REQUIRED', 'BANK_ACCOUNT_OWNERSHIP_STATEMENT_REQUIRED'],
            'Registering needs POLKURIER_API_TWO_FACTOR_TOKEN set to a confirmed token, and a holder '
            . 'declaration where the service requires one.',
        );

        self::assertNotNull($account->getId());
        self::assertSame(self::NUMBER, \str_replace(' ', '', (string)$account->getNumber()));

        return (string)$account->getId();
    }

    #[Depends('testAnAccountIsRegistered')]
    public function testTheAccountIsInTheList(string $id): void
    {
        $ids = \array_map(
            static fn(BankAccount $account): ?string => $account->getId(),
            $this->sdk->bankAccounts()->getBankAccounts(),
        );

        self::assertContains($id, $ids);
    }

    #[Depends('testAnAccountIsRegistered')]
    public function testTheAccountIsRemoved(string $id): void
    {
        self::assertTrue($this->sdk->bankAccounts()->deleteBankAccount(new DeleteBankAccountMessage(id: $id)));
    }
}

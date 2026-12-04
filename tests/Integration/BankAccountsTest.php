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
 * One account registered, found in the list and removed again. A number whose checksum is wrong is
 * refused by the API, which the refusal test reaches by turning the SDK's own check off.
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
                    name: 'SDK test account',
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
        self::requireSandbox();

        $account = $this->sdk->bankAccounts()->saveBankAccount(new SaveBankAccountMessage(
            bankAccount: new BankAccount(name: self::NAME, number: self::NUMBER),
        ));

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

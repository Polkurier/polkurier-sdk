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
use Polkurier\Webservice\Dto\Request\TwoFactorToken\RegisterMessage;
use Polkurier\Webservice\Entity\BankAccount;
use Polkurier\Webservice\Enum\TwoFactorToken\TwoFactorNamespaceEnum;

/**
 * One account registered, found in the list and removed again. Registering needs a two-factor code,
 * and where the service requires a declared holder it needs the declaration as well, so the chain
 * asserts whichever refusal it meets before skipping. POLKURIER_API_TWO_FACTOR_CODE carries a code
 * valid at the moment of the run. A number whose checksum is wrong is refused by the API, which
 * that test reaches by turning the SDK's own check off.
 *
 * No test here sends an `access_pin`, and saving and deleting both weigh the bank-account PIN lock
 * before anything else. On an account that has editing behind its security PIN every one of them
 * is answered FORBIDDEN and fails rather than skipping.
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

    /**
     * A second correct Polish IBAN, for the save that carries no declaration.
     */
    private const string UNDECLARED_NUMBER = 'PL27114020040000300201355387';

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

        $code = self::twoFactorCode();
        $token = null;
        if ($code !== '') {
            self::requireCodeSending();
            $token = $this->sdk->twoFactorToken()->register(
                new RegisterMessage(namespace: TwoFactorNamespaceEnum::ChangeBankAccountNumber),
            )->id;
        }

        $account = self::completeOrAssertRefusal(
            fn() => $this->sdk->bankAccounts()->saveBankAccount(new SaveBankAccountMessage(
                bankAccount: new BankAccount(name: self::NAME, number: self::NUMBER),
                twoFactorToken: $token,
                twoFactorCode: $code ?: null,
                ownershipStatementAccepted: true,
            )),
            ['TWO_FACTOR_CODE_REQUIRED', 'TWO_FACTOR_INVALID_CODE'],
            'Set POLKURIER_API_TWO_FACTOR_CODE to a code valid at the moment of the run.',
        );

        self::assertNotNull($account->getId());
        self::assertSame(
            \preg_replace('/\D/', '', self::NUMBER),
            \preg_replace('/\D/', '', (string)$account->getNumber()),
            'The API returns a Polish number without its country code.',
        );

        if ($account->isVerified() !== null) {
            self::assertTrue($account->isVerified(), 'The declaration left the account unverified.');
        }

        return (string)$account->getId();
    }

    /**
     * Both states in one book, so a run proves the SDK reads each of them rather than defaulting.
     */
    public function testTheBookSaysWhereEachAccountStands(): void
    {
        $states = \array_map(
            static fn(BankAccount $account): ?bool => $account->isVerified(),
            $this->sdk->bankAccounts()->getBankAccounts(),
        );

        if (!\in_array(true, $states, true) || !\in_array(false, $states, true)) {
            self::markTestSkipped('The book holds no declared and undeclared account to tell apart.');
        }

        self::assertNotContains(null, $states, 'An account carried no verification state.');
    }

    /**
     * A number the account has not declared itself the holder of, saved with no declaration.
     *
     * The code goes with it, so the missing declaration is the only confirmation left to refuse
     * over and the test can name that refusal exactly. That ordering is what the API promises:
     * the declaration is weighed before the code, which is why a refused save does not spend it.
     * Without a code the save cannot get that far, so the test says so instead of accepting
     * whichever refusal arrives.
     */
    public function testRegisteringWithoutTheDeclarationIsRefused(): void
    {
        self::requireDisposableData();

        $code = self::twoFactorCode();
        if ($code === '') {
            self::markTestSkipped('Set POLKURIER_API_TWO_FACTOR_CODE to reach the declaration refusal.');
        }
        self::requireCodeSending();

        $token = $this->sdk->twoFactorToken()->register(
            new RegisterMessage(namespace: TwoFactorNamespaceEnum::ChangeBankAccountNumber),
        )->id;

        $account = self::completeOrAssertRefusal(
            fn() => $this->sdk->bankAccounts()->saveBankAccount(new SaveBankAccountMessage(
                bankAccount: new BankAccount(name: self::NAME, number: self::UNDECLARED_NUMBER),
                twoFactorToken: $token,
                twoFactorCode: $code,
            )),
            ['BANK_ACCOUNT_OWNERSHIP_STATEMENT_REQUIRED'],
            'The declaration was required, so no account was saved to read back.',
        );

        try {
            self::assertNotTrue($account->isVerified(), 'An account saved with no declaration is verified.');
        } finally {
            $this->sdk->bankAccounts()->deleteBankAccount(
                new DeleteBankAccountMessage(id: (string)$account->getId()),
            );
        }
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

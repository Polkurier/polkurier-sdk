<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Test\Unit\Message;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Polkurier\Webservice\Dto\Request\BankAccount\SaveBankAccountMessage;
use Polkurier\Webservice\Dto\Response\ErrorMessage;
use Polkurier\Webservice\Dto\Response\System\SystemInfoMessage;
use Polkurier\Webservice\Entity\BankAccount;
use Polkurier\Webservice\Serializer\SerializerProvider;
use Polkurier\Webservice\Test\Support\Responses;

/**
 * What a declared account holder adds to the wire, in both directions.
 *
 * Three fields decide it: `verified` on an account the API returns, `ownership_statement_accepted`
 * on a save, and `unverified_bank_accounts` beside an order's refusal. Each is optional, and each
 * means something different missing than it does false or empty, so absence is asserted as its own
 * case.
 */
#[CoversNothing]
final class BankAccountVerificationTest extends TestCase
{
    public function testAnAccountReadsItsVerifiedFlag(): void
    {
        $accounts = self::readAccounts([
            ['id' => 'ZQB', 'number' => '34102010260000000000000001', 'name' => 'A', 'default' => true,
             'verified' => true],
            ['id' => 'ZQC', 'number' => '61109010140000071219812874', 'name' => 'B', 'default' => false,
             'verified' => false],
        ]);

        self::assertTrue($accounts[0]->isVerified());
        self::assertFalse($accounts[1]->isVerified());
    }

    public function testAnAccountWithoutTheFieldIsNeitherVerifiedNorUnverified(): void
    {
        $accounts = self::readAccounts([
            ['id' => 'ZQB', 'number' => '34102010260000000000000001', 'name' => 'A', 'default' => true],
        ]);

        self::assertNull($accounts[0]->isVerified());
    }

    public function testTheVerifiedFlagIsNeverSent(): void
    {
        $payload = self::payloadOf(new SaveBankAccountMessage(
            bankAccount: new BankAccount(
                name: 'A',
                number: '34102010260000000000000001',
                id: 'ZQB',
                verified: true,
            ),
        ));

        self::assertArrayNotHasKey(BankAccount::FIELD_VERIFIED, $payload);
    }

    public function testAStatementIsSentOnlyWhenTheCallerSetsOne(): void
    {
        self::assertArrayNotHasKey(
            SaveBankAccountMessage::FIELD_OWNERSHIP_STATEMENT_ACCEPTED,
            self::payloadOf(self::save(null)),
        );
        self::assertTrue(
            self::payloadOf(self::save(true))[SaveBankAccountMessage::FIELD_OWNERSHIP_STATEMENT_ACCEPTED],
        );
        self::assertFalse(
            self::payloadOf(self::save(false))[SaveBankAccountMessage::FIELD_OWNERSHIP_STATEMENT_ACCEPTED],
        );
    }

    public function testARefusedOrderNamesTheAccountsItRefusedOver(): void
    {
        $error = self::readError(
            '{"status":"error","status_code":35,"error_code":"BANK_ACCOUNT_NOT_VERIFIED",'
            . '"response":"…","unverified_bank_accounts":["61109010140000071219812874"]}',
        );

        self::assertSame(['61109010140000071219812874'], $error->unverifiedBankAccountNumbers);
    }

    public function testAnErrorWithoutTheListCarriesNone(): void
    {
        $error = self::readError(
            '{"status":"error","status_code":36,"error_code":"BANK_ACCOUNT_REQUIRED","response":"…"}',
        );

        self::assertNull($error->unverifiedBankAccountNumbers);
    }

    public function testSystemInfoReadsTheStatementAndItsVersion(): void
    {
        $info = self::readSystemInfo([
            'bank_accounts' => ['ownership_statement' => 'Oświadczam…', 'ownership_statement_version' => 3],
        ]);

        self::assertNotNull($info->ownershipStatement);
        self::assertSame('Oświadczam…', $info->ownershipStatement->text);
        self::assertSame(3, $info->ownershipStatement->version);
    }

    public function testSystemInfoWithoutTheRulesCarriesNone(): void
    {
        self::assertNull(self::readSystemInfo(['verification_transfer_amount_pln' => 2])->ownershipStatement);
    }

    /**
     * @param string $body
     *
     * @return ErrorMessage
     */
    private static function readError(string $body): ErrorMessage
    {
        $error = Responses::readBody(ErrorMessage::class, $body)->getEnvelope();
        self::assertInstanceOf(ErrorMessage::class, $error);

        return $error;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return SystemInfoMessage
     */
    private static function readSystemInfo(array $payload): SystemInfoMessage
    {
        $info = Responses::read(SystemInfoMessage::class, $payload);
        self::assertInstanceOf(SystemInfoMessage::class, $info);

        return $info;
    }

    /**
     * @param list<array<string, mixed>> $payload
     *
     * @return BankAccount[]
     */
    private static function readAccounts(array $payload): array
    {
        $accounts = Responses::read(BankAccount::class . '[]', $payload);
        self::assertIsArray($accounts);
        self::assertContainsOnlyInstancesOf(BankAccount::class, $accounts);

        return \array_values($accounts);
    }

    /**
     * @param bool|null $accepted
     *
     * @return SaveBankAccountMessage
     */
    private static function save(?bool $accepted): SaveBankAccountMessage
    {
        return new SaveBankAccountMessage(
            bankAccount: new BankAccount(name: 'A', number: '34102010260000000000000001', id: 'ZQB'),
            ownershipStatementAccepted: $accepted,
        );
    }

    /**
     * @param object $message
     *
     * @return array<string, mixed>
     *
     * @throws \JsonException
     */
    private static function payloadOf(object $message): array
    {
        $payload = \json_decode(
            new SerializerProvider()->getSerializer()->serialize($message, 'json'),
            true,
            flags: \JSON_THROW_ON_ERROR,
        );

        self::assertIsArray($payload);

        return $payload;
    }
}

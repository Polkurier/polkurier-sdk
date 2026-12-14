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
use Polkurier\Webservice\Dto\Request\Account\AcceptRegulationsMessage;
use Polkurier\Webservice\Dto\Request\Account\MarkRegulationsNotificationShownMessage;
use Polkurier\Webservice\Dto\Request\Account\ChangeDefaultCourierMessage;
use Polkurier\Webservice\Dto\Request\Account\ChangeDefaultSenderPointMessage;
use Polkurier\Webservice\Dto\Request\Account\ChangePasswordMessage;
use Polkurier\Webservice\Dto\Request\Account\ChangePinMessage;
use Polkurier\Webservice\Dto\Request\Account\DeletePhoneNumberMessage;
use Polkurier\Webservice\Dto\Request\Account\SaveAccountSettingsMessage;
use Polkurier\Webservice\Dto\Request\Account\SavePayerAddressMessage;
use Polkurier\Webservice\Dto\Request\Account\SavePhoneNumberMessage;
use Polkurier\Webservice\Dto\Request\Account\ValidatePinMessage;
use Polkurier\Webservice\Entity\PhoneNumber;
use Polkurier\Webservice\Enum\Account\PayerAddressTypeEnum;
use Polkurier\Webservice\Enum\Account\PayerUserTypeEnum;
use Polkurier\Webservice\Exception\WebserviceException;

#[Group('integration')]
#[CoversNothing]
final class AccountTest extends IntegrationTestCase
{
    /**
     * Four digits with no run of three consecutive or identical ones, as
     * {@see ChangePinMessage} requires.
     */
    private const string PIN = '4729';

    /**
     * A NIP whose check digit holds. The API verifies it and the SDK does not, so a value that
     * does not add up decides the answer before the thing a test is about does.
     */
    private const string NIP = '7791234501';

    /**
     * A REGON whose check digit holds, for the reason {@see self::NIP} gives.
     */
    private const string REGON = '630000009';

    /**
     * Appended to the given password for the half of the change that is put back.
     */
    private const string PASSWORD_SUFFIX = '.sdk';

    /**
     * Says where the account was left when the change could not be put back, without printing
     * either password.
     */
    private const string NOT_PUT_BACK = 'The account password is now POLKURIER_API_PASSWORD with '
        . self::PASSWORD_SUFFIX . ' appended: ';

    public function testTheProfileReads(): void
    {
        self::assertSame(self::login(), (string)$this->sdk->account()->getAccountInfo()->id);
    }

    public function testTheCurrentTermsAreReadAndAccepted(): void
    {
        $terms = $this->sdk->account()->getRegulations();
        self::assertNotSame('', $terms->id);

        self::requireDisposableData();
        self::assertTrue($this->sdk->account()->acceptRegulations(
            new AcceptRegulationsMessage(regulationsId: $terms->id),
        ));
    }

    public function testTheNoticeAboutTheCurrentTermsIsMarkedAsShown(): void
    {
        $terms = $this->sdk->account()->getRegulations();
        self::assertNotSame('', $terms->id);

        self::requireDisposableData();
        self::assertTrue($this->sdk->account()->markRegulationsNotificationShown(
            new MarkRegulationsNotificationShownMessage(regulationsId: $terms->id),
        ));
        self::assertFalse($this->sdk->account()->getAccountInfo()->newRegulations);
    }

    public function testAWrongPinIsReported(): void
    {
        self::assertFalse($this->sdk->account()->validateUserPin(new ValidatePinMessage(pin: '0000'))->valid);
    }

    public function testThePhoneNumbersRead(): void
    {
        $this->assertReads(fn() => $this->sdk->account()->getPhoneNumbers());
    }

    public function testANumberIsAdded(): PhoneNumber
    {
        self::requireDisposableData();

        $number = $this->sdk->account()->savePhoneNumber(
            new SavePhoneNumberMessage(phoneNumber: new PhoneNumber(number: '500600700', name: 'SDK test')),
        );

        self::assertSame('500600700', $number->getNumber());

        return $number;
    }

    #[Depends('testANumberIsAdded')]
    public function testTheNumberIsRemoved(PhoneNumber $number): void
    {
        self::assertTrue($this->sdk->account()->deletePhoneNumber(
            new DeletePhoneNumberMessage(id: $number->getId(), number: $number->getNumber()),
        ));
    }

    public function testTheDefaultsAreChanged(): void
    {
        self::requireDisposableData();
        $account = $this->sdk->account();

        $settings = $account->saveAccountSettings(new SaveAccountSettingsMessage(
            defaultCourier: 'DPD',
            defaultSenderPoint: ['INPOST_PACZKOMAT' => 'POZ01A'],
        ));

        self::assertSame('DPD', $settings->defaultCourier);
        self::assertTrue($account->changeDefaultCourier(new ChangeDefaultCourierMessage(courier: 'INPOST_PACZKOMAT')));
        self::assertTrue($account->changeDefaultSenderPoint(
            new ChangeDefaultSenderPointMessage(courier: 'INPOST_PACZKOMAT', point: 'POZ01A'),
        ));
    }

    /**
     * The current password is checked before the new one, so the new one here is one the API
     * would otherwise refuse as too short.
     */
    public function testAPasswordChangeWithTheWrongCurrentPasswordIsRefused(): void
    {
        self::assertApiError(
            fn() => self::client(validatePayloads: false)->account()->changePassword(
                new ChangePasswordMessage(password: 'abc', previousPassword: 'wrong-password'),
            ),
            'FORBIDDEN',
        );
    }

    /**
     * The code is not asserted: the sandbox account is answered FORBIDDEN for a valid PIN, which
     * {@see self::testThePhonePinIsSetAndReadsBack()} skips on, and what it answers for a value
     * this short has not been seen. What is checked is that the call is refused and the refusal
     * names a code.
     */
    public function testATooShortPinIsRefused(): void
    {
        self::assertApiError(
            fn() => self::client(validatePayloads: false)->account()->changePhonePin(new ChangePinMessage(pin: '12')),
        );
    }

    /**
     * Without `userType` the API cannot tell a company from a private person, so it refuses the
     * address whatever else it carries.
     */
    public function testABillingAddressWithoutItsLegalFormIsRefused(): void
    {
        self::assertApiError(
            fn() => self::client(validatePayloads: false)->account()->savePayerAddress(new SavePayerAddressMessage(
                addressType: PayerAddressTypeEnum::Payer,
                name: 'Acme sp. z o.o.',
                street: 'Długa',
                buildingNumber: '12',
                postCode: '61-001',
                city: 'Poznań',
                country: 'PL',
                nipPrefix: 'PL',
                nip: self::NIP,
                regon: self::REGON,
            )),
            'PARAMETER_INVALID',
        );
    }

    public function testTheBillingAddressIsSaved(): void
    {
        self::requireDisposableData();

        self::assertTrue($this->sdk->account()->savePayerAddress(new SavePayerAddressMessage(
            addressType: PayerAddressTypeEnum::Payer,
            userType: PayerUserTypeEnum::Company,
            name: 'Acme sp. z o.o.',
            street: 'Długa',
            buildingNumber: '12',
            postCode: '61-001',
            city: 'Poznań',
            country: 'PL',
            nipPrefix: 'PL',
            nip: self::NIP,
            regon: self::REGON,
        )));
    }

    /**
     * The PIN is read back through `validateUserPin()`, which is the only way to see what was
     * stored. It is not 0000, which {@see self::testAWrongPinIsReported()} expects to be wrong.
     *
     * Setting one is a permission the account may not have, and the sandbox account does not: the
     * FORBIDDEN it answers is asserted, and the read-back skipped.
     */
    public function testThePhonePinIsSetAndReadsBack(): void
    {
        self::requireDisposableData();
        $account = $this->sdk->account();

        self::assertTrue(self::completeOrAssertRefusal(
            fn() => $account->changePhonePin(new ChangePinMessage(pin: self::PIN)),
            ['FORBIDDEN'],
            'This account may not set a phone PIN.',
        ));
        self::assertTrue($account->validateUserPin(new ValidatePinMessage(pin: self::PIN))->valid);
    }

    /**
     * The suite authenticates with a token and so doesn't know the password, which a change needs.
     * Set POLKURIER_API_PASSWORD to the sandbox account's password to run this.
     *
     * The password is changed to that value with {@see self::PASSWORD_SUFFIX} appended and then
     * changed back. A failure between the two leaves the account on the appended value, which the
     * failure message says without printing either.
     */
    public function testThePasswordIsChangedAndPutBack(): void
    {
        self::requireDisposableData();
        $password = (string)(\getenv('POLKURIER_API_PASSWORD') ?: '');
        if ($password === '') {
            self::markTestSkipped('Set POLKURIER_API_PASSWORD to the sandbox account password to run this.');
        }
        $account = $this->sdk->account();

        self::assertTrue($account->changePassword(new ChangePasswordMessage(
            password: $password . self::PASSWORD_SUFFIX,
            previousPassword: $password,
        )), 'The password is unchanged.');

        try {
            $restored = $account->changePassword(new ChangePasswordMessage(
                password: $password,
                previousPassword: $password . self::PASSWORD_SUFFIX,
            ));
        } catch (WebserviceException $e) {
            self::fail(self::NOT_PUT_BACK . $e->getMessage());
        }

        self::assertTrue($restored, self::NOT_PUT_BACK . 'the API did not confirm the change.');
    }
}

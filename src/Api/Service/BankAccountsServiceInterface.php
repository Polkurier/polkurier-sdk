<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Api\Service;

use Polkurier\Webservice\Dto\Request\BankAccount\DeleteBankAccountMessage;
use Polkurier\Webservice\Dto\Request\BankAccount\SaveBankAccountMessage;
use Polkurier\Webservice\Entity\BankAccount;
use Polkurier\Webservice\Exception\AuthorizationException;
use Polkurier\Webservice\Exception\ConnectionException;
use Polkurier\Webservice\Exception\InvalidArgumentException;
use Polkurier\Webservice\Exception\MalformedResponseException;
use Polkurier\Webservice\Exception\TransientException;
use Polkurier\Webservice\Exception\ValidationException;
use Polkurier\Webservice\Exception\WebserviceException;

/**
 * The account's registered bank accounts.
 *
 * A money box payout to a bank account must name one registered here. An order's cash on delivery
 * takes its account number inline, registered or not.
 *
 * Errors come back with HTTP 200 and `status: "error"`, so check the envelope, not the HTTP status.
 * `status_code` and `error_code` are both optional: an error may have both, one or neither:
 * ```json
 * {"status": "error", "status_code": 15, "error_code": "PARAMS_IS_EMPTY",
 *  "response": "Brak wymaganego parametru lub jest pusty: [couriers]"}
 * ```
 * ```json
 * {"status": "error", "response": "Parametr [orderno] ma niepoprawny format"}
 * ```
 * The SDK throws these as exceptions. Each method lists the ones it can throw.
 *
 * @api
 */
interface BankAccountsServiceInterface
{
    /**
     * Lists the registered bank accounts.
     *
     * Reading is not behind the PIN lock. Numbers are digits only.
     *
     * The list holds the calling account's own accounts, and `verified` reports only what that
     * account declared itself. A subaccount sees neither its parent's accounts nor the parent's
     * declarations.
     *
     * Endpoint: `get_bank_accounts`
     *
     * Request:
     * ```json
     * {
     *     "apimethod": "get_bank_accounts",
     *     "authorization": {"login": "12345", "token": "…"}
     * }
     * ```
     *
     * Response:
     * ```json
     * {
     *     "status": "success",
     *     "response": [
     *         {
     *             "id": "ZQB",
     *             "number": "34102010260000000000000001",
     *             "name": "",
     *             "default": false,
     *             "verified": true
     *         }
     *     ]
     * }
     * ```
     *
     * @return BankAccount[]
     * @throws AuthorizationException
     * @throws ConnectionException
     * @throws InvalidArgumentException
     * @throws MalformedResponseException
     * @throws TransientException
     * @throws ValidationException
     * @throws WebserviceException
     */
    public function getBankAccounts(): array;

    /**
     * Registers a bank account, or updates the one the message's id names.
     *
     * Two confirmations, decided independently of each other, so a save can need both:
     *
     * - The PIN, while bank account editing is PIN-locked. `get_account_info` reports the lock
     *   state under `pin_locks.BANK_ACCOUNTS_EDIT`. The PIN unlocks editing and nothing else.
     * - A confirmed two-factor token registered under the CHANGE_BANK_ACCOUNT_NUMBER namespace,
     *   for registering an account, changing its number, changing the default flag, or declaring
     *   the account holder for a number this account has not verified yet. This call uses up the
     *   token.
     *
     * Renaming alone needs no token.
     *
     * Where the API enforces verification, registering an account or changing its number also
     * needs the account-holder declaration. Without it the call is refused with
     * BANK_ACCOUNT_OWNERSHIP_STATEMENT_REQUIRED before the two-factor code is checked, so the code
     * survives a refusal and the same one works on the retry that carries the declaration.
     *
     * The returned account's `verified` is read fresh on every save, so a rename of an already
     * verified number comes back verified.
     *
     * The number must be a Polish account number, and not one of ZUS or a tax office. The SDK checks
     * its check digits before sending.
     *
     * An id that names none of the account's bank accounts gets an empty response, which the SDK
     * throws as {@see \Polkurier\Webservice\Exception\MalformedResponseException}. Here that
     * exception means the id, not a reply the SDK could not read: a bad number is answered
     * PARAMETER_INVALID, a missing confirmation TWO_FACTOR_CODE_REQUIRED and a missing declaration
     * BANK_ACCOUNT_OWNERSHIP_STATEMENT_REQUIRED, so none of them reaches here. A foreign id is
     * refused the same way a missing one is, and after the same confirmations.
     *
     * Endpoint: `save_bank_account`
     *
     * Request (omit `id` to create, and send whichever confirmation applies):
     * ```json
     * {
     *     "apimethod": "save_bank_account",
     *     "authorization": {"login": "12345", "token": "…"},
     *     "data": {
     *         "id": "ZQB",
     *         "number": "58 1020 3958 0000 9202 0222 8609",
     *         "name": "Konto firmowe",
     *         "default": true,
     *         "access_pin": "1234",
     *         "two_factor_token": "…",
     *         "two_factor_code": "123456",
     *         "ownership_statement_accepted": true
     *     }
     * }
     * ```
     *
     * Response:
     * ```json
     * {
     *     "status": "success",
     *     "response": {"id": "ZQB", "number": "58102039580000920202228609",
     *                  "name": "Konto firmowe", "default": true, "verified": true}
     * }
     * ```
     *
     * Common errors:
     * ```json
     * {"status": "error", "status_code": 24, "error_code": "PARAMETER_INVALID",
     *  "response": "Numer konta jest niepoprawny [number]"}
     * ```
     * ```json
     * {"status": "error", "status_code": 24, "error_code": "PARAMETER_INVALID",
     *  "response": "To rachunek ZUS albo urzędu skarbowego. Podaj numer własnego konta bankowego. [number]"}
     * ```
     * ```json
     * {"status": "error", "status_code": 403, "error_code": "FORBIDDEN",
     *  "response": "Edycja zablokowana jest kodem PIN. Nie podano kodu PIN lub jest on błędny [access_pin]"}
     * ```
     * Thrown when the PIN lock is on and the PIN is missing or wrong.
     * ```json
     * {"status": "error", "status_code": 32, "error_code": "PIN_ATTEMPTS_EXCEEDED",
     *  "response": "Zbyt wiele błędnych prób podania PIN-u. Spróbuj ponownie później lub skontaktuj się z Biurem Obsługi Klienta."}
     * ```
     * Thrown after a few wrong PINs, counted together with validate_user_pin and the customer
     * panel, even for the right PIN. Checking is blocked for a while; don't retry.
     * ```json
     * {"status": "error", "status_code": 33, "error_code": "PIN_VERIFICATION_BUSY",
     *  "response": "Trwa weryfikacja PIN-u. Spróbuj ponownie za chwilę."}
     * ```
     * Thrown while another check of the same account's PIN runs. Retry at once: it wasn't counted.
     * ```json
     * {"status": "error", "status_code": 506001, "error_code": "TWO_FACTOR_CODE_REQUIRED",
     *  "response": "Wymagany kod weryfikacyjny"}
     * ```
     * ```json
     * {"status": "error", "status_code": 34,
     *  "error_code": "BANK_ACCOUNT_OWNERSHIP_STATEMENT_REQUIRED",
     *  "response": "Wymagane oświadczenie o posiadaczu rachunku [ownership_statement_accepted]"}
     * ```
     * Thrown where verification is enforced, for a new account or a changed number saved without
     * the declaration. Checked before the two-factor code, which therefore survives.
     * ```json
     * {"status": "error", "status_code": 506005, "error_code": "TWO_FACTOR_INVALID_CODE",
     *  "response": "Błędny kod weryfikacyjny lub kod utracił ważność"}
     * ```
     * Wrong or expired code, or a token registered for another operation.
     *
     * @param SaveBankAccountMessage $saveMessage
     *
     * @return BankAccount as stored
     * @throws AuthorizationException
     * @throws ConnectionException
     * @throws InvalidArgumentException
     * @throws MalformedResponseException
     * @throws TransientException
     * @throws ValidationException
     * @throws WebserviceException
     */
    public function saveBankAccount(SaveBankAccountMessage $saveMessage): BankAccount;

    /**
     * Removes a bank account.
     *
     * The same PIN lock as for saving applies: while it is on, send the PIN. Deleting does not need
     * two-factor confirmation.
     *
     * Deleting an id that does not exist also succeeds, and so does deleting one that belongs to
     * another account. Only an account's own, existing bank account is weighed against the four
     * refusals below.
     *
     * Endpoint: `delete_bank_account`
     *
     * Request:
     * ```json
     * {
     *     "apimethod": "delete_bank_account",
     *     "authorization": {"login": "12345", "token": "…"},
     *     "data": {"id": "ZQB", "access_pin": "1234"}
     * }
     * ```
     *
     * Response, both for a real deletion and for an unknown id:
     * ```json
     * {"status": "success", "response": []}
     * ```
     *
     * Common errors:
     * ```json
     * {"status": "error", "status_code": 403, "error_code": "FORBIDDEN",
     *  "response": "Edycja zablokowana jest kodem PIN. Nie podano kodu PIN lub jest on błędny [access_pin]"}
     * ```
     * ```json
     * {"status": "error", "status_code": 32, "error_code": "PIN_ATTEMPTS_EXCEEDED",
     *  "response": "Zbyt wiele błędnych prób podania PIN-u. Spróbuj ponownie później lub skontaktuj się z Biurem Obsługi Klienta."}
     * ```
     * Thrown after a few wrong PINs, counted together with validate_user_pin and the customer
     * panel, even for the right PIN. Checking is blocked for a while; don't retry.
     * ```json
     * {"status": "error", "status_code": 33, "error_code": "PIN_VERIFICATION_BUSY",
     *  "response": "Trwa weryfikacja PIN-u. Spróbuj ponownie za chwilę."}
     * ```
     * Thrown while another check of the same account's PIN runs. Retry at once: it wasn't counted.
     * ```json
     * {"status": "error", "status_code": 39, "error_code": "BANK_ACCOUNT_DEFAULT_MONEY_BOX_PAYOUT",
     *  "response": "Nie można usunąć rachunku ustawionego jako domyślny do wypłat z salda pobrań (skarbonki). Zmień rachunek w ustawieniach salda pobrań."}
     * ```
     * ```json
     * {"status": "error", "status_code": 37, "error_code": "BANK_ACCOUNT_IN_USE",
     *  "response": "Nie można usunąć rachunku — jest użyty w zamówieniu z pobraniem, które jest w realizacji lub czeka na wypłatę pobrania."}
     * ```
     * ```json
     * {"status": "error", "status_code": 38, "error_code": "BANK_ACCOUNT_PENDING_PAYOUT",
     *  "response": "Nie można usunąć rachunku — zlecono na niego wypłatę z salda pobrań (skarbonki), która nie została jeszcze zrealizowana."}
     * ```
     * ```json
     * {"status": "error", "status_code": 40, "error_code": "BANK_ACCOUNT_LAST_WITH_MONEY_BOX_FUNDS",
     *  "response": "Nie można usunąć ostatniego rachunku, gdy na saldzie pobrań (w skarbonce) są środki. Dodaj inny rachunek albo wypłać środki."}
     * ```
     * The four are weighed in the order above and the first match answers, so an account that is
     * both the money box default and in use is refused as the default.
     *
     * @param DeleteBankAccountMessage $deleteMessage
     *
     * @return bool true on success
     * @throws AuthorizationException
     * @throws ConnectionException
     * @throws InvalidArgumentException
     * @throws MalformedResponseException
     * @throws TransientException
     * @throws ValidationException
     * @throws WebserviceException
     */
    public function deleteBankAccount(DeleteBankAccountMessage $deleteMessage): bool;
}

<?php
/**
 * Copyright (c) 2026 Polkurier.pl
 * Licensed under the MIT License, see LICENSE.md
 */
declare(strict_types=1);

namespace Polkurier\Webservice\Enum\Http;

/**
 * The error codes an API error can carry.
 *
 * An error names its condition twice: as the `error_code` string, which is the case's value, and
 * as the numeric `status_code`, which getStatusCode() returns and findByStatusCode() maps back. The
 * values are the exact strings the API returns, including its spellings: TOKEN_IS_NO_ACTIV and
 * UNKNOWN_API_METOD are correct as written. The high-numbered status codes reuse HTTP status
 * numbers, but they arrive in the JSON body, not as the HTTP status.
 *
 * Both fields are optional in an error payload. `error_code` is the more precise of the two: a
 * status code can stand for more than one condition, e.g. 506006.
 * The two-factor conditions use the 506xxx numbers, except TWO_FACTOR_ALREADY_SENT.
 *
 * @api
 */
enum ApiErrorCodeEnum: string
{
    case UnknownError = 'UNKNOWN_ERROR';
    case JsonSyntaxError = 'JSON_SYNTAX_ERROR';
    case InputDataEmpty = 'INPUT_DATA_EMPTY';
    case EmptyAuthData = 'EMPTY_AUTH_DATA';
    case EmptyLogin = 'EMPTY_LOGIN';
    case EmptyToken = 'EMPTY_TOKEN';
    case InvalidAuthData = 'ERROR_AUTH_DATA';
    case TokenNotActive = 'TOKEN_IS_NO_ACTIV';
    case UnknownApiMethod = 'UNKNOWN_API_METOD';
    case NoInputObject = 'NO_INPUT_OBJECT';
    case ParamsNotSet = 'PARAMS_NOT_SET';
    case ParcelsAreTooBig = 'PARCELS_ARE_TO_BIG';
    case ParcelParameterFromSet = 'PARCEL_PARAMETER_FROM_SET';
    case CourierNameNotSet = 'COURIER_NAME_NOT_SET';
    case ParamsIsEmpty = 'PARAMS_IS_EMPTY';
    case NonLoggedUser = 'NON_LOGGED_USER';
    case UserDoesNotExist = 'USER_DOES_NOT_EXIST';
    case InvalidAuthMethod = 'INVALID_AUTHORIZATION_METHOD';
    case MaintenanceMode = 'MAINTENANCE_MODE';
    case AdditionalServiceUnavailable = 'ADDITIONAL_SERVICE_UNAVAILABLE';
    case ParameterInvalid = 'PARAMETER_INVALID';
    case ParameterOutOfRange = 'PARAMETER_OUT_OF_RANGE';
    case ValidationError = 'VALIDATION_ERROR';
    case FileUploadFail = 'FILE_UPLOAD_FAIL';
    case EmptyValuation = 'EMPTY_VALUATION';
    case FormExpired = 'FORM_EXPIRED';
    case TwoFactorAlreadySent = 'TWO_FACTOR_ALREADY_SENT';
    /** Too many wrong PINs: verification is blocked for a while, even for the right PIN. Don't retry. */
    case PinAttemptsExceeded = 'PIN_ATTEMPTS_EXCEEDED';
    /** Another check of the same PIN is in progress. Retry: this attempt wasn't counted. */
    case PinVerificationBusy = 'PIN_VERIFICATION_BUSY';
    /**
     * `save_bank_account` on an account under the verification obligation: a new account, or a
     * changed number, without the account-holder statement. Raised before the two-factor code is
     * checked, so the code is not spent.
     */
    case BankAccountOwnershipStatementRequired = 'BANK_ACCOUNT_OWNERSHIP_STATEMENT_REQUIRED';
    /**
     * The bank account the money would reach is not verified: `create_order` with a cash-on-delivery
     * return, or `create_money_box_payout`. Only the order names the numbers it refused over.
     */
    case BankAccountNotVerified = 'BANK_ACCOUNT_NOT_VERIFIED';
    /** `create_order` returning cash on delivery to the money box, on an account with no bank account at all. */
    case BankAccountRequired = 'BANK_ACCOUNT_REQUIRED';
    /** `delete_bank_account`: the number is on an active order with cash on delivery. */
    case BankAccountInUse = 'BANK_ACCOUNT_IN_USE';
    /** `delete_bank_account`: a money box payout to this account is ordered and not paid out yet. */
    case BankAccountPendingPayout = 'BANK_ACCOUNT_PENDING_PAYOUT';
    /** `delete_bank_account`: the account is the one money box payouts default to. */
    case BankAccountDefaultMoneyBoxPayout = 'BANK_ACCOUNT_DEFAULT_MONEY_BOX_PAYOUT';
    /** `delete_bank_account`: the account's last one, while the money box still holds funds. */
    case BankAccountLastWithMoneyBoxFunds = 'BANK_ACCOUNT_LAST_WITH_MONEY_BOX_FUNDS';
    /** `create_money_box_payout`: another payout of this account is being saved. Retry: nothing was ordered. */
    case MoneyBoxPayoutInProgress = 'MONEY_BOX_PAYOUT_IN_PROGRESS';
    case MethodNotAllowed = 'METHOD_NOT_ALLOWED';
    case TooManyRequests = 'TOO_MANY_REQUESTS';
    case UnsupportedMediaType = 'UNSUPPORTED_MEDIA_TYPE';
    case NotFound = 'NOT_FOUND';
    case Forbidden = 'FORBIDDEN';
    case InternalServerError = 'INTERNAL_SERVER_ERROR';
    case InvalidOrderNumber = 'INVALID_ORDER_NUMBER';
    case TwoFactorCodeRequired = 'TWO_FACTOR_CODE_REQUIRED';
    case TwoFactorCodeExpired = 'TWO_FACTOR_CODE_EXPIRED';
    case TwoFactorSmsTemporarilyUnavailable = 'TWO_FACTOR_CANNOT_SEND_SMS_MESSAGE_TEMPORARY';
    case TwoFactorPhoneNumberNotValid = 'TWO_FACTOR_NUMBER_NOT_VALID_FOR_TWO_FACTOR';
    case TwoFactorInvalidCode = 'TWO_FACTOR_INVALID_CODE';
    case TwoFactorEmailNotValid = 'TWO_FACTOR_EMAIL_NOT_VALID_FOR_TWO_FACTOR';
    case TwoFactorInvalidMethod = 'TWO_FACTOR_INVALID_METHOD';
    case TwoFactorMaxTokensExceeded = 'TWO_FACTOR_MAX_TOKENS_EXCEEDED';
    case TwoFactorTransportMethodDoesNotExist = 'TWO_FACTOR_TRANSPORT_METHOD_DOES_NOT_EXIST';
    case TwoFactorCannotDeleteProtectedTransportMethod = 'TWO_FACTOR_CANNOT_DELETE_PROTECTED_TRANSPORT_METHOD';
    case TwoFactorCannotCreateTransportMethodOfType = 'TWO_FACTOR_CANNOT_CREATE_TRANSPORT_METHOD_OF_TYPE';
    case TwoFactorNoValidSmsPhoneNumber = 'TWO_FACTOR_NO_VALID_SMS_PHONE_NUMBER_EXCEPTION';

    /**
     * Whether this condition means the credentials were rejected.
     *
     * Retrying does not help; the credentials have to change.
     *
     * @return bool
     */
    public function rejectsCredentials(): bool
    {
        return match ($this) {
            self::EmptyAuthData,
            self::EmptyLogin,
            self::EmptyToken,
            self::InvalidAuthData,
            self::TokenNotActive,
            self::InvalidAuthMethod => true,
            default => false,
        };
    }

    /**
     * Whether this condition is expected to clear on its own.
     *
     * The rate limit, the maintenance window and a server-side failure: the three the API reports
     * about itself rather than about the call. A code outside them can still clear on a second
     * attempt — the chapter on retrying in `docs/errors.md` names the PIN check being busy — and
     * this does not report those.
     *
     * This says the fault may clear, not that repeating the call is safe. A write has no
     * idempotency key, so one that failed this way may still have gone through; see the chapter
     * on retrying in `docs/errors.md`.
     *
     * @return bool
     */
    public function isTransient(): bool
    {
        return match ($this) {
            self::TooManyRequests,
            self::MaintenanceMode,
            self::InternalServerError => true,
            default => false,
        };
    }

    /**
     * The numeric `status_code` for this condition.
     *
     * @return int
     */
    public function getStatusCode(): int
    {
        return match ($this) {
            self::UnknownError => 1,
            self::JsonSyntaxError => 2,
            self::InputDataEmpty => 3,
            self::EmptyAuthData => 4,
            self::EmptyLogin => 5,
            self::EmptyToken => 6,
            self::InvalidAuthData => 7,
            self::TokenNotActive => 8,
            self::UnknownApiMethod => 9,
            self::NoInputObject => 10,
            self::ParamsNotSet => 11,
            self::ParcelsAreTooBig => 12,
            self::ParcelParameterFromSet => 13,
            self::CourierNameNotSet => 14,
            self::ParamsIsEmpty => 15,
            self::NonLoggedUser => 16,
            self::UserDoesNotExist => 20,
            self::InvalidAuthMethod => 21,
            self::MaintenanceMode => 22,
            self::AdditionalServiceUnavailable => 23,
            self::ParameterInvalid => 24,
            self::ParameterOutOfRange => 25,
            self::ValidationError => 26,
            self::FileUploadFail => 27,
            self::EmptyValuation => 28,
            self::FormExpired => 30,
            self::TwoFactorAlreadySent => 31,
            self::PinAttemptsExceeded => 32,
            self::PinVerificationBusy => 33,
            self::BankAccountOwnershipStatementRequired => 34,
            self::BankAccountNotVerified => 35,
            self::BankAccountRequired => 36,
            self::BankAccountInUse => 37,
            self::BankAccountPendingPayout => 38,
            self::BankAccountDefaultMoneyBoxPayout => 39,
            self::BankAccountLastWithMoneyBoxFunds => 40,
            self::MoneyBoxPayoutInProgress => 41,
            self::InvalidOrderNumber => 400,
            self::Forbidden => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::UnsupportedMediaType => 415,
            self::TooManyRequests => 429,
            self::InternalServerError => 500,
            self::TwoFactorCodeRequired => 506001,
            self::TwoFactorCodeExpired => 506002,
            self::TwoFactorSmsTemporarilyUnavailable => 506003,
            self::TwoFactorPhoneNumberNotValid => 506004,
            self::TwoFactorInvalidCode => 506005,
            self::TwoFactorEmailNotValid => 506006,
            self::TwoFactorInvalidMethod => 506006,
            self::TwoFactorMaxTokensExceeded => 506006,
            self::TwoFactorTransportMethodDoesNotExist => 506007,
            self::TwoFactorCannotDeleteProtectedTransportMethod => 506008,
            self::TwoFactorCannotCreateTransportMethodOfType => 506011,
            self::TwoFactorNoValidSmsPhoneNumber => 506012,
        };
    }

    /**
     * The case for a numeric `status_code`.
     *
     * @param int $statusCode
     *
     * @return self|null null for a code this SDK doesn't know, and for one that stands for more than
     *         one condition. Use the `error_code` then
     */
    public static function findByStatusCode(int $statusCode): ?self
    {
        $matches = \array_values(\array_filter(
            self::cases(),
            static fn(self $case): bool => $case->getStatusCode() === $statusCode,
        ));

        return \count($matches) === 1 ? $matches[0] : null;
    }
}

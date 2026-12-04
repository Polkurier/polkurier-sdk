Planned
=======

Breaking changes planned for future releases:

3.0.0
-----

### `orderValuation()`'s arguments become one message

- [`OrdersServiceInterface::orderValuation()`](../../src/Api/Service/OrdersServiceInterface.php):
  `(CreateOrderMessage $createOrderMessage, ?string $courier = null)` becomes
  `(OrderValuationMessage $orderValuationMessage)`, matching every other call.
- [`OrderValuationMessage::$courier`](../../src/Dto/Request/Order/OrderValuationMessage.php):
  `string` becomes `?string`. Null prices the order for every carrier.
- The return stays [`ValuationMessage[]`](../../src/Dto/Response/Order/ValuationMessage.php), one
  quote per carrier or a list of one.

```php
// today
$quotes = $client->orders()->orderValuation($order);          // every carrier
$quotes = $client->orders()->orderValuation($order, 'DPD');   // that carrier alone

// 3.0.0
$quotes = $client->orders()->orderValuation(new OrderValuationMessage($order));
$quotes = $client->orders()->orderValuation(new OrderValuationMessage($order, 'DPD'));
```

### Implementations leave the contract

The interface is the promise, the class behind it is not. Six drop their `@api` tag:
[`Config`](../../src/Config.php), [`SerializerConfig`](../../src/Serializer/SerializerConfig.php),
[`ConfigProvider`](../../src/ConfigProvider.php), [`OrderReader`](../../src/Webhook/OrderReader.php),
[`ValidatorRegistry`](../../src/Validator/ValidatorRegistry.php) and
[`AttributeValidator`](../../src/Validator/AttributeValidator.php).

[`PolkurierWebservice`](../../src/PolkurierWebservice.php) takes every seam as an interface and builds
its own default where the argument is null, as it already does for
[`ClientFactory`](../../src/Http/ClientFactory.php), which has never been part of the contract. A
caller supplying its own implements the interface. Only `config` has no default, and the class
behind it is an example implementation, used at the caller's own risk.

The names, methods, constants, protected members and finality of all six stop being promised.

### `DefaultValidatorRegistryFactory` is removed

[`DefaultValidatorRegistryFactory`](../../src/Validator/DefaultValidatorRegistryFactory.php) builds a
[`ValidatorRegistry`](../../src/Validator/ValidatorRegistry.php) holding one
[`AttributeValidator`](../../src/Validator/AttributeValidator.php). Once neither may be named from
outside, every caller left is inside the SDK: the facade, and
[`AbstractService`](../../src/Service/AbstractService.php), whose `validator` argument builds the
same default when it is null. The facade hands its own validator to every service it builds, so
that argument stops being nullable and the facade is left as the one place the default is
assembled. No service class is in the contract, so narrowing it breaks nothing promised.

The facade's `validator` argument becomes `validation`, and carries all three uses:

```php
ValidatorInterface|array|null $validation = null,
```

- `null` keeps the default, which the facade now builds inline;
- a [`ValidatorInterface`](../../src/Api/Validation/ValidatorInterface.php) replaces validation
  outright, as `validator` does today;
- an array registers validators of a caller's own with the default, keyed as
  [`ValidatorRegistry::register()`](../../src/Validator/ValidatorRegistry.php) stores them:
  `array<class-string, ValidatorInterface|list<ValidatorInterface>>`.

Replacing and extending cannot then be asked for together, so there is no combination to reject.

The facade also gains `validator()`, returning the configured
[`ValidatorInterface`](../../src/Api/Validation/ValidatorInterface.php), for checking a payload
without making a call — the other thing the factory is used for today.

Out with it come the places that name it:

- the container bindings in [Symfony](../integrations/symfony.md),
  [Laravel](../integrations/laravel.md), [Laminas/Mezzio](../integrations/laminas-mezzio.md),
  [Shopware](../integrations/shopware.md) and [PSR-11](../integrations/psr-11.md), each binding
  `ValidatorInterface` to the object the facade builds anyway;
- the facade's arguments in [Architecture](../architecture.md), which name the factory as the
  default and `NullValidator` as the way to turn the checks off;
- [Validation](../validation.md), where the factory is named as contract and its `create()` opens
  the recipe for registering a validator of one's own, which becomes the `validation` argument,
  and the one for checking a payload, which becomes `validator()`.

### `RuleFailure` leaves the contract

[`RuleFailure`](../../src/Validator/RuleFailure.php) is a
[`Violation`](../../src/Validator/Violation.php) without a path: a value rule does not know where
the value sits, and [`ViolationPool`](../../src/Validator/ViolationPool.php) adds the path when it
converts. Only `Violation` crosses a seam. A validator supplied through
[`ValidatorInterface`](../../src/Api/Validation/ValidatorInterface.php) throws a
[`ValidationException`](../../src/Exception/ValidationException.php) carrying `Violation` objects it
builds itself:

```php
throw new ValidationException(
    ['sender.postcode' => ['is not a postcode']],
    '',
    [new Violation('sender.postcode', ValidationErrorCodeEnum::NotAPostcode, 'is not a postcode')],
);
```

`RuleFailure` is reached only through
[`ValueValidatorInterface`](../../src/Validator/Rule/ValueValidatorInterface.php), which is not part
of the contract, so writing a value rule means plugging into the attribute mechanism rather than
replacing validation. It drops its `@api` tag.

### `NullValidator` is removed

- [`NullValidator`](../../src/Validator/NullValidator.php) was the way to turn validation off
  before `validatePayloads` existed.
- The setting replaces it, and skips validation rather than running a validator that does nothing:

```php
new Config(/* … */, validatePayloads: false);
```

- An integration binding [`ValidatorInterface`](../../src/Api/Validation/ValidatorInterface.php) in
  a container needs an object rather than a setting; an implementation with an empty `validate()`
  is three lines.
- [Architecture](../architecture.md) names it beside the facade's `validator` argument and loses
  it there.

### `ResponseDrift` becomes `final`

[`ResponseDrift`](../../src/Serializer/ResponseDrift.php) is the only `readonly` class left in the
contract that is neither `final` nor an implementation behind an interface.

### `AbstractBuilder` keeps only the seams it documents

It stays open, as the one extension point built on inheritance ([Builders](../builders.md)).

- [`set()`](../../src/Builder/AbstractBuilder.php) and
  [`make()`](../../src/Builder/AbstractBuilder.php) stay `protected`.
- `$values` becomes private. While it is `protected`, the array's shape is published along with it
  — one entry per constructor parameter, under that parameter's name — and `set()` and `make()`
  reach the same values without publishing it.

### `FindCityMessage::DEFAULT_COUNTRY` becomes private

[`FindCityMessage`](../../src/Dto/Request/Geo/FindCityMessage.php) is a request: a caller either
passes a country or leaves the default, so there is nothing to read the constant back for. Both its
uses are inside the class and keep resolving once it is private — the `whenEmpty:` argument of the
[`PostcodeForCountry`](../../src/Validator/Rule/PostcodeForCountry.php) attribute, and the `$country`
default.

[`AbstractAddress::DEFAULT_COUNTRY`](../../src/Entity/AbstractAddress.php) stays promised, as the
value an address carries when the API names no country, on an
[`Address`](../../src/Entity/Address.php) read back from a response.

### `RegisteredPaymentMessage::$paymentUrl` moves in front of `$rawResponse`

[`RegisteredPaymentMessage`](../../src/Dto/Response/Payment/RegisteredPaymentMessage.php) takes
`$paymentUrl` last, behind `$rawResponse`, so that a four-argument call written before the field
existed still fills `$rawResponse` rather than silently moving the body into the new parameter. In
3.0.0 it takes fourth place, beside the other mapped fields, which leaves `$rawResponse` last as
the other 42 response classes carrying it have it:

```php
// today
__construct(string $transactionId, ?PaymentStateEnum $state, ?string $accessToken,
    ?string $rawResponse, ?string $paymentUrl)

// 3.0.0
__construct(string $transactionId, ?PaymentStateEnum $state, ?string $accessToken,
    ?string $paymentUrl, ?string $rawResponse)
```

A call using named arguments is unaffected either way.

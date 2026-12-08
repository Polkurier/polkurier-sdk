Architecture
============

The layout
----------

The source is organised by role:

| Namespace | Holds |
|-----------|-------|
| [`Api\Service`](../src/Api/Service/) | One contract per service. Type-hint these |
| [`Api\Validation`](../src/Api/Validation/) | [`ValidatorInterface`](../src/Api/Validation/ValidatorInterface.php), which every payload passes before it is sent |
| `Api` | [`ConfigInterface`](../src/Api/ConfigInterface.php), [`ConfigProviderInterface`](../src/Api/ConfigProviderInterface.php), [`MessageInterface`](../src/Api/MessageInterface.php), [`ParsedResponseInterface`](../src/Api/ParsedResponseInterface.php), [`SerializerInterface`](../src/Api/SerializerInterface.php), [`SerializerConfigInterface`](../src/Api/SerializerConfigInterface.php) |
| `Service` | The 16 services, and [`AbstractService`](../src/Service/AbstractService.php) |
| `Dto\Request` | What is sent, apart from stored records |
| `Dto\Response` | What comes back, apart from stored records |
| `Entity` | Records Polkurier stores, one class each for sending and reading: address, bank account, phone number, pack template, and the order with its addresses, packs, cash on delivery and collection |
| `Builder` | [`AbstractBuilder`](../src/Builder/AbstractBuilder.php), with [`Builder\Entity`](../src/Builder/Entity/) and [`Builder\Request`](../src/Builder/Request/) mirroring what they build |
| `Http` | The transport: client factory, request and response factories, JSON envelope |
| `Serializer` | Serializer wiring, the SDK's own normalizers and the [`Serializer\Attribute`](../src/Serializer/Attribute/) marks that steer them, with [`ReadResponse`](../src/Serializer/ReadResponse.php), [`ResponseDrift`](../src/Serializer/ResponseDrift.php) and [`SerializerConfig`](../src/Serializer/SerializerConfig.php) |
| `Log` | Preparing request and response bodies for the log, and the [`#[Sensitive]`](../src/Log/Attribute/Sensitive.php) and [`#[PersonalData]`](../src/Log/Attribute/PersonalData.php) marks that say what is hidden |
| `Webhook` | [`OrderReader`](../src/Webhook/OrderReader.php), for the order events Polkurier posts, and the [`ReadEvent`](../src/Webhook/ReadEvent.php) it answers with |
| `Testing` | [`RecordingClient`](../src/Testing/RecordingClient.php), a fake transport for tests |
| `Validator` | The rules, and the machinery that runs them |
| `Enum` | Values the API accepts and returns |
| [`Exception`](../src/Exception/Exception.php) | Everything the SDK throws |

[`Config`](../src/Config.php), [`ConfigProvider`](../src/ConfigProvider.php) and [`PolkurierWebservice`](../src/PolkurierWebservice.php) sit at the root. They wire the layers together
and do not belong to any one of them.

`Api` holds only contracts, and only those where a separate implementation can do something useful.
[`SerializerInterface`](../src/Api/SerializerInterface.php) is the one to be received rather than implemented: the SDK hands one
out and never takes one. The service interfaces also serve as the API reference. The 6 interfaces
at the root of `Api` are shared across areas.

The lifecycle of a call
-----------------------

```
$client->orders()->createOrder($message)
      │
      ├─ 1. PolkurierWebservice::service()      lazily build or reuse OrdersService
      │
      ├─ 2. OrdersService::createOrder()        pick the ApiMethodEnum and the response type
      │
      └─ 3. AbstractService::requestObject()
              │
              ├─ a. ValidatorInterface::validate()     ← ValidationException, nothing sent
              ├─ b. RequestFactoryInterface::create()  build the envelope, serialize it
              ├─ c. LoggerInterface                    if this method is in methodsToLog
              ├─ d. ClientInterface::sendRequest()     ← ConnectionException
              ├─ e. ResponseFactoryInterface::create() decode, read status, denormalize,
              │                                        note how the response differs from the SDK
              │                                        ← MalformedResponseException
              ├─ f. LoggerInterface                    on error, or if extended logging is on,
              │                                        and a warning per difference
              ├─ g. is it an ErrorMessage?             ← Authorization/WebserviceException
              └─ h. type-check the payload             ← MalformedResponseException
```

There are 6 collaborators, each behind an interface. Steps (a) to (h) happen in
[`AbstractService`](../src/Service/AbstractService.php). Every service extends it, and it is the only place a request is sent. Four of
them are replaced through the client: the logger, [`ConfigProviderInterface`](../src/Api/ConfigProviderInterface.php),
[`ClientFactoryInterface`](../src/Api/Http/ClientFactoryInterface.php) and [`ValidatorInterface`](../src/Api/Validation/ValidatorInterface.php). The request factory and the response factory are
arguments a service is constructed with, so replacing one means building that service directly
([Extension points](#extension-points)). The serializer those two read and write through,
[`MessageSerializer`](../src/Serializer/MessageSerializer.php), is not among them: [`PolkurierWebservice::serializer()`](../src/PolkurierWebservice.php) hands out the
instance they use, typed as [`Api\SerializerInterface`](../src/Api/SerializerInterface.php), and takes none in return, so an
application sets serialization only through [`Api\SerializerConfigInterface`](../src/Api/SerializerConfigInterface.php)
([Serialization](serialization.md#configuring-the-serializer)).

Two more objects take part. Before anything is logged, [`LogSanitizer`](../src/Log/LogSanitizer.php) prepares each body as the
configuration says. After (e), the HTTP response and its differences from the SDK go into a
[`LastResponseHolder`](../src/Http/Response/LastResponseHolder.php), which [`PolkurierWebservice::getLastResponse()`](../src/PolkurierWebservice.php) and
[`PolkurierWebservice::getLastResponseDrift()`](../src/PolkurierWebservice.php) read.

### The request helpers

A service method picks an API method, a response shape and a payload. [`AbstractService`](../src/Service/AbstractService.php) has one
protected helper per shape:

| Helper | Returns | For |
|--------|---------|-----|
| [`AbstractService::requestObject()`](../src/Service/AbstractService.php) | `T` | One object, guaranteed |
| [`AbstractService::requestNullableObject()`](../src/Service/AbstractService.php) | `?T` | One object, where `[]` means absent |
| [`AbstractService::requestList()`](../src/Service/AbstractService.php) | `list<T>` | A list. Empty is a valid answer |
| [`AbstractService::requestStringMap()`](../src/Service/AbstractService.php) | `array<string, string>` | A map of plain strings |
| [`AbstractService::requestRawArray()`](../src/Service/AbstractService.php) | `array` | A response with no fixed structure, as decoded JSON |
| [`AbstractService::requestAcknowledgement()`](../src/Service/AbstractService.php) | `bool` | Endpoints that only acknowledge |

```php
public function createOrder(CreateOrderMessage $createOrderMessage): CreatedOrderMessage
{
    return $this->requestObject(
        ApiMethodEnum::CreateOrder,
        CreatedOrderMessage::class,
        $createOrderMessage,
    );
}
```

[`AbstractService::requestNullableObject()`](../src/Service/AbstractService.php) is only used where "nothing matched" is a valid answer, e.g. looking up a
pickup point by an unknown id, or a verification that was never started. Everywhere else a missing
object is an error and throws.

[`AbstractService::requestAcknowledgement()`](../src/Service/AbstractService.php) is for calls whose payload has nothing to map. Casting whatever is in
`response` could read an empty value as a failure, so the envelope's success status is used
instead. The result is `true` unless the payload explicitly says `false`.

What a release can change
-------------------------

`@api` in a type's docblock is what makes the type part of the public contract, and the only
thing that does; a type without it is not in it. `Api`, `Builder`, `Dto`, `Entity`, `Enum`,
`Exception`, `Testing` and `Webhook` hold contract types only, so every type there carries the
tag and the suite fails if one does not.

The promise covers a protected member where the type is not `final`, and the parameter names. A
constant is promised, its value is not. So are the keys of
[`ValidationException::getValidationErrors()`](../src/Exception/ValidationException.php) and the set of fields a logged body hides
([Configuration](configuration.md#secrets-personal-data-and-files)), which only grows.
[`tests/Support/contract-surface.txt`](../tests/Support/contract-surface.txt) records the shapes, and
any change fails the test suite.

[`AuthorizationMessage`](../src/Dto/Request/AuthorizationMessage.php) is the one class under `Dto` a
subclass extends, to carry credentials of another kind.

Extension points
----------------

Every replaceable collaborator of [`PolkurierWebservice`](../src/PolkurierWebservice.php) is an optional constructor argument:

```php
new PolkurierWebservice(
    config: $config,
    logger: $logger,
    serializerConfig: $serializerConfig,
    configProvider: $configProvider,
    clientFactory: $clientFactory,
    validator: $validator,
    services: [],
);
```

### `ClientFactoryInterface`: a different HTTP client

The default builds a Guzzle client with the configured
base URI, timeout and **redirects disabled**. The API is a single
POST endpoint that never redirects, so a 3xx means something is misconfigured, and following it
would send the credentials to wherever it points. A replacement client that follows redirects
would do the same.

A replacement client also has to supply the base URI, because requests carry only the path `/`. It
must keep the request's `Content-Type: application/json`: the API answers any other value, a charset
parameter included, with UNSUPPORTED_MEDIA_TYPE.

```php
use Polkurier\Webservice\Api\Http\ClientFactoryInterface;
use Psr\Http\Client\ClientInterface;

final readonly class MyClientFactory implements ClientFactoryInterface
{
    public function __construct(
        private ClientInterface $client,
    ) {}

    public function create(): ClientInterface
    {
        return $this->client;
    }
}
```

Any PSR-18 client works. A replacement can add retries, circuit breaking, request tracing or a
shared connection pool, or be the framework's own client so its instrumentation applies.

### `SerializerConfigInterface`: how responses are read

[`SerializerConfig`](../src/Serializer/SerializerConfig.php) implements it from four constructor arguments; a separate implementation
reads the same four from wherever the application keeps them. See
[Configuration: `SerializerConfig`](configuration.md#serializerconfig). The serializer those
settings configure is handed out by [`PolkurierWebservice::serializer()`](../src/PolkurierWebservice.php) and is not replaceable
([Serialization](serialization.md#configuring-the-serializer)).

### `ValidatorInterface`: payload rules

See [Validation: changing the rules](validation.md#changing-the-rules).

### `ConfigProviderInterface`: late or per-tenant configuration

See [Configuration: per-tenant credentials](configuration.md#per-tenant-credentials).

### Substituting a service

[`PolkurierWebservice`](../src/PolkurierWebservice.php) builds its own services through the constructor they share. A replacement
service does not need that constructor. Build it any way and pass it in with `services:`:

```php
new PolkurierWebservice(
    config: $config,
    services: [OrdersService::class => $myOrdersService],
);
```

The key is the class the instance replaces. Services not passed are built on first use as
usual. The value is not type-checked against the key, so anything that implements the interface
the accessor returns will do.

This adds behaviour around one service without reimplementing the client:

```php
use Polkurier\Webservice\Api\Service\OrdersServiceInterface;

final readonly class CachingOrders implements OrdersServiceInterface
{
    public function __construct(
        private OrdersServiceInterface $inner,
        private CacheInterface $cache,
    ) {}

    public function getStatus(GetStatusMessage $getStatusMessage): OrderStatusMessage
    {
        return $this->cache->get(
            'status-' . $getStatusMessage->orderNo,
            fn() => $this->inner->getStatus($getStatusMessage),
        );
    }

    // … delegate the rest …
}
```

Or subclass the concrete service. That is shorter when only one method changes, but a
concrete service can change in any release (see [What a release can change](#what-a-release-can-change)):

```php
final class RetryingOrders extends OrdersService
{
    public function createOrder(CreateOrderMessage $message): CreatedOrderMessage
    {
        // … a retry policy around parent::createOrder() …
    }
}
```

Not using the facade at all
---------------------------

[`PolkurierWebservice`](../src/PolkurierWebservice.php) is a convenience and nothing depends on it. In an application with a DI
container, it duplicates the wiring the container does. A service can be wired directly:

```php
use Polkurier\Webservice\ConfigProvider;
use Polkurier\Webservice\Http\ClientFactory;
use Polkurier\Webservice\Http\Request\RequestFactory;
use Polkurier\Webservice\Http\Response\ResponseFactory;
use Polkurier\Webservice\Serializer\MessageSerializer;
use Polkurier\Webservice\Serializer\SerializerProvider;
use Polkurier\Webservice\Service\OrdersService;

$configProvider = new ConfigProvider($config);
$serializer     = new MessageSerializer(new SerializerProvider());

$orders = new OrdersService(
    requestFactory:  new RequestFactory($serializer, $configProvider),
    responseFactory: new ResponseFactory($serializer),
    logger:          $logger,
    clientFactory:   new ClientFactory($configProvider),
    configProvider:  $configProvider,
);

$orders->getOrders($filter);
```

Every service takes the same arguments in the same order. The 5 above are the ones to pass. Three
more are optional: `validator`, by default the facade's, from [`DefaultValidatorRegistryFactory::create()`](../src/Validator/DefaultValidatorRegistryFactory.php)
([`NullValidator`](../src/Validator/NullValidator.php) turns the checks off); `lastResponse`, a [`LastResponseHolder`](../src/Http/Response/LastResponseHolder.php) that keeps the last
response; and `logSanitizer`, the [`LogSanitizer`](../src/Log/LogSanitizer.php) that prepares bodies for the log. Pass one
[`LastResponseHolder`](../src/Http/Response/LastResponseHolder.php) to several services to see the last call made through any of
them.

[Integrations](integrations/README.md) shows this wiring for each major framework.

Thread-safety and reuse
-----------------------

The SDK does no I/O until a service method is called.

- [`PolkurierWebservice`](../src/PolkurierWebservice.php) caches each service after first use, so repeated calls to an accessor
  return the same instance.
- The configuration is read from the provider on every call and not kept.
- [`ClientFactory`](../src/Http/ClientFactory.php) builds one HTTP client per API URL and timeout, and reuses it.
- [`SerializerProvider`](../src/Serializer/SerializerProvider.php) holds no per-call state and can be shared across any number of clients.
- What the SDK reads from its classes by reflection is cached per class, once per process.

Each call replaces the last response a service keeps, and the
[`LastResponseHolder`](../src/Http/Response/LastResponseHolder.php) the facade's services share. In a normal shared-nothing PHP process this
does not matter. In a long-running worker, concurrent coroutines that share one client or service
instance overwrite this state for each other.

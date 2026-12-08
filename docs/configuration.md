Configuration
=============

The SDK has two configuration objects.

[`Config`](../src/Config.php) covers the API: the endpoint, the credentials, the timeout and logging.
[`SerializerConfig`](../src/Serializer/SerializerConfig.php) covers the application: caching, the timezone for dates without an offset, and whether
unknown response fields are an error. The two are independent. If the application runs two
clients against two accounts, they will usually share one serializer.

The configuration can be supplied in three ways, depending on when the values are known:

1. A [`Config`](../src/Config.php) object, built once and passed to the client. This is the usual case, described
   below.
2. A separate [`ConfigInterface`](../src/Api/ConfigInterface.php) implementation, when the values come from somewhere else, e.g. a
   settings table, a framework's parameter bag or a feature flag. Extending [`Config`](../src/Config.php) and overriding
   single getters works too.
3. A separate [`ConfigProviderInterface`](../src/Api/ConfigProviderInterface.php), when the configuration isn't known until it is used, e.g.
   per tenant, per shop or per job. See [per-tenant credentials](#per-tenant-credentials).

These can be combined. A provider returns a [`ConfigInterface`](../src/Api/ConfigInterface.php), which can be a plain [`Config`](../src/Config.php).

[`Config`](../src/Config.php)
--------

```php
use Polkurier\Webservice\Config;
use Polkurier\Webservice\Dto\Request\AuthorizationMessage;

$config = new Config(
    authorization: new AuthorizationMessage(token: '…', login: '12345'),
    platform: 'my-shop',
    platformVersion: '1.0.0',
);
```

Three arguments are required. The others have defaults.

| Argument | Type | Default | Meaning |
|----------|------|---------|---------|
| `authorization` | [`AuthorizationMessage`](../src/Dto/Request/AuthorizationMessage.php) | required | Customer id and API token |
| `platform` | `string` | required | Name identifying the integration |
| `platformVersion` | `string` | required | Its version |
| `apiUrl` | `?string` | `null` | Overrides the endpoint entirely |
| `apiTimeout` | `int` | `30` | Request timeout, in seconds |
| `sandbox` | `bool` | `false` | Targets the sandbox host |
| `loggingEnabled` | `bool` | `true` | Enables error logging |
| `methodsToLog` | [`ApiMethodInterface`](../src/Api/Http/ApiMethodInterface.php)`[]` | `[]` | Methods whose full traffic is logged |
| `validatePayloads` | `bool` | `true` | Check payloads before sending them |
| `logSensitiveData` | `bool` | `false` | Log secrets as they are instead of hiding them |
| `logPersonalData` | `bool` | `false` | Log personal data as it is instead of hiding it |
| `logFiles` | `bool` | `false` | Save files from requests and responses, and point to them from the log |
| `logFilesDirectory` | `?string` | `null` | Where to save them. Defaults to a directory in the system's temporary directory, which is shared on a multi-user machine |

[`Config`](../src/Config.php) is `readonly` and implements [`Api\ConfigInterface`](../src/Api/ConfigInterface.php). If the configuration needs to change
at runtime, implement the interface or use a different provider.

### Choosing an endpoint

With `apiUrl` set, it is used. Otherwise `sandbox` picks one of the two constants on [`Config`](../src/Config.php):

```php
Config::API_URL         // https://api.polkurier.pl
Config::SANDBOX_API_URL // https://api-sandbox.polkurier.pl
```

`sandbox: true` points the client at the sandbox. `apiUrl` points it at any other host, such as a
local mirror or a staging server.

```php
new Config(
    authorization: $auth,
    platform: 'my-shop',
    platformVersion: '1.0.0',
    apiUrl: getenv('POLKURIER_API_URL') ?: null,
    sandbox: (bool)getenv('POLKURIER_API_SANDBOX'),
);
```

Every log record the SDK writes has the `sandbox` flag in its context.

### Timeouts

`apiTimeout` is passed to Guzzle as its `timeout` option and covers the whole request. 30 seconds
is enough for most calls, but a few can take longer. `get_label` with 12 order numbers renders 12
labels into one PDF, and `get_orders` with `packs`, `items` and `files` requested returns a large
response. Batches like these may need a longer timeout.

A timeout throws a [`ConnectionException`](../src/Exception/ConnectionException.php), the same class as DNS and TLS failures. The SDK can't
tell whether the order was placed before the timeout, only that no answer arrived. See
[Recipes: retrying safely](recipes.md#retrying-safely).

### Logging

Nothing is logged without a PSR-3 logger:

```php
$client = new PolkurierWebservice($config, $logger);
```

Error logging is controlled by `loggingEnabled`. It logs API errors and transport failures: the
failed request, its body, and the response, if any. It also logs a warning for each way a response
differed from what the SDK expects: an unknown field, a missing one, a value of another type, and
an enum value the SDK doesn't know (see [enums](messages.md#enums)). It is on by default, which has
no effect until a logger is attached.

Extended logging also logs successful calls, with the full request and response. It is turned on
per method:

```php
use Polkurier\Webservice\Enum\Http\ApiMethodEnum;

new Config(
    // …
    methodsToLog: [ApiMethodEnum::CreateOrder, ApiMethodEnum::CancelOrder],
);
```

[`ConfigInterface::isExtendedLoggingEnabled()`](../src/Api/ConfigInterface.php) checks both settings. If `loggingEnabled` is off, nothing is logged,
whatever `methodsToLog` contains.

Each record also has structured context (`method`, `sandbox`, `payload`, `request`,
`parsed_response`, `response`), so a processor can read those fields directly without parsing the
message.

#### Secrets, personal data and files

Requests and responses carry things that don't belong in a log by default. Before anything is
logged, the SDK prepares each body:

- **Secrets** are hidden: the API token, which is in every authenticated request, passwords, PINs,
  two-factor codes and tokens, access tokens, a payment page's URL (it carries the access token),
  and a contact form's `nonce`. Each such field carries
  [`#[Sensitive]`](../src/Log/Attribute/Sensitive.php). The mark is the whole rule: nothing is
  hidden for what its key is called, so a body the SDK has no class for is logged as it arrived.
- **Personal data** is hidden: names, street addresses, email addresses, phone numbers, tax and
  company registration numbers, and bank account numbers. Each such field carries
  [`#[PersonalData]`](../src/Log/Attribute/PersonalData.php).
- **Files**, such as labels, protocols, invoices and attachments, are taken out. Each one is
  replaced with a note of its size, e.g. `[file left out of the log: 48213 bytes]`.

Hidden values are replaced with `***`. The marks sit on the property, so what a key means is
decided by the class that declares it: `id` is the two-factor token on
[`Dto\Response\TwoFactorToken`](../src/Dto/Response/TwoFactorToken.php) and an ordinary record id
everywhere else, `number` is a bank account on [`Entity\BankAccount`](../src/Entity/BankAccount.php)
and an order number elsewhere.

**A field no class marks is logged**: the marks say what the SDK hides, not what it may show. A
contact form's answers are named by the form definition, so there is no property to mark and they
reach the log as they arrived. [`Entity\Order::$additionalFields`](../src/Entity/Order.php) is
unmarked on purpose, so a carrier's additional fields are logged, keys and values. So is the login,
which identifies the account without giving access to it.

A field a subclass adds ([Serialization](serialization.md#fields-a-subclass-adds))
is logged with the rest of the body. A mark on it is read where the SDK is told the payload is that
class, which is the message passed to a service method; a record nested inside one is read as the
type the SDK declares, so a mark a subclass of [`Entity\Order`](../src/Entity/Order.php) or
[`Entity\Order\Address`](../src/Entity/Order/Address.php) adds is not read.

A body that is not an API envelope, such as a gateway's error page or a truncated reply, has no
keys to hide anything by and is what a failed call is diagnosed from, so it goes in whole,
shortened to [`LogSanitizer::EXCERPT_LENGTH`](../src/Log/LogSanitizer.php) characters.

In the context, `request` and `response` are copies prepared the same way.
`payload` and `parsed_response` are objects that can't be prepared, so they are left out unless
both secrets and personal data may be logged. Their contents are in the request and response
bodies either way. An exception under `exception` or `client_exception` is replaced by its class
name under the same condition: it carries the response it was raised for, and its own message
quotes the body it could not read, neither of which goes through the preparation.

A drift warning falls under that condition too: the value that differed arrived under a field the
SDK doesn't know, or under one whose type it didn't match, so it cannot be hidden key by key.
Without both options the context leaves the value out and no message quotes it; with both, the
context carries the value and the message quotes it when it is a string.

Each of these can be turned off separately, e.g. to reproduce a call exactly:

```php
new Config(
    // …
    logSensitiveData: true,
    logPersonalData: true,
    logFiles: true,
    logFilesDirectory: '/var/log/my-shop/polkurier-files',
);
```

With `logFiles` on, each file is saved in `logFilesDirectory` under a name made of the time, the
method, a random part and the file's own name, e.g. `20261005T101500-get_label-1a2b3c4d-file.pdf`.
The log entry says where: `[file saved to /var/log/my-shop/polkurier-files/20261005T101500-get_label-1a2b3c4d-file.pdf: 48213 bytes]`.
The directory is created if it doesn't exist, with permissions 0700, and each saved file is set to
0600 after it is written. One that already exists is used as it is found: the SDK does not change
its permissions, check who owns it, or refuse a symbolic link. If a file can't be saved, the note
says so and the entry is logged anyway. The SDK never deletes saved files.

**Name a directory only the application can reach.** A saved file is a customer's document: a
label carries the recipient's name and address, an invoice the payer's. Left to the default, they
go to `polkurier-log-files` in the system's temporary directory, under a name this repository
states, which on a machine shared with other users is somewhere any of them can read, replace, or
create ahead of time as a link to a directory of their own. Choosing where the files land is the
application's call, so `logFilesDirectory` is where to make it.
Every saved file's name matches [`LoggedFileWriter::FILE_NAME_PATTERN`](../src/Log/LoggedFileWriter.php), so a cleanup job can recognise them
without touching anything else in the directory:

```php
use Polkurier\Webservice\Log\LoggedFileWriter;

foreach (new DirectoryIterator($directory) as $file) {
    if ($file->isFile()
        && preg_match(LoggedFileWriter::FILE_NAME_PATTERN, $file->filename)
        && $file->getMTime() < strtotime('-7 days')
    ) {
        unlink($file->getPathname());
    }
}
```

Such logs and files are as sensitive as what's in them. A label, for example, shows the recipient's
name and address even with `logPersonalData` off. With both options on, the context holds the
exceptions themselves, and a logger that serializes an exception in depth records the request or
response inside it.

### Payload validation

`validatePayloads` controls whether the SDK checks a message before sending it. It is on by
default. When it is off, the validator isn't called at all.

It exists for the case where the SDK rejects a payload that the API would accept, which is a bug in
the SDK. A single rule can be dropped instead of all of them, see
[Validation: changing the rules](validation.md#changing-the-rules).

[`SerializerConfig`](../src/Serializer/SerializerConfig.php)
------------------

```php
use Polkurier\Webservice\PolkurierWebservice;
use Polkurier\Webservice\Serializer\SerializerConfig;

$client = new PolkurierWebservice(
    config: $config,
    serializerConfig: new SerializerConfig(
        metadataCache: $psr6Pool,
        timezone: new DateTimeZone('Europe/Warsaw'),
    ),
);
```

| Argument | Type | Default | Meaning |
|----------|------|---------|---------|
| `metadataCache` | `?CacheItemPoolInterface` | `null` | PSR-6 pool for mapping metadata |
| `jsonEncodeOptions` | `int` | see below | Flags for `json_encode` on the request body |
| `timezone` | `?DateTimeZone` | `null` | The zone a date without an offset is read in |
| `strictResponses` | `bool` | `false` | Whether a response that differs from the SDK is an error |

The four are [`Api\SerializerConfigInterface`](../src/Api/SerializerConfigInterface.php), which [`PolkurierWebservice`](../src/PolkurierWebservice.php), [`OrderReader`](../src/Webhook/OrderReader.php) and
[`SerializerProvider`](../src/Serializer/SerializerProvider.php) take. Implement it to read them from a settings store or a parameter
bag, as [`ConfigInterface`](../src/Api/ConfigInterface.php) is implemented for the API's own settings.

### metadataCache

Reading the serializer attributes of around 150 classes is the SDK's biggest start-up cost, and
the result doesn't change between deployments of the same code. In a long-running process (a
worker, a daemon, or anything under FrankenPHP or RoadRunner), pass a PSR-6 pool:

```php
use Symfony\Component\Cache\Adapter\PhpFilesAdapter;

new SerializerConfig(metadataCache: new PhpFilesAdapter('polkurier', 0, $cacheDir));
```

The metadata is keyed by class, not by version, so a deploy that changes the classes needs the cache
cleared.

Short-lived requests benefit much less, because metadata is only loaded for the classes a request
uses.

### jsonEncodeOptions

The default is [`SerializerConfig::DEFAULT_JSON_OPTIONS`](../src/Serializer/SerializerConfig.php):

```php
\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION
```

> **The options given replace the default. They are not merged with it.** The first two flags only make
> logged payloads easier to read. The third one matters: without `JSON_PRESERVE_ZERO_FRACTION`, a
> cash-on-delivery amount of `250.0` is written as `250`. Flags are added by ORing them onto the
> constant:
>
> ```php
> new SerializerConfig(
>     jsonEncodeOptions: SerializerConfig::DEFAULT_JSON_OPTIONS | \JSON_PRETTY_PRINT,
> );
> ```

### timezone

Most dates the API sends carry their offset, and they keep it. The rest, such as a collection date
or a pickup time window, have none: they are local Polish time, and they are read in this zone, or
in PHP's default timezone when it is not set. If that default is anything but Europe/Warsaw, set
it:

```php
new SerializerConfig(timezone: new DateTimeZone('Europe/Warsaw'));
```

Nothing is converted. To show a date in another zone, call its
[`DateTimeImmutable::setTimezone()`](https://www.php.net/manual/en/datetimeimmutable.settimezone.php).

It only affects dates read. Dates sent use the format declared on each message property,
which is fixed by the protocol.

### strictResponses

By default, a response that differs from the SDK still reads, so a change to the API doesn't break
a working integration: an unknown field is ignored, a missing field gets an empty value, a value of
another type is converted. Each difference is recorded and logged, see
[Serialization](serialization.md#responses-that-differ-from-the-sdk).

When this option is on, such a response throws an exception instead, except that an unknown enum
value still reads as null. Against a staging API in CI, that shows when a response changes.

```php
new SerializerConfig(strictResponses: (bool)getenv('CI'));
```

Per-tenant credentials
----------------------

The services, the client factory and the request factory get their configuration from a
[`ConfigProviderInterface`](../src/Api/ConfigProviderInterface.php) instead of holding a [`Config`](../src/Config.php) directly. The default implementation,
[`ConfigProvider`](../src/ConfigProvider.php), just returns a configuration that is already known.

A provider of another kind looks up credentials when they are needed, e.g. from a container, a
database row or a tenant context:

```php
use Polkurier\Webservice\Api\ConfigInterface;
use Polkurier\Webservice\Api\ConfigProviderInterface;

final readonly class TenantConfigProvider implements ConfigProviderInterface
{
    public function __construct(
        private TenantContext $tenants,
        private CredentialStore $credentials,
    ) {}

    public function getConfig(): ConfigInterface
    {
        $tenant = $this->tenants->current();

        return new Config(
            authorization: $this->credentials->for($tenant),
            platform: 'my-platform',
            platformVersion: '1.0.0',
        );
    }
}

$client = new PolkurierWebservice(
    config: $fallbackConfig,
    configProvider: new TenantConfigProvider($tenants, $credentials),
);
```

With a provider passed, the `config` argument is ignored.

The SDK calls [`ConfigProviderInterface::getConfig()`](../src/Api/ConfigProviderInterface.php) each time it makes a request, and doesn't keep the
result. One client can serve every tenant, as long as the provider can tell which
tenant the current call is for. Where it can't (e.g. in a queue worker with no current request),
build a client per tenant instead. Clients are inexpensive to create. The serializer is the costly
part, and it can be shared between clients.

Sharing a serializer across clients
-----------------------------------

```php
$serializerConfig = new SerializerConfig(metadataCache: $pool);

$clients = [];
foreach ($tenants as $tenant) {
    $clients[$tenant->id] = new PolkurierWebservice(
        config: $tenant->polkurierConfig(),
        serializerConfig: $serializerConfig,
    );
}
```

Each client builds its own serializer from that configuration. The PSR-6 pool is what they share,
so the mapping metadata is read once however many tenants there are.

Full wiring reference
---------------------

All of [`PolkurierWebservice`](../src/PolkurierWebservice.php)'s collaborators are optional constructor arguments:

```php
new PolkurierWebservice(
    config: $config,                       // ConfigInterface, required
    logger: $logger,                       // ?LoggerInterface, defaults to NullLogger
    serializerConfig: $serializerConfig,   // ?SerializerConfigInterface, reading and writing bodies
    configProvider: $provider,             // ?ConfigProviderInterface, overrides $config
    clientFactory: $clientFactory,         // ?ClientFactoryInterface, for a different PSR-18 client
    validator: $validator,                 // ?ValidatorInterface
    services: [],                          // array<class-string, object>: ready-made services
);
```

See [Architecture](architecture.md#extension-points) for what each one does and when to replace
it.

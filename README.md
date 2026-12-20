# LauLaman Receipt Printer — Star CloudPRNT

Framework-agnostic [Star CloudPRNT](https://star-m.jp/products/s_print/sdk/StarCloudPRNT/manual/en/index.html)
server for [`laulamanapps/receipt-printer`](https://github.com/LauLamanApps/receipt-printer).

With CloudPRNT the printer *pulls* jobs from your server over http(s) instead of
your server pushing to the printer — ideal when the printer sits behind NAT or
far away from the application.

```
 app: $printer->print($receipt)  ──►  job queue
                                          ▲
 printer ── POST /cloudprnt (poll) ───────┤   "jobReady": true
 printer ── GET  /cloudprnt (download) ───┤   raw StarPRNT bytes
 printer ── DELETE /cloudprnt (confirm) ──┘   job completed
```

## Installation

```bash
composer require laulamanapps/receipt-printer-cloudprnt
```

Using Symfony? Install
[`receipt-printer-cloudprnt-symfony`](https://github.com/LauLamanApps/receipt-printer-cloudprnt-symfony)
instead: it adds the endpoints and configuration.

## Components

| Class | Role |
|---|---|
| `Server\CloudPrntServer` | Protocol logic: `poll()`, `getJob()`, `confirmJob()` |
| `Queue\PrintJobQueueInterface` | Job storage abstraction |
| `Queue\FilesystemPrintJobQueue` | One JSON file per job, FIFO per printer MAC |
| `Queue\InMemoryPrintJobQueue` | For tests |
| `Queue\EventDispatchingPrintJobQueue` | Wraps any queue to dispatch job events |
| `Printer\CloudPrntPrinter` | A printer that has polled: MAC, name, status, last seen |
| `Printer\PrinterRepositoryInterface` | Printer storage; implement it for your database |
| `Printer\PrinterTracker` | Records polls and dispatches printer events |
| `Printer\ReceiptPrinterFactory` | Creates a `Printer` for a printer that has polled |
| `Security\BasicAuthenticator` | Checks the user name and password a printer sends |
| `Security\CertificateGenerator` | Creates a private CA and https certificates signed by it |
| `Transport\CloudPrntQueueTransport` | A `PrinterTransportInterface` that **enqueues** the encoded receipt instead of pushing it — so a CloudPRNT printer behaves exactly like a socket/USB one |
| `Protocol\*` | Request/response value objects mirroring the CloudPRNT JSON/query formats |

## Usage (framework-agnostic)

Queue a receipt:

```php
$queue = new FilesystemPrintJobQueue('/var/cloudprnt');

$printer = new Printer(
    $settings,
    (new PrinterDriverFactory())->create(),
    new CloudPrntQueueTransport($queue, '00:11:62:aa:bb:cc'), // printer MAC
);

$printer->print($receipt); // job is queued, printed on the next poll
```

Serve the three endpoints (map to your framework's router):

```php
$server = new CloudPrntServer($queue);

// POST — printer polls
$response = $server->poll(PollRequest::fromArray(json_decode($body, true)));
// → respond with json_encode($response->toArray())

// GET ?uid=&type=&mac=&token= — printer downloads the job
$job = $server->getJob(new JobRequest($mac, $token, $type));
// → respond 404 when null, otherwise $job->payload with Content-Type $job->mediaType

// DELETE ?code=&mac=&token= — printer confirms the result
$server->confirmJob(new JobConfirmation($mac, $token, rawurldecode($code)));
// → respond 200
```

## Printers, job history and events

Pass any PSR-14 dispatcher to track printers and receive events:

```php
$queue = new EventDispatchingPrintJobQueue(new FilesystemPrintJobQueue('/var/cloudprnt'), $dispatcher);
$tracker = new PrinterTracker($printerRepository, $dispatcher); // your PrinterRepositoryInterface

$server = new CloudPrntServer($queue, $tracker);
```

| Event | When |
|---|---|
| `PrinterDetected` | an unknown printer polls for the first time |
| `PrinterIdentified` | a printer reported its type, media types or paper width |
| `PrinterPolled` | every poll (every few seconds: keep listeners cheap) |
| `PrinterStatusChanged` | the status code changed, e.g. `200 OK` → `410 Out of paper` |
| `PrinterConditionsChanged` | the conditions in the automatic status changed, e.g. the cover was opened |
| `PrinterStartedPrinting` / `PrinterFinishedPrinting` | the reported printing state changed between two polls |
| `JobQueued` | a job was enqueued |
| `JobDownloaded` | the printer downloaded a job (again on every re-download) |
| `JobPrinted` / `JobFailed` | the printer confirmed the result |

All events live in the `Event` namespace and are dispatched after the state is
saved. A failed job is not served again; to print it after all, enqueue
`$event->job->retry()`.

The bundled queues delete completed jobs. A custom `PrintJobQueueInterface` may
keep them as history; the Doctrine queue in
[`receipt-printer-cloudprnt-symfony`](https://github.com/LauLamanApps/receipt-printer-cloudprnt-symfony) does.

Ready-made HTTP endpoints ship with
[`laulamanapps/receipt-printer-cloudprnt-symfony`](https://github.com/LauLamanApps/receipt-printer-cloudprnt-symfony).

## Paper, cover and errors

Every poll carries the printer's automatic status (ASB). `CloudPrntPrinter`
reads it as a list of `PrinterCondition` (from `laulamanapps/receipt-printer`):

```php
$printer = $printerRepository->findByMac('00:11:62:aa:bb:cc');

foreach ($printer->getConditions() as $condition) {
    // PrinterCondition::PaperNearEnd, ::PaperEmpty, ::CoverOpen, ::Offline, ...
    $condition->stopsPrinting(); // false only for PaperNearEnd
}
```

| Condition | Meaning |
|---|---|
| `Offline` | the printer is offline, also when switched offline by hand |
| `CoverOpen` | the cover is open |
| `PaperEmpty` | the paper roll is empty |
| `PaperNearEnd` | the roll is almost empty; the printer still prints |
| `HeadOverheated` | the head is too hot and printing has stopped |
| `CutterError` | the auto-cutter failed |
| `MechanicalError` | a mechanical error, or a head thermistor error on some models |
| `UnrecoverableError` | the printer must be switched off and on, or repaired |

`getAsbStatus()` gives the decoded status (`AsbStatus` of
`laulamanapps/receipt-printer-driver-star-micronics`), with the raw bytes and the
drawer sensor (`isCompulsionSwitchClosed()`). Whether a closed switch means an
open drawer depends on the drawer. A status that cannot be read gives no
conditions.

In 1.3 `AsbStatus` and `PrinterCondition` were part of this package, in the
`CloudPrnt\Printer` namespace. Those names still work, and are removed in 2.0.

## Which model and paper width?

With a `PrinterTracker`, the server asks an idle printer for its type, accepted
media types and paper width, and stores the answers on `CloudPrntPrinter`.
`ReceiptPrinterFactory` picks the driver settings from them:

```php
$factory = new ReceiptPrinterFactory($queue);

$factory->create($printerRepository->findByMac('00:11:62:aa:bb:cc'))->print($receipt);
```

It throws `PrinterNotConfigured` when the model or paper width is unknown or
unsupported, or when the printer does not accept StarPRNT. Printers behind an
interface card (IFBD-HI01X/HI02X) report the card instead of the model. Set the
values yourself for those, or to overrule what a printer reports:

```php
$printer->configure('TSP650 II', PaperWidth::LARGE); // null: as reported
$printer->requestIdentification();                   // ask again on the next poll
$printerRepository->save($printer);
```

## Securing the endpoint

### User name and password

Enter a user name and password (at most 63 characters each) in the printer's
CloudPRNT settings and check them on all three requests:

```php
$authenticator = new BasicAuthenticator($username, $password);

if (!$authenticator->acceptsHeader($_SERVER['HTTP_AUTHORIZATION'] ?? null)) {
    // respond 401 with header "WWW-Authenticate: " . BasicAuthenticator::CHALLENGE
}
```

Use https as well, otherwise they can be read on the network. All printers share
these credentials, and a printer's MAC is whatever the client says it is.

### Custom CA certificate

Printers trust the usual public certificate authorities. For a server without
such a certificate, e.g. on a local network, create your own:

```php
$generator = new CertificateGenerator();            // needs ext-openssl
$authority = $generator->createAuthority();         // once; keep the private key secret
$server = $generator->createServerCertificate($authority, ['printers.example.com', '10.0.0.5']);
```

Install `$server->certificate` and `$server->privateKey` in the web server. In
the printer's web configuration open *CloudPRNT*, choose *Use custom
CA-Certificate set* as HTTPS trust level and upload `$authority->certificate`
(PEM). Reuse the authority when renewing the server certificate, so the printers
need no new upload.

## Printer setup

Enable CloudPRNT in the printer's web configuration (or the Star Quick Setup
Utility) and set the server URL to your endpoint, e.g.
`https://your-app.example/cloudprnt`. The printer polls that URL on the
configured interval.

## Tests

```bash
composer install
composer test
```

## License

[MIT](LICENSE)

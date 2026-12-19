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
| `PrinterPolled` | every poll (every few seconds: keep listeners cheap) |
| `PrinterStatusChanged` | the status code changed, e.g. `200 OK` → `410 Out of paper` |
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
[`laulamanapps/receipt-printer-cloudprnt-symfony`](https://github.com/LauLamanApps/receipt-printer-cloudprnt-symfony) and
[`laulamanapps/receipt-printer-laravel`](https://github.com/LauLamanApps/receipt-printer-laravel).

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

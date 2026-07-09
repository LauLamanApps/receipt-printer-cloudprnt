# LauLaman Receipt Printer — Star CloudPRNT

Framework-agnostic [Star CloudPRNT](https://star-m.jp/products/s_print/sdk/StarCloudPRNT/manual/en/index.html)
server for [`laulamanapps/receipt-printer`](../receipt-printer).

With CloudPRNT the printer *pulls* jobs from your server over http(s) instead of
your server pushing to the printer — ideal when the printer sits behind NAT or
far away from the application.

```
 app: $printer->print($receipt)  ──►  job queue
                                          ▲
 printer ── POST /cloudprnt (poll) ───────┤   "jobReady": true
 printer ── GET  /cloudprnt (download) ───┤   raw StarPRNT bytes
 printer ── DELETE /cloudprnt (confirm) ──┘   job removed
```

## Components

| Class | Role |
|---|---|
| `Server\CloudPrntServer` | Protocol logic: `poll()`, `getJob()`, `confirmJob()` |
| `Queue\PrintJobQueueInterface` | Job storage abstraction |
| `Queue\FilesystemPrintJobQueue` | One JSON file per job, FIFO per printer MAC |
| `Queue\Doctrine\DoctrinePrintJobQueue` | Database-backed queue (requires `doctrine/orm`); jobs live in the `cloudprnt_print_job` table mapped by `Queue\Doctrine\DoctrinePrintJob` |
| `Queue\InMemoryPrintJobQueue` | For tests |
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

Ready-made HTTP endpoints ship with
[`laulamanapps/receipt-printer-symfony-bundle`](../receipt-printer-symfony-bundle) and
[`laulamanapps/receipt-printer-laravel`](../receipt-printer-laravel).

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

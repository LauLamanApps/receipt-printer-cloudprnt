# Star CloudPRNT for Receipt Printer

A [Star CloudPRNT](https://star-m.jp/products/s_print/sdk/StarCloudPRNT/manual/en/index.html) server for
[`receipt-printer`](https://github.com/LauLamanApps/receipt-printer), without a framework. The printer collects its jobs from your server, so it can
be in any network. Only for Star printers: the printer itself must speak the protocol.

**[Full documentation](https://laulamanapps.github.io/receipt-printer/)** · [How it works](https://laulamanapps.github.io/receipt-printer/cloudprnt/) · [Plain PHP](https://laulamanapps.github.io/receipt-printer/cloudprnt/php/) · [Security](https://laulamanapps.github.io/receipt-printer/cloudprnt/security/)

## Installation

Using a framework? Install
[receipt-printer-cloudprnt-symfony](https://github.com/LauLamanApps/receipt-printer-cloudprnt-symfony) or
[receipt-printer-cloudprnt-laravel](https://github.com/LauLamanApps/receipt-printer-cloudprnt-laravel). They add the routes, a login, storage and
configuration. Otherwise:

```bash
composer require laulamanapps/receipt-printer-cloudprnt
```

## Quick reference

Print to the queue. The printer collects the job on its next poll:

```php
$queue = new FilesystemPrintJobQueue('/var/cloudprnt');
$printer = new Printer($settings, $driver, new CloudPrntQueueTransport($queue, '00:11:62:aa:bb:cc'));

$printer->print($receipt);
```

Answer the printer, which uses one URL with three methods:

| Method | Call | Answer |
|---|---|---|
| `POST` | `$server->poll(PollRequest::fromArray($json))` | `toArray()` as JSON |
| `GET` | `$server->getJob(new JobRequest($mac, $token, $type))` | `payload`, with `mediaType` as `Content-Type`; 404 for `null` |
| `DELETE` | `$server->confirmJob(new JobConfirmation($mac, $token, $code))` | 200 |

`$server` is `new CloudPrntServer($queue)`. The documentation has the
[complete script](https://laulamanapps.github.io/receipt-printer/cloudprnt/php/#answer-the-printer).

| Class | What it does |
|---|---|
| `Security\BasicAuthenticator` | Checks the [user name and password](https://laulamanapps.github.io/receipt-printer/cloudprnt/security/) of a printer. Without it, anyone who can reach the URL can download print jobs |
| `Security\CertificateGenerator` | Makes [certificates](https://laulamanapps.github.io/receipt-printer/cloudprnt/security/#https) for a server without a public one |
| `Printer\PrinterTracker` | Remembers [printers that poll](https://laulamanapps.github.io/receipt-printer/cloudprnt/printers-and-jobs/) and their status |
| `Printer\ReceiptPrinterFactory` | Prints to such a printer, with the model and paper width it reported |
| `Queue\EventDispatchingPrintJobQueue` | Sends [events](https://laulamanapps.github.io/receipt-printer/cloudprnt/events/) for jobs |
| `Queue\PrintJobQueueInterface`, `Printer\PrinterRepositoryInterface` | Implement them for your own storage |

## Tests

```bash
composer install
composer test
```

## License

[MIT](LICENSE)

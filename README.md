# Facturisimo pentru Laravel

Integrarea oficială [Facturisimo](https://www.facturisimo.ro) pentru Laravel 13: clientul API configurat din `.env`, webhook-urile ca
evenimente Laravel și `Http::fake()` în teste.

E construită peste [facturisimo-php](https://github.com/facturisimo/facturisimo-php): metodele, erorile și cheia de idempotență sunt
descrise în README-ul lui, iar câmpurile în [referința API](https://www.facturisimo.ro/docs/api).

> Versiunile `0.x` pot schimba interfața pachetului de la o versiune minoră la alta.

## Instalare

Laravel 13, PHP 8.3 sau mai nou.

```bash
composer require facturisimo/facturisimo-laravel
```

În `.env`, tokenul creat în Facturisimo din **Integrări → Clienți API**:

```dotenv
FACTURISIMO_TOKEN=fct_...
FACTURISIMO_WEBHOOK_SECRET=whsec_...   # doar dacă folosești webhooks
```

Opțional, fișierul de configurare (timeout, reîncercări, adresa webhook-ului):

```bash
php artisan vendor:publish --tag=facturisimo-config
```

## Emiterea unei facturi

> Facturile emise prin API sunt reale și pot pleca în eFactura. În teste, folosește `Http::fake()`.

Clientul se injectează oriunde. Emite dintr-un job, ca o întrerupere să nu piardă factura:

```php
use App\Models\Order;
use Facturisimo\Exception\FacturisimoException;
use Facturisimo\Facturisimo;
use Facturisimo\PaymentMethod;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\FailOnException;

class IssueOrderInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public Order $order) {}

    /**
     * Datele greșite nu se reiau; rețeaua, limitele și erorile serviciului se reiau după $backoff.
     */
    public function middleware(): array
    {
        return [new FailOnException(fn ($e) => $e instanceof FacturisimoException && ! $e->isRetryable())];
    }

    public function handle(Facturisimo $facturisimo): void
    {
        if ($this->order->invoice_id !== null) {
            return;
        }

        $invoice = $facturisimo->invoices->create([
            'issue_date' => $this->order->paid_at->toDateString(),
            'currency' => 'RON',
            'payment_method' => PaymentMethod::CARD,
            'payment_reference' => $this->order->transaction_id,
            'customer' => [
                'type' => 'person',
                'name' => $this->order->customer_name,
                'country_code' => 'RO',
                'county' => $this->order->county,
                'city' => $this->order->city,
                'street' => $this->order->street,
            ],
            'lines' => $this->order->items->map(fn ($item) => [
                'name' => $item->name,
                'unit_code' => 'H87',
                'quantity' => (string) $item->quantity,
                'unit_price' => (string) $item->price,
            ])->all(),
            'external_user_id' => (string) $this->order->user_id,
            'external_reference' => (string) $this->order->id,
        ], idempotencyKey: "order-{$this->order->id}");

        $this->order->update(['invoice_id' => $invoice->id, 'invoice_number' => $invoice->fullNumber]);
    }
}
```

- **Cheia de idempotență** e legată de comandă, deci o reluare a jobului întoarce factura deja emisă, nu emite alta. Facturisimo o ține
  24 de ore: la o reluare mai târzie, caută întâi factura după `external_reference`.
- **Datele trimise trebuie să fie aceleași la fiecare încercare.** De aceea `issue_date` vine din comandă, nu din `now()`.
- Sumele sunt string-uri; un `float` e refuzat.

## PDF-ul, pentru utilizatorul tău

```php
use App\Models\Order;
use Facturisimo\DownloadRequester;
use Facturisimo\Facturisimo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

public function invoice(Request $request, Order $order, Facturisimo $facturisimo)
{
    Gate::authorize('view', $order);

    $pdf = $facturisimo->invoices->pdf($order->invoice_id, DownloadRequester::CUSTOMER, (string) $request->user()->id);

    return response()->streamDownload(fn () => print($pdf->contents), $pdf->filename, ['Content-Type' => 'application/pdf']);
}
```

## Webhooks

1. În Facturisimo, la clientul API, configurează webhook-ul cu adresa `https://domeniul-tau.ro/facturisimo/webhook`.
2. Pune secretul afișat în `FACTURISIMO_WEBHOOK_SECRET`. Ruta există doar când secretul e setat; după ce îl schimbi, refă cache-ul de
   configurare și de rute (`php artisan optimize`).
3. Ascultă evenimentele:

```php
use App\Models\Order;
use Facturisimo\EfacturaStatus;
use Facturisimo\Laravel\Events\InvoiceEfacturaStatusChanged;
use Illuminate\Contracts\Queue\ShouldQueue;

class UpdateOrderInvoiceStatus implements ShouldQueue
{
    public function handle(InvoiceEfacturaStatusChanged $event): void
    {
        Order::where('invoice_id', $event->invoice->id)->update(['efactura_status' => $event->status]);

        if ($event->status === EfacturaStatus::REJECTED) {
            // $event->errors: motivele ANAF
        }
    }
}
```

| Eveniment (`Facturisimo\Laravel\Events\…`) | Când |
|---|---|
| `InvoiceEfacturaStatusChanged` | s-a schimbat starea eFactura: trimisă, validată, respinsă, eșuată |
| `InvoicePaymentStatusChanged` | s-a schimbat starea încasării |
| `InvoiceStornoed` | factura a fost stornată, total sau parțial |
| `InvoiceUpdated` | factura a fost editată în Facturisimo |
| `SupplierInvoiceReceived` | firma a primit o factură de la un furnizor |
| `WebhookReceived` | la orice webhook, pe lângă evenimentul lui (și la cel de test) |

Pachetul verifică semnătura și procesează fiecare eveniment o singură dată (ține minte id-ul în cache-ul implicit al aplicației, care trebuie
să fie comun tuturor serverelor). Dacă un listener aruncă o excepție, Facturisimo retrimite evenimentul și rulează din nou toți
listenerii lui. Pune-i în coadă (`ShouldQueue`): răspunsul trebuie să plece în 10 secunde. Evenimentele pot ajunge în altă ordine:
compară `$event->webhook->createdAt`.

## În teste

Cererile trec prin clientul HTTP al Laravel, deci `Http::fake()` le prinde:

```php
Http::preventStrayRequests();
Http::fake(['www.facturisimo.ro/api/v1/invoices' => Http::response($exampleInvoice, 201)]);

// …

Http::assertSent(fn ($request) => $request->hasHeader('Idempotency-Key', 'order-1907'));
```

Exemple de răspunsuri complete sunt în [referința API](https://www.facturisimo.ro/docs/api).

## Mai multe firme

Un token aparține unei singure firme. Pentru altă firmă, creează un client cu tokenul ei:

```php
use Facturisimo\Facturisimo;
use Facturisimo\Laravel\Http\LaravelHttpClient;

$facturisimo = new Facturisimo($company->facturisimo_token, httpClient: app(LaravelHttpClient::class));
```

Ruta de webhook folosește un singur secret, deci un singur client API; pentru celelalte, verifică cererea cu `Facturisimo\Webhook::verify()`
într-o rută a ta.

## Securitate

Ai găsit o vulnerabilitate? Vezi [SECURITY.md](SECURITY.md).

## Licență

[MIT](LICENSE)

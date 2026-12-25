# Webhooks Facturisimo

Facturisimo poate apela aplicația ta (clientul API) când se schimbă ceva important la **facturile emise de acel
client API** (validare/respingere ANAF, încasare, stornare, modificări făcute din interfața Facturisimo) și când firma
primește o factură nouă de la un furnizor. Astfel nu mai e nevoie să interoghezi periodic API-ul.

## Configurare

În Facturisimo: **Integrări → Clienți API → Configurează webhook** (doar Owner-ul firmei).

- **URL**: doar `https://`, port 443, pe un nume de domeniu care rezolvă la o adresă IP publică. Adresele private,
  loopback, link-local (inclusiv `169.254.169.254`), rezervate și echivalentele IPv6 sunt refuzate, atât la salvare,
  cât și la fiecare trimitere. Un nume de domeniu scris cu punct la final (`exemplu.ro.`) e refuzat.
- **Evenimente**: alegi ce primești (lista de mai jos).
- **Secretul** (`whsec_…`) se afișează **o singură dată**, la prima salvare și după fiecare rotire („Rotește
  secretul”). Secretul vechi nu mai e valabil din momentul rotirii: actualizează aplicația imediat.
- **Trimite un eveniment de test** trimite un eveniment `webhook.test` și arată imediat rezultatul (cel mult 5 pe minut).
- Evenimentele `invoice.*` pleacă doar cât clientul API are cel puțin un token valabil cu `invoices:read`: după ce
  îi revoci toți tokenii (sau expiră), nu mai primește nimic, nici livrările care așteptau o reîncercare.
- Jurnalul livrărilor (ultimele 10) e pe aceeași pagină.

## Evenimente

| `type` | Când | `data` (pe lângă `invoice`) |
|---|---|---|
| `invoice.efactura_status_changed` | Starea eFactura se schimbă (trimisă, validată, respinsă, eșuată, revenită în `pending` după editare) | `previous_status`, `status`, `errors` (listă de mesaje pentru `rejected` / `failed`, altfel `null`) |
| `invoice.payment_status_changed` | Starea încasării se schimbă (`unpaid`, `partially_paid`, `paid`) după o încasare adăugată/ștearsă sau o editare a totalului. Nu se trimite pentru încasarea automată cu cardul de la emitere. | `previous_status`, `status` |
| `invoice.stornoed` | Factura a fost stornată (total sau parțial) | `partial` (bool), `storno_invoice` (factura storno, același format ca `invoice`) |
| `invoice.updated` | Factura a fost editată | `changed_fields` (numele câmpurilor schimbate) |
| `supplier_invoice.received` | Firma a primit în SPV o factură nouă de la un furnizor și Facturisimo a descărcat-o (o factură al cărei XML nu a putut fi citit se anunță abia când devine citibilă). Pleacă la **fiecare** client API al firmei abonat la eveniment care are cel puțin un token valabil cu `supplier_invoices:read`. | `supplier_invoice` (același format ca `GET /supplier-invoices/{id}`); fără `invoice` |
| `webhook.test` | La cerere, din pagina clientului API | `api_client` (`id`, `name`); fără `invoice` |

Facturile storno ale facturilor tale trimit și ele evenimente (de exemplu `invoice.efactura_status_changed`), chiar dacă
stornarea a fost făcută din interfața Facturisimo: `data.invoice` are atunci `type: "storno"` și un `id` pe care aplicația
ta poate să nu-l cunoască încă; `original_invoice_id` e factura inițială.

`invoice.updated` **nu** se trimite pentru modificările făcute chiar de clientul tău
API (ecoul propriei cereri): doar pentru cele făcute din interfața Facturisimo (sau de alt client API al firmei).
Celelalte evenimente se trimit indiferent cine a făcut schimbarea.

## Cererea

```
POST <URL-ul tău>
Content-Type: application/json
User-Agent: Facturisimo-Webhooks/1.0
Facturisimo-Event-Id: 0193b0a4-6f1e-7c3a-9d52-1f8e2b7c4a10
Facturisimo-Event-Type: invoice.efactura_status_changed
Facturisimo-Signature: t=1764770400,v1=5f0c…e9
```

```json
{
  "id": "0193b0a4-6f1e-7c3a-9d52-1f8e2b7c4a10",
  "type": "invoice.efactura_status_changed",
  "created_at": "2026-12-03T10:00:00+02:00",
  "data": {
    "invoice": { "id": "…", "full_number": "ACO-0042", "efactura_status": "rejected", "…": "…" },
    "previous_status": "uploaded",
    "status": "rejected",
    "errors": ["E: [BR-RO-110] …"]
  }
}
```

`data.invoice` are exact formatul răspunsului `GET /api/v1/invoices/{id}`, cu starea **din momentul evenimentului**.
`id` (= `Facturisimo-Event-Id`) e același la toate reîncercările aceluiași eveniment.

## Verificarea semnăturii

`Facturisimo-Signature: t=<timestamp Unix>,v1=<semnătură>`, unde

```
semnătură = hex( HMAC-SHA256( secret, "<timestamp>.<corpul brut al cererii>" ) )
```

Semnătura se calculează la fiecare încercare (timestamp nou). Verific-o pe **corpul brut**, înainte de a-l decoda,
compară în timp constant și refuză timestamp-urile mai vechi de 5 minute (anti-replay). Exemplu PHP:

```php
<?php

function verifyFacturisimoWebhook(string $payload, string $signatureHeader, string $secret, int $toleranceSeconds = 300): bool
{
    $timestamp = null;
    $signatures = [];

    foreach (explode(',', $signatureHeader) as $part) {
        [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

        if ($key === 't' && ctype_digit($value)) {
            $timestamp = (int) $value;
        } elseif ($key === 'v1') {
            $signatures[] = $value;
        }
    }

    if ($timestamp === null || abs(time() - $timestamp) > $toleranceSeconds) {
        return false; // lipsă sau prea vechi: posibil replay
    }

    $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

    foreach ($signatures as $signature) {
        if (hash_equals($expected, $signature)) {
            return true;
        }
    }

    return false;
}

$payload = file_get_contents('php://input');           // corpul brut, nu json_decode + json_encode
$header = $_SERVER['HTTP_FACTURISIMO_SIGNATURE'] ?? '';

if (! verifyFacturisimoWebhook($payload, $header, getenv('FACTURISIMO_WEBHOOK_SECRET'))) {
    http_response_code(400);
    exit;
}

$event = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
// Deduplică după $event['id'] (o livrare poate ajunge de două ori), apoi răspunde repede cu 2xx.
http_response_code(204);
```

Laravel: `$request->getContent()` e corpul brut, `$request->header('Facturisimo-Signature')` headerul.

## Livrare și reîncercări

- **Succes = orice răspuns `2xx`**, în cel mult 10 secunde (conectare: 5 s). Răspunde repede și procesează în fundal.
- **Redirect-urile nu se urmează**: un `3xx` e eșec.
- La eșec (alt status, timeout, conexiune refuzată, URL refuzat), Facturisimo reîncearcă după **1 min, 5 min, 30 min,
  2 h, 12 h**; după a șasea încercare eșuată livrarea e abandonată. Evenimentul de test are o singură încercare.
- **Ordinea nu e garantată** (reîncercările pot ajunge după evenimente mai noi). Folosește `created_at` și starea din
  payload (ex. `data.invoice.efactura_status`) și ignoră un eveniment mai vechi decât ce ai deja; la nevoie,
  citește starea curentă cu `GET /api/v1/invoices/{id}`.
- **Livrare „cel puțin o dată”**: același eveniment poate ajunge de mai multe ori; deduplică după `id`.
- **Dezactivare automată**: dacă livrările eșuează fără întrerupere timp de **3 zile**, webhook-ul se oprește, livrările
  în așteptare sunt abandonate și Owner-ul firmei primește un mail. Îl repornești salvând din nou webhook-ul (după ce
  ai reparat aplicația). Evenimentele din perioada opririi nu se mai trimit: citește starea facturilor prin API.
- Un client API dezactivat sau un webhook șters nu mai primește nimic.

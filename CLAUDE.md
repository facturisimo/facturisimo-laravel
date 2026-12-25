# facturisimo-laravel — CLAUDE.md

Integrarea oficială Facturisimo pentru Laravel (`facturisimo/facturisimo-laravel`, namespace `Facturisimo\Laravel\`), peste
`facturisimo/facturisimo-php`. E un pachet **public**, instalat cu Composer în aplicațiile altora.

## Reguli

- **Totul aici e public** (cod, teste, acest fișier, istoricul git): fără tokenuri sau date reale, fără numele aplicațiilor care îl
  folosesc, fără detalii interne ale aplicației Facturisimo.
- **Doar ce ține de Laravel.** Endpoint-uri, câmpuri, erori, semnături: în `facturisimo-php`, niciodată copiate aici.
- **Laravel 13+, PHP 8.3+.** Fără cod pentru versiuni mai vechi. Ce oferă Laravel nu se rescrie (ex. reluarea joburilor =
  `FailOnException` + `$backoff`, descris în README).
- `declare(strict_types=1)`, clase `final readonly` unde se poate, PHPStan `max` (Larastan) fără baseline. Codul și PHPDoc-ul în engleză,
  README-ul în română („tu”).
- Commit, push, tag și publicare: doar utilizatorul.

## Structura

| | |
|---|---|
| `src/FacturisimoServiceProvider.php` | configurarea, clientul `Facturisimo` ca singleton, ruta de webhook (doar cu secretul setat) |
| `src/Http/LaravelHttpClient.php` | client PSR-18 peste clientul HTTP Laravel, ca `Http::fake()` să meargă; fără redirect-uri |
| `src/Http/WebhookController.php` | semnătura, o singură procesare per eveniment (cache), trimiterea evenimentelor |
| `src/WebhookEvents.php` | tipul webhook-ului → clasa din `src/Events/` |

Webhook-ul răspunde 204 (procesat, și la repetare), 400 (semnătură), 409 (încă în lucru), 500 (un listener a eșuat: cheia din cache se șterge,
deci următoarea încercare îi rulează din nou).

## Când se schimbă API-ul

1. Întâi se adaptează `facturisimo-php`.
2. Copiază contractul nou în `tests/Fixtures/contract/` și actualizează dependențele. `WebhookTest` pică dacă apare un tip de webhook fără
   eveniment Laravel.
3. Un webhook nou = clasă în `src/Events/` + caz în `WebhookEvents` + rând în `WebhookTest::types()` și în tabelul din README. Un câmp nou în
   `data`-ul unui webhook = proprietate nouă, la final, în clasa lui.
4. Endpoint-urile și câmpurile noi ajung aici prin `facturisimo-php`: verifici doar exemplele din README.
5. Dacă versiunea nouă a lui `facturisimo-php` iese din `^0.2`, schimbi constrângerea din `composer.json`.
6. Spune în raport ce fel de versiune cere schimbarea (patch / minor / major; în `0.x`, o schimbare incompatibilă = minor).

## Comenzi

În `composer.json`: `lint`, `fix`, `analyse`, `test`, `check`. Testele (Orchestra Testbench) nu fac cereri reale
(`Http::preventStrayRequests()`). `composer.lock` nu intră în git.

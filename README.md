<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/banner-dark.png">
  <img alt="QR Redirect — link brevi con redirect e conteggio delle aperture" src=".github/assets/banner-light.png">
</picture>

<p align="center">
  <img alt="Release 1.0.0" src="https://img.shields.io/badge/release-1.0.0-9c5d00">
  <img alt="WordPress 6.6+" src="https://img.shields.io/badge/WordPress-6.6%2B-9c5d00">
  <img alt="PHP 8.3+" src="https://img.shields.io/badge/PHP-8.3%2B-9c5d00">
  <img alt="License GPL-2.0-or-later" src="https://img.shields.io/badge/license-GPL--2.0--or--later-9c5d00">
</p>

# QR Redirect

**Link brevi sul tuo dominio, con redirect e conteggio delle aperture.** `tuosito.it/qr` porta
dove decidi tu, e puoi cambiare destinazione quando vuoi, anche dopo aver stampato il QR. Ogni
apertura è contata in forma anonima: niente cookie, niente IP salvati, nessun banner.

Il primo uso è il QR sul retro dei biglietti da visita (`HTTPS://FRASCELLA.DEV/QR`); poi i QR
su menu, volantini e vetrine dei clienti.

## Cosa fa

- **Link brevi** con destinazione, codice di redirect (302, 307 o 301), parametri UTM, stato
  attivo/disattivato, nota. `/QR`, `/Qr` e `/qr` sono lo stesso link.
- **Risponde prima di WordPress**: su `init` a priorità 0, prima che Polylang scelga la lingua
  e prima di `redirect_canonical`. Il redirect parte subito, l'apertura si registra dopo
  (circa 10 ms lato PHP sul WordPress di sviluppo, contro i 38 della home).
- **Aperture anonime**: famiglia di dispositivo, sistema e browser, dominio di provenienza,
  lingua, paese (se lo fornisce il proxy), `?src=` per distinguere più QR verso lo stesso link.
- **Anteprime e bot a parte**: WhatsApp, Telegram, Facebook, LinkedIn, Slack, Discord, motori
  di ricerca, prefetch del browser, `curl` e simili sono registrati ma contati a parte.
- **Doppie aperture**: due aperture dello stesso visitatore entro 30 secondi valgono una (le
  fotocamere a volte aprono due volte lo stesso QR).
- **Statistiche** per link e globali: 7 giorni, 30 giorni, 12 mesi o un periodo a scelta;
  grafico giornaliero di aperture e visitatori unici; ripartizioni; esportazione CSV.
- **Il QR, pronto per la stampa**: SVG vettoriale pulito (moduli uniti in un solo tracciato, o
  punti; angoli quadrati o arrotondati), PNG da 1024 px, correzione d'errore L/M/Q/H, indirizzo
  in maiuscolo per una griglia più piccola, colori, inversione, margine, controllo del contrasto
  e della dimensione del modulo in mm.
- **Integrazioni**: hook PHP, webhook firmato, API REST, WP-CLI, tre strumenti per Concierge.

## Requisiti

- WordPress 6.6 o superiore (provato fino a 7.1).
- PHP 8.3 o superiore (provato anche su 8.4). L'estensione GD serve solo per il PNG.
- Un sito singolo: in v1 il plugin non si attiva per tutta la rete di un multisito.
- Funziona con Polylang, Elementor ed Elementor Pro attivi.

## Installazione

1. Scarica `qr-redirect-<versione>.zip` dalla release (contiene già la libreria QR, prefissata).
2. *Plugin → Aggiungi nuovo → Carica plugin*, poi attiva.
3. L'attivazione crea le due tabelle, dà all'amministratore le capability
   `qr_redirect_manage_links` e `qr_redirect_view_stats` e pianifica il lavoro giornaliero.

Il primo link si crea da *QR Redirect → Aggiungi link*, oppure:

```sh
wp qr-redirect link create qr https://frascella.dev/ \
  --utm_source=biglietto --utm_medium=qr --utm_campaign=cinetico \
  --note="QR sul retro dei biglietti Cinetico (5 fotogrammi), stampati dic. 2026"
wp qr-redirect qr qr --format=svg --ecc=q --out=qr.svg
```

## Impostazioni

| Impostazione | Predefinito | Note |
|---|---|---|
| Prefisso | nessuno | Vuoto: i link stanno a `/slug`, accanto alle pagine, e si intercettano solo percorsi di un segmento che sono uno slug registrato. Con un prefisso (`go`) stanno a `/go/slug` e tutto ciò che inizia con il prefisso è del plugin. |
| Codice per i nuovi link | 302 | 301 solo con l'avviso: i browser lo memorizzano, le aperture successive non passano dal sito. |
| Link con il prefisso della lingua | no | Con Polylang: `/en/qr` apre lo stesso link di `/qr`. |
| Indirizzo di ripiego | vuoto | Dove porta un link disattivato (e, con un prefisso, uno sconosciuto). Senza prefisso uno slug sconosciuto è una pagina del sito: resta a WordPress. Vuoto: il normale 404. |
| Header dell'IP reale | vuoto | Dietro Cloudflare: `CF-Connecting-IP`. Mai un header di default, per evitare lo spoofing. |
| Header del paese | `CF-IPCountry` | Due lettere messe dal proxy. Vuoto: nessun paese. |
| Escludi le aperture automatiche | sì | Restano registrate e contate a parte. |
| Conservazione | 13 mesi | Pulizia giornaliera, a blocchi di 5.000 righe. |
| Webhook | vuoto | URL e segreto: vedi [Hook](#hook). |
| Elimina i dati alla disinstallazione | no | Spento: eliminare il plugin lascia link e statistiche, così i QR stampati tornano a funzionare dopo una reinstallazione. |

**Conflitti con le pagine.** Senza prefisso, uno slug non può coincidere con lo slug di un
articolo, una pagina, un tipo di contenuto pubblico o un termine (in qualsiasi lingua), né con un
percorso di WordPress (`wp-admin`, `wp-json`, `feed`, `sitemap.xml`, `robots.txt`…) o un codice
lingua di Polylang. L'editor lo controlla mentre scrivi. Al contrario, se pubblichi una pagina con
lo slug di un link, l'editor a blocchi (e quello classico) mostra un avviso: il link risponde per
primo.

**Permessi.** `qr_redirect_manage_links` crea e modifica i link e le impostazioni.
`qr_redirect_view_stats` vede elenco e statistiche in sola lettura: assegnala al ruolo di un
cliente (con un plugin di ruoli, o `wp cap add <ruolo> qr_redirect_view_stats`) e vedrà le
scansioni senza poter cambiare le destinazioni.

## Se usi una cache

Il plugin invia `Cache-Control: no-store, no-cache, must-revalidate, max-age=0`, `Pragma:
no-cache`, definisce `DONOTCACHEPAGE` e chiama l'interruttore di LiteSpeed Cache. Basta per i
plugin che rispettano questi segnali, ma una cache davanti a WordPress (Cloudflare con *Cache
Everything* o APO, Varnish, la cache dell'hosting) può servire un redirect vecchio: il cambio di
destinazione non arriva e l'apertura non si conta. Aggiungi un'esclusione per ogni link (o per
il prefisso, se lo usi):

- **WP Rocket**: *Impostazioni → WP Rocket → Avanzate → Non memorizzare mai nella cache questi URL*:
  `/qr` (uno per riga) oppure `/go/(.*)`.
- **LiteSpeed Cache**: *LiteSpeed Cache → Cache → Escludi → Non memorizzare questi URI*:
  `/qr$` oppure `/go/`.
- **W3 Total Cache**: *Performance → Page Cache → Advanced → Never cache the following pages*:
  `/qr` oppure `/go/*`.
- **WP Super Cache**: *Impostazioni → WP Super Cache → Avanzate → Stringhe URL rifiutate*: `/qr`.
- **Cloudflare**: *Caching → Cache Rules → Create rule*, azione **Bypass cache**, con
  un'espressione che ignori le maiuscole, perché il QR stampato può essere `/QR`:
  ```
  (lower(http.request.uri.path) in {"/qr" "/qr/"})
  ```
  oppure, con un prefisso: `(starts_with(lower(http.request.uri.path), "/go/"))`.

Poi apri *QR Redirect → Impostazioni → Verifica della cache → Verifica*: il plugin apre uno dei
link come un visitatore e controlla codice, `Location` e header. Se la risposta arriva da una
cache, te lo dice (e quella richiesta non viene contata).

## Privacy

Il plugin non richiede il banner dei cookie:

- nessun cookie, nessun localStorage, nessuno script nel sito pubblico;
- l'IP non viene mai salvato: si accorcia (IPv4 all'ultimo ottetto a 0, IPv6 al /48) e serve
  solo a calcolare `visitor_hash = HMAC-SHA256(ip_accorciato + "|" + user_agent, sale_del_giorno)`;
- il sale è generato con `random_bytes`, vale un giorno (del fuso del sito) e quello del giorno
  prima viene cancellato: lo stesso visitatore non è collegabile tra giorni diversi, e "visitatori
  unici" ha senso solo dentro un giorno;
- del referrer si tiene solo il dominio; della lingua solo il codice (`it`); il paese solo se lo
  mette il proxy;
- le aperture più vecchie della conservazione (13 mesi) si cancellano ogni giorno.

In *Impostazioni → Privacy → Guida alla policy* trovi il testo suggerito per l'informativa, in
italiano e in inglese (segue la lingua del sito).

**Esportazione e cancellazione dei dati personali.** Il plugin non registra un exporter né un
eraser perché non ha dati riconducibili a una persona: nessun account, nessuna email, nessun IP,
e un hash che cambia ogni giorno con un sale che poi sparisce. Non c'è niente da trovare con
l'email di qualcuno.

## Hook

```php
// Subito prima del redirect.
do_action( 'qr_redirect_before_redirect', array $link, string $target );

// La destinazione finale. Deve restare un URL http(s), altrimenti vale quella non filtrata.
apply_filters( 'qr_redirect_target_url', string $target, array $link, array $request );

// Se un'apertura viene da un programma. $headers con i nomi in minuscolo.
apply_filters( 'qr_redirect_is_bot', bool $is_bot, string $user_agent, array $headers );

// Dopo la scrittura di un'apertura, con i dati già anonimi.
do_action( 'qr_redirect_hit_logged', array $hit, array $link );

do_action( 'qr_redirect_link_saved', array $link, bool $is_new );
do_action( 'qr_redirect_link_deleted', int $link_id );

// I codici lingua che possono aprire un indirizzo (/en/…): Polylang, o un altro plugin.
apply_filters( 'qr_redirect_language_slugs', array $slugs );

// L'indirizzo che la verifica della cache richiede (una copia locale dietro Docker).
apply_filters( 'qr_redirect_loopback_url', string $url );
```

Esempio: collegare le aperture al tuo sistema di analytics senza toccare il plugin.

```php
add_action( 'qr_redirect_hit_logged', function ( array $hit, array $link ) {
    if ( ! $hit['is_bot'] && ! $hit['is_repeat'] ) {
        my_analytics_event( 'qr_open', [ 'link' => $link['slug'], 'src' => $hit['src'] ] );
    }
}, 10, 2 );
```

### Webhook

Con un indirizzo nelle impostazioni, dopo ogni apertura umana contata (non le ripetute) parte
un `POST` JSON non bloccante (timeout 1 s, nessun nuovo tentativo):

```json
{ "event": "qr_redirect.hit",
  "hit": { "link_id": 1, "hit_at": "2026-12-04 10:48:00", "visitor_hash": "…", "is_bot": false,
           "is_repeat": false, "device": "mobile", "os": "iOS", "browser": "Safari",
           "referrer_host": null, "country": "IT", "lang": "it", "src": "card", "id": 42 },
  "link": { "id": 1, "slug": "qr", "target_url": "https://frascella.dev/" } }
```

Con un segreto, l'header `X-QR-Redirect-Signature: sha256=<HMAC-SHA256 del corpo>` permette di
verificare che arrivi dal sito.

### API REST (`qr-redirect/v1`)

| Metodo | Percorso | Capability |
|---|---|---|
| `GET`, `POST` | `/links` (`?search=&status=active\|inactive&page=&per_page=`) | view_stats / manage_links |
| `GET`, `PATCH`, `DELETE` | `/links/{id}` | view_stats / manage_links |
| `POST` | `/links/bulk` (`action`: activate, deactivate, delete; `ids`) | manage_links |
| `GET` | `/links/{id}/stats?from=&to=&group=day\|week\|month` | view_stats |
| `GET` | `/stats?from=&to=` | view_stats |
| `GET` | `/stats/export?from=&to=&link=` (CSV, senza `visitor_hash`) | view_stats |
| `GET` | `/links/{id}/qr?format=svg\|png&ecc=q&style=dots&finder=rounded&fg=&bg=&invert=1&margin=4&upper=1&src=` | view_stats |
| `POST` | `/qr/preview`, `GET /slug-check`, `GET`/`POST /settings`, `POST /settings/verify` | manage_links |

Autenticazione di WordPress: cookie con nonce `wp_rest` (l'admin), oppure password per le
applicazioni:

```sh
curl -u utente:"xxxx xxxx xxxx xxxx" https://frascella.dev/wp-json/qr-redirect/v1/stats?from=2026-12-01
```

### WP-CLI

```sh
wp qr-redirect link list|get|create|update|delete|activate|deactivate
wp qr-redirect stats <slug|all> [--from=] [--to=] [--format=table|csv|json]
wp qr-redirect qr <slug> --format=svg --ecc=q --style=dots --out=qr.svg
wp qr-redirect purge [--older-than=<mesi>]
```

### Concierge

Con WordPress 6.9+ il plugin registra tre *abilities* pubbliche: `qr-redirect/create-link`,
`qr-redirect/update-target` e `qr-redirect/get-stats`. Concierge le mostra in *Concierge →
Strumenti*, nel modulo «Abilità di altri plugin»: il modulo è spento di default, e ogni strumento
va acceso a mano. Da lì un assistente può creare un link, cambiarne la destinazione e leggere le
statistiche, con i permessi dell'utente collegato.

## La libreria QR e le licenze

- [chillerlan/php-qrcode](https://github.com/chillerlan/php-qrcode) **5.0.5**, con la sua
  dipendenza chillerlan/php-settings-container 3.3.0: doppia licenza **MIT o Apache-2.0**; il
  plugin la usa sotto **MIT**, compatibile con la GPL-2.0-or-later. Serve solo a calcolare la
  griglia; SVG e PNG li disegna il plugin.
- È nella cartella `lib/`, prefissata con [Strauss](https://github.com/BrianHenryIE/strauss)
  (`QrRedirect\Vendor\chillerlan\…`), così un altro plugin con la stessa libreria non va in
  conflitto. `composer install` la rigenera.
- Nei test (non nello zip): [khanamiryan/qrcode-detector-decoder](https://github.com/khanamiryan/php-qrcode-detector-decoder)
  (MIT), un port di ZXing, rilegge ogni QR generato.

## Sviluppo

```sh
composer install              # strumenti, e la libreria QR prefissata in lib/
npm install && npm run build  # l'app di amministrazione (src/ → build/)
bin/test                      # PHPUnit nel WordPress Docker del workspace (../../dev)
QR_REDIRECT_TEST_PLUGINS=polylang/polylang.php bin/test   # anche con Polylang
vendor/bin/phpcs && vendor/bin/phpstan analyse
bin/make-i18n.sh              # .pot, .mo e JSON delle traduzioni
bin/build-zip.sh              # dist/qr-redirect-<versione>.zip
bin/release.sh                # tag, push e release su GitHub
```

La suite (172 test) copre la corrispondenza degli slug (maiuscole, slash, query, sottocartella,
prefisso, lingua), codici e header, la composizione della destinazione, bot, prefetch e `HEAD`,
l'anonimizzazione, il sale giornaliero, la deduplicazione, il limite di scrittura, la pulizia, i
conflitti di slug (anche con Polylang), capability e nonce delle rotte REST, e la decodifica di
ogni QR per ogni combinazione di correzione d'errore, stile e inversione. La checklist manuale
è in [`docs/manual-testing.md`](docs/manual-testing.md).

## Design

L'icona (un riquadro d'angolo del QR da cui parte una freccia) e il suo caso di studio sono in
[`docs/icon.md`](docs/icon.md). L'amministrazione è quella degli altri plugin (Concierge, Agenda,
Chiaro, Postino), nell'ocra dell'icona.

<p align="center"><img alt="Costruzione dell'icona" src="docs/case-study/04-construction.png" width="420"></p>

## Licenza

GPL-2.0-or-later. © Emanuele Frascella.

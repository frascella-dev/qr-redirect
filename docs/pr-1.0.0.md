# QR Redirect 1.0.0

Link brevi sul dominio del sito (`/qr`) con redirect a una destinazione modificabile, conteggio
anonimo delle aperture e generazione del QR per la stampa. Implementa la specifica v1 per intero;
le scelte dove la specifica lasciava spazio sono in fondo.

## Convenzioni dei plugin di riferimento (punto 7.1)

Letti: **Concierge 1.1.0** (il più recente, che nella 1.1.0 ha già allineato la sua admin agli
altri), **Agenda 1.2.2**, **Chiaro 1.1.0**, **Postino 0.5.1**, e il plugin del sito frascella.dev
(stessa app React). Non esiste una libreria admin condivisa: ogni plugin ha la sua copia di
`components.js`, `api.js` e `admin.scss`. QR Redirect segue Concierge e ne adatta la copia.

Differenze trovate tra i plugin:

| Aspetto | Agenda / Chiaro / Postino | Concierge (seguito) |
|---|---|---|
| Codice PHP | file procedurali in `includes/` (`admin-app.php`, `rest-admin-*.php`), funzioni prefissate | classi con namespace (`Concierge\…`), autoloader proprio, nessun Composer a runtime |
| Capability | proprie (`agenda_view_requests`, `chiaro_edit`…) in Agenda e Chiaro; `manage_options`/`edit_posts` in Postino | `manage_options` |
| Menu | posizione 25 (Agenda), 26 (Chiaro), icona SVG o dashicon | 81, icona da `assets/menu-icon.svg` |
| Dipendenze runtime | Action Scheduler in `lib/` via composer/installers (non prefissato) | nessuna |
| Strumenti | solo PHPCS, test e2e Playwright | PHPCS, PHPStan livello 6, PHPUnit con la suite di WordPress, matrice CI |
| Requisiti | WP 6.6, PHP 8.1 | WP 6.9, PHP 8.1 |
| Admin | stessa struttura: una pagina WP per sezione con la stessa app React (`data-view`), intestazione con icona e schede, card, filtri a pillola, tabelle proprie (niente `WP_List_Table`), impostazioni con sezioni laterali e un solo Salva, modali invece di `confirm()`, avviso se esci con modifiche non salvate, salvataggio via REST con nonce `wp_rest` | uguale |

Ripreso da Concierge: struttura dei file e del bootstrap, `Settings` con sanitizzazione per tipo,
`Installer` con versione dello schema, app admin (header, schede, card, `Sections`, `Pager`,
`Copy`, filtri, tabelle, badge, stili dei campi), `bin/test`, `bin/build-zip.sh`,
`bin/make-i18n.sh`, `bin/release.sh`, CI. Capability proprie come Agenda e Chiaro (lo chiede la
specifica). Kit icona/banner come tutti i fratelli.

Scostamenti dai fratelli, voluti:
- **README in italiano** (lo chiede la specifica; gli altri sono in inglese).
- **PHP 8.3+, WP 6.6+** (dalla specifica).
- **Libreria QR in `lib/`, prefissata con Strauss**: la specifica dice "vendor incluso e
  prefissato"; i fratelli tengono le dipendenze runtime in `lib/` e `vendor/` solo per gli
  strumenti di sviluppo, quindi ho seguito loro. `lib/composer` e `lib/autoload.php` (generati da
  Strauss, inutilizzati) restano fuori dallo zip.
- Nessun updater da GitHub (Concierge ce l'ha): `Update URI` blocca gli aggiornamenti da
  wordpress.org, gli aggiornamenti si installano dallo zip della release.

## Componenti admin nuovi (punto 7.1.5)

Costruiti con lo stesso linguaggio visivo (card, campi, avvisi, colori del tema):
- **Pannello QR** dell'editor: anteprima disegnata dal server (lo stesso codice dei download),
  griglia, percentuale recuperabile, confronto maiuscolo/minuscolo, modulo in mm, avvisi di
  contrasto, inversione e modulo < 0,4 mm, campioni colore, download SVG/PNG.
- **Controllo dello slug dal vivo** con link alla pagina in conflitto, e **anteprima dell'URL
  finale** con gli UTM aggiunti evidenziati.
- **Grafico**: quello di Agenda (`Chart.js`, SVG scritto a mano) con una seconda serie, i
  visitatori unici come linea, e le etichette per giorno/settimana/mese.
- **Ripartizioni a barre** (dispositivo, sistema, browser, provenienza, paese, lingua, src).
- **Selettore di periodo** (7 giorni, 30, 12 mesi, personalizzato) con i filtri a pillola.
- **Azioni multiple** sull'elenco (checkbox, barra delle azioni) e menu "…" per riga.
- **Verifica della cache** in Impostazioni, con l'elenco dei controlli di Concierge.
- **Avviso nell'editor a blocchi** (e in quello classico) quando una pagina prende lo slug di un link.

## Concierge (punto 8.3)

Concierge espone gli strumenti di altri plugin tramite l'Abilities API di WordPress (6.9+):
le abilities con `meta.mcp.public` compaiono nel modulo «Abilità di altri plugin». QR Redirect
registra `qr-redirect/create-link`, `qr-redirect/update-target`, `qr-redirect/get-stats`, già in
v1; verificato sul WordPress di sviluppo che Concierge le elenca e le esegue.

## Domande aperte (punto 16)

1. **Prefisso**: nessuno, come previsto (`/qr`). Si cambia in Impostazioni.
2. **Concierge**: sì, c'è il meccanismo (vedi sopra), fatto in v1.
3. **Webhook**: fatto in v1; l'hook `qr_redirect_hit_logged` c'è comunque.

## Scelte dove la specifica lasciava spazio

- Tabelle: due colonne in più rispetto allo schema: `hits.is_repeat` (l'apertura doppia è
  registrata e marcata, punto 6.2) e `links.qr_options` (lo stile del QR salvato con il link).
  Indice `visitor (visitor_hash, link_id, hit_at)` per deduplicazione e limite in una query.
- Lo slug → link si legge da un'opzione autoloaded (indice degli slug, ricostruito a ogni
  salvataggio): nessuna query sul percorso del redirect; con un object cache sta lì. Oltre 1.000
  link l'indice tiene solo gli slug e il redirect legge una riga.
- Indirizzo di ripiego: senza prefisso vale solo per i link disattivati (uno slug sconosciuto è
  una pagina del sito, altrimenti ogni pagina finirebbe al ripiego); con il prefisso vale anche
  per gli sconosciuti.
- Il sale giornaliero segue il giorno del fuso del sito, come i giorni delle statistiche.
- Webhook solo per le aperture umane contate (non le ripetute entro 30 s).
- Disinstallazione: anche le capability restano se l'impostazione "elimina i dati" è spenta
  (punto 10), così il ruolo di un cliente le ritrova dopo una reinstallazione.
- Grafico dei 12 mesi giornaliero (365 barre), come da specifica; l'API accetta anche
  `group=week|month`.
- Test dei QR invertiti: il decoder di test, come le app con "prova invertito" (ZXing), legge il
  negativo. Il PNG e il tracciato SVG sono verificati per ogni combinazione (64), l'SVG anche
  rasterizzando il tracciato modulo per modulo.
- L'Elementor Editor non mostra l'avviso di conflitto (solo editor a blocchi e classico): lo
  slug resta comunque bloccato dal lato del link.

## Test

- PHPUnit: 172 test, 31.441 asserzioni, verdi su WP 7.1 / PHP 8.3 (Docker del workspace), anche
  con Polylang caricato. CI: PHP 8.3 e 8.4, WP 6.6, 7.1 e nightly, più un job con Polylang.
- PHPCS (regole WordPress di sicurezza, SQL preparato, i18n, prefissi) e PHPStan livello 6: puliti.
- Misurato sul WordPress di sviluppo: redirect in ~10 ms (TTFB), home in ~38 ms.

### Checklist manuale

Da compilare su frascella.dev dopo il deploy: dettaglio in `docs/manual-testing.md`.

- [x] `/QR` e `/qr` portano alla destinazione con gli UTM — verificato su frascella.dev dopo il
      deploy (302, `Cache-Control: no-store`, `x-cloudground-cache: MISS`; home, `/en/` e le pagine
      rispondono come prima).
- [ ] Scansione del QR del biglietto con iPhone (Fotocamera), Android (Google Lens) e un'app di terze parti.
- [ ] Link incollato su WhatsApp e Telegram: anteprima generata, apertura tra quelle automatiche
      (riconoscimento verificato con gli User-Agent reali nei test e via curl).
- [ ] Con Cloudflare e un plugin di cache attivi, il cambio di destinazione è immediato
      (su frascella.dev, dietro la cache di CloudGround, la Verifica della cache passa: quattro
      controlli verdi).

🤖 Generated with [Claude Code](https://claude.com/claude-code)

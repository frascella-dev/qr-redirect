# Manual testing

What the automated suite cannot check: real phones, real link previews, a real cache. Tick
each line on the production site before a release.

## frascella.dev

- [ ] `https://frascella.dev/QR` and `https://frascella.dev/qr` both land on
      `https://frascella.dev/?utm_source=biglietto&utm_medium=qr&utm_campaign=cinetico`.
- [ ] `https://frascella.dev/qr/` and `https://frascella.dev/qr?x=1` land there too (without `x`:
      `pass_query` is off).
- [ ] The Italian home and `/en/` still open normally; a page with a one-segment address
      (`/contatti/`) is not affected.

## The printed QR (`HTTPS://FRASCELLA.DEV/QR`)

- [ ] iPhone, Camera app: the banner shows frascella.dev and opens the site with the UTM.
- [ ] Android, Google Lens: same.
- [ ] A third-party scanning app (e.g. "QR & Barcode Scanner"): same.
- [ ] Each scan appears in *Statistics* within seconds, as one opening (not two).

## Link previews

- [ ] Paste `https://frascella.dev/qr` in WhatsApp: the preview appears; *Statistics* counts it
      under "Automatic openings left out", not as an opening.
- [ ] Same in Telegram.

## Cache and Cloudflare

- [ ] *Settings → Cache check → Check*: all four lines green.
- [ ] Change the destination of `/qr`, open it from a phone on mobile data: the new destination at
      once. Change it back.
- [ ] With the Cloudflare rule of the README in place, `curl -sI https://frascella.dev/QR` shows
      no `cf-cache-status: HIT`.

## Admin

- [ ] A user with only `qr_redirect_view_stats` sees Links and Statistics, no editor, no
      Settings, no Edit/Delete actions.
- [ ] Creating a link with the slug of an existing page is refused, with a link to that page.
- [ ] Publishing a page with the slug of a link shows the warning in the block editor.
- [ ] The SVG and PNG downloads open, and print sharp at 25 mm.

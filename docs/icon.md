# The icon — case study

Source: [`design/qr-redirect-icon.sketch`](../design/qr-redirect-icon.sketch).
- Pages: *Icon* (one frame per optical size and the menu glyph), *Banner* (light and
  dark), *Case study*.
- The colours are swatches.
- The drawings are generated from one set of measures, like Agenda's, Chiaro's, Voci's and
  Concierge's, so every size and frame agrees with the others.
- The measures live in [`design/mark.mjs`](../design/mark.mjs);
  `node design/build.mjs` redraws every file below from them, and writes the SVG of each
  size to [`design/svg/`](../design/svg).
- The tile is the family's.

## Brief

QR Redirect makes short links on your own site (for example `frascella.dev/qr`):
- each opening is counted, anonymously;
- the link sends the visitor to a destination you can change at any time;
- the plugin draws the QR code too, ready for print: business cards, menus, flyers.

The icon has to work at 256 px on the plugins screen, as a 44 px mark in the dashboard
header, and as a 20 px one-colour glyph in the admin menu. One idea, no letters, and nothing
a sibling already uses:
- not a calendar (Agenda);
- not a speech bubble (Voci);
- not a paper plane (Postino);
- not a card with a question (Chiaro);
- not a service bell (Concierge).

It is not a whole QR code either: dozens of modules turn to noise at 20 px.

The metaphor is **a code that sends you on**:
- a QR finder pattern, the nested square that tells a camera "code here";
- an arrow leaving it, down and to the right.

The code is printed once; the arrow is where it leads today, and you can bend it tomorrow.

![Brief](case-study/00-brief.png)

## Measures and grid

The canvas is 512 on a 16 sub-grid, with a 32 module, a 64 margin and a 384 live area.
The tile has continuous (smooth) corners at 22 % of the side (112.6), smoothing 60 %:
the same tile as Agenda, Chiaro, Postino, Voci and Concierge.

| Part | Measure |
|---|---|
| the finder | 224 × 224 (7 modules), at 80,80; ring 32, gap 32, centre 96 |
| its corners | ring 32, hole 8, centre 16 |
| the data modules | four squares of 32, corners 8, two beside the finder and two below it |
| the arrow | a shaft and two arms, three capsules 32 wide; the arms 80 long; tail at 336,336, tip at 416,416 |

Everything sits on the 16 grid except the arrow's shaft, which runs along the diagonal.

![Measures](case-study/01-measures.png)
![Grid](case-study/02-grid.png)

## Keylines

The keylines are a circle Ø384, a square 336, a portrait 272×384 and a landscape
384×272.
- The finder, the modules and the arrow fill a 352 square, 80–432 across and 80–432 top to
  bottom, centred on the canvas.
- The arrow's tip stops 16 inside the live area.
- The finder is the heaviest part and sits top left, where the light is; the arrow answers
  it from the opposite corner.

![Keylines](case-study/03-keylines.png)

## Construction

| Point | Where | Why |
|---|---|---|
| A 80,80 · B 304,304 | the finder's corners | 7 modules, the top-left of the 352 square |
| K 336,336 | the arrow's tail | one module clear of the finder's corner |
| T 416,416 | the arrow's tip | the arms start here and run back 80 along each axis |

A, B, K and T all sit on one diagonal: the arrow leaves the code along its own corner.

![Construction](case-study/04-construction.png)

## Colour

One hue, lit from the top left: an ochre, the colour of kraft paper and printed cardboard.
- The tile runs from `#c88410` to `#472700` at 135°, through `#9c5d00` (the plugin's accent
  in the admin), with a `#ffd98a` glow in the lit corner.
- The finder is paper:
  - white on its lit side, through cream (`#fdf1dc`, the soft tint in the admin) to a shade
    (`#f1d6a0`);
  - the data modules are a step darker (`#eccb8e`), so they read as the code's surroundings.
- The arrow runs from glow (`#ffd98a`) to signal (`#f0aa2e`): the one warm light in the mark.

Contrast:
- White on the tile (`#9c5d00`) is 5.3 : 1.
- White on the lit corner (`#c88410`) is 3.1 : 1, above the 3 : 1 that graphics need.
- The arrow's lit end (`#ffd98a`) on the tile is 3.9 : 1.

Next to Agenda (green, with an amber accent), Chiaro (teal), Postino (indigo to violet),
Voci (coral) and Concierge (wine) it is the only brown-gold tile.

![Colour](case-study/05-colour.png)

## Sizes

Scaling a drawing keeps its geometry and loses its detail:
- the shadow smears;
- at 64 the data modules are dust and the arrow thins out;
- at 32 the finder's ring and gap blur into one grey;
- at 16 the arrow is a speck.

So each size is **redrawn**:

| Size | Changes |
|---|---|
| 512 · 256 | full drawing: glow, shadow, finder, four data modules, arrow 32 wide |
| 128 | shadow at 70 % |
| 64 | shadow at 25 %; two data modules; arrow 40 wide |
| 32 | flat colours; no data modules; a larger finder (240, ring 48) and a bolder arrow (48 wide, arms 96) |
| 16 | no data: a 7 px finder, as in a real code (1 px ring, 1 px gap, 3 px centre, square corners), and a 2 px arrow; tile corner 128 |
| 20 (menu) | one colour: finder with its ring and centre, and the three-capsule arrow |

![Size test](case-study/06-size-test.png)
![Optical sizes](case-study/07-optical-sizes.png)

## Guidelines

The icon was checked against:
- WordPress's plugin-icon and admin-menu-icon conventions;
- Apple's Human Interface Guidelines for app icons;
- Material's product-icon keylines.

Do not:
- draw a whole QR code;
- add letters or a link chain;
- use a second arrow;
- recolour the arrow in a red or green that means something else.

![Guidelines](case-study/08-guidelines.png)

## Files

| File | From |
|---|---|
| `assets/icon-256x256.png`, `assets/icon-128x128.png` | optical sizes 256 and 128; also the icon on the Updates screen |
| `assets/icon.svg` | optical size 64; the dashboard header draws it at 44 px |
| `assets/menu-icon.svg` | the menu glyph: one colour, shapes only, repainted by WordPress |
| `.github/assets/icon-512.png` | the 512 drawing |
| `.github/assets/banner-*.png` | the banner, light and dark, @2x (2560 × 640): six finder patterns, one with its arrow |
| `design/svg/*.svg` | each optical size, the menu glyph and the banners, for any editor |

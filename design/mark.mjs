/**
 * QR Redirect's mark, drawn from one set of measures: a QR finder pattern with an arrow
 * leaving it, the code that sends you somewhere else.
 *
 * Canvas 512 on a 16 sub-grid (32 module, 64 margin, 384 live area); the tile is the
 * family's: continuous corners at 22 % (112.64), smoothing 60 %. Every size is its own
 * drawing (see SIZES); `mark()` returns the SVG of one, `menu()` the admin-menu glyph.
 */

const f = (v) => +(+v).toFixed(3);

export const COLOUR = {
	lit: '#c88410',
	mid: '#9c5d00',
	deep: '#472700',
	glow: '#ffd98a',
	paper: '#ffffff',
	cream: '#fdf1dc',
	shade: '#f1d6a0',
	plate: '#eccb8e',
	arrow: '#ffd27a',
	arrowDeep: '#f0aa2e',
	shadow: '#2e1900',
};

function corner(r, s) {
	const rad = (deg) => (deg * Math.PI) / 180;
	const p = (1 + s) * r;
	const arc = 90 * (1 - s);
	const l = Math.sin(rad(arc / 2)) * r * Math.SQRT2;
	const alpha = (90 - arc) / 2;
	const p34 = r * Math.tan(rad(alpha / 2));
	const beta = 45 * s;
	const c = p34 * Math.cos(rad(beta));
	const d = c * Math.tan(rad(beta));
	const b = (p - l - c - d) / 3;
	return { a: 2 * b, b, c, d, p, l };
}

/** The tile: a continuous-corner square. */
export function tile(x, y, w, h, r = 112.64, s = 0.6) {
	const { a, b, c, d, p, l } = corner(r, s);
	const A = f(a), AB = f(a + b), ABC = f(a + b + c), BC = f(b + c), D = f(d), C = f(c), L = f(l), R = f(r);
	return `M${f(x + w - p)} ${y}c${A} 0 ${AB} 0 ${ABC} ${D}a${R} ${R} 0 0 1 ${L} ${L}c${D} ${C} ${D} ${BC} ${D} ${ABC}`
		+ `L${x + w} ${f(y + h - p)}c0 ${A} 0 ${AB} ${-D} ${ABC}a${R} ${R} 0 0 1 ${-L} ${L}c${-C} ${D} ${-BC} ${D} ${-ABC} ${D}`
		+ `L${f(x + p)} ${y + h}c${-A} 0 ${-AB} 0 ${-ABC} ${-D}a${R} ${R} 0 0 1 ${-L} ${-L}c${-D} ${-C} ${-D} ${-BC} ${-D} ${-ABC}`
		+ `L${x} ${f(y + p)}c0 ${-A} 0 ${-AB} ${D} ${-ABC}a${R} ${R} 0 0 1 ${L} ${-L}c${C} ${-D} ${BC} ${-D} ${ABC} ${-D}Z`;
}

/** A rounded rectangle from its corners. */
export function rr(x1, y1, x2, y2, r) {
	r = Math.min(r, (x2 - x1) / 2, (y2 - y1) / 2);
	if (r <= 0) {
		return `M${f(x1)} ${f(y1)}H${f(x2)}V${f(y2)}H${f(x1)}Z`;
	}
	return `M${f(x1 + r)} ${f(y1)}H${f(x2 - r)}A${f(r)} ${f(r)} 0 0 1 ${f(x2)} ${f(y1 + r)}V${f(y2 - r)}A${f(r)} ${f(r)} 0 0 1 ${f(x2 - r)} ${f(y2)}`
		+ `H${f(x1 + r)}A${f(r)} ${f(r)} 0 0 1 ${f(x1)} ${f(y2 - r)}V${f(y1 + r)}A${f(r)} ${f(r)} 0 0 1 ${f(x1 + r)} ${f(y1)}Z`;
}

/** A capsule between two points (a stroke drawn as a shape, so it can be repainted). */
export function capsule([x1, y1], [x2, y2], w) {
	const r = w / 2;
	const len = Math.hypot(x2 - x1, y2 - y1);
	const nx = (-(y2 - y1) / len) * r;
	const ny = ((x2 - x1) / len) * r;
	return `M${f(x1 + nx)} ${f(y1 + ny)}L${f(x2 + nx)} ${f(y2 + ny)}A${f(r)} ${f(r)} 0 0 0 ${f(x2 - nx)} ${f(y2 - ny)}`
		+ `L${f(x1 - nx)} ${f(y1 - ny)}A${f(r)} ${f(r)} 0 0 0 ${f(x1 + nx)} ${f(y1 + ny)}Z`;
}

/**
 * The finder pattern: a ring, a gap of one module, and a solid centre.
 * [x, y, size, ring, ringCorner, holeCorner, centreCorner]; the centre is size - 2 (ring + gap).
 */
export function finder([x, y, s, ring, ro, rh, rc], gap = ring) {
	const inset = ring + gap;
	return {
		ring: rr(x, y, x + s, y + s, ro) + rr(x + ring, y + ring, x + s - ring, y + s - ring, rh),
		centre: rr(x + inset, y + inset, x + s - inset, y + s - inset, rc),
	};
}

/**
 * The arrow: a shaft and the two arms of its head, three capsules.
 * { tip, back, w, arm } — it points down and to the right, from `back` to `tip`; the arms
 * run `arm` back along each axis from the tip.
 */
export function arrow({ tip, back, w, arm }) {
	return [
		capsule(back, tip, w),
		capsule(tip, [tip[0], tip[1] - arm], w),
		capsule(tip, [tip[0] - arm, tip[1]], w),
	];
}

/**
 * The drawings, one per optical size. Coordinates are on the 512 canvas.
 * finder is [x, y, size, ring, ring corner, hole corner, centre corner]; modules are
 * [x, y, size, corner] (the data around the eye).
 */
export const SIZES = {
	512: {
		corner: 112.64,
		finder: [80, 80, 224, 32, 32, 8, 16],
		gap: 32,
		modules: [[336, 80, 32, 8], [80, 336, 32, 8], [400, 80, 32, 8], [80, 400, 32, 8]],
		arrow: { tip: [416, 416], back: [336, 336], w: 32, arm: 80 },
		shadow: 1,
		glow: true,
		flat: false,
	},
	32: {
		corner: 112.64,
		finder: [64, 64, 240, 48, 32, 8, 16],
		gap: 32,
		modules: [],
		arrow: { tip: [432, 432], back: [352, 352], w: 48, arm: 96 },
		shadow: 0,
		glow: false,
		flat: true,
	},
	16: {
		corner: 128,
		finder: [64, 64, 224, 32, 0, 0, 0],
		gap: 32,
		modules: [],
		arrow: { tip: [416, 416], back: [352, 352], w: 64, arm: 96 },
		shadow: 0,
		glow: false,
		flat: true,
	},
};
SIZES[256] = SIZES[512];
SIZES[128] = { ...SIZES[512], shadow: 0.7 };
SIZES[64] = { ...SIZES[512], shadow: 0.25, modules: SIZES[512].modules.slice(0, 2), arrow: { ...SIZES[512].arrow, w: 40 } };

/** The parts of one drawing, as path data, for the measures and construction boards too. */
export function parts(size = 512) {
	const g = SIZES[size];
	const e = finder(g.finder, g.gap);
	return {
		tile: tile(0, 0, 512, 512, g.corner),
		ring: e.ring,
		centre: e.centre,
		modules: g.modules.map(([x, y, s, r]) => rr(x, y, x + s, y + s, r)),
		arrow: arrow(g.arrow),
	};
}

/**
 * The mark as an SVG document (or fragment, for boards that draw several).
 * id keeps gradient ids unique when many marks share a page.
 */
export function mark(size = 512, { px = size, id = 'qr', fragment = false } = {}) {
	const g = SIZES[size];
	const p = parts(size);
	const k = COLOUR;
	const defs = [];
	let tileFill = k.mid, eyeFill = k.paper, dataFill = k.plate, arrowFill = k.arrow;
	if (!g.flat) {
		defs.push(`<linearGradient id="${id}t" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${k.lit}"/><stop offset=".5" stop-color="${k.mid}"/><stop offset="1" stop-color="${k.deep}"/></linearGradient>`);
		defs.push(`<radialGradient id="${id}e" gradientUnits="userSpaceOnUse" cx="130" cy="110" r="300"><stop offset="0" stop-color="${k.paper}"/><stop offset=".55" stop-color="${k.cream}"/><stop offset="1" stop-color="${k.shade}"/></radialGradient>`);
		defs.push(`<linearGradient id="${id}d" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${k.cream}"/><stop offset="1" stop-color="${k.plate}"/></linearGradient>`);
		defs.push(`<linearGradient id="${id}a" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="${k.glow}"/><stop offset="1" stop-color="${k.arrowDeep}"/></linearGradient>`);
		tileFill = `url(#${id}t)`;
		eyeFill = `url(#${id}e)`;
		dataFill = `url(#${id}d)`;
		arrowFill = `url(#${id}a)`;
	}
	if (g.glow) {
		defs.push(`<radialGradient id="${id}g" cx=".22" cy=".16" r=".62"><stop offset="0" stop-color="${k.glow}" stop-opacity=".55"/><stop offset="1" stop-color="${k.glow}" stop-opacity="0"/></radialGradient>`);
	}
	const shadow = g.shadow > 0 ? ` filter="url(#${id}s)"` : '';
	if (g.shadow > 0) {
		defs.push(`<filter id="${id}s" x="-20%" y="-20%" width="140%" height="160%"><feDropShadow dx="0" dy="${f(10 * g.shadow + 2)}" stdDeviation="${f(10 * g.shadow + 2)}" flood-color="${k.shadow}" flood-opacity="${f(0.34 * g.shadow)}"/></filter>`);
	}
	const body = [
		`<path id="tile" d="${p.tile}" fill="${tileFill}"/>`,
		g.glow ? `<path id="glow" d="${p.tile}" fill="url(#${id}g)"/>` : '',
		`<g id="code"${shadow}>`,
		`<path id="ring" fill-rule="evenodd" d="${p.ring}" fill="${eyeFill}"/>`,
		`<path id="centre" d="${p.centre}" fill="${eyeFill}"/>`,
		...p.modules.map((d) => `<path id="module" d="${d}" fill="${dataFill}"/>`),
		...p.arrow.map((d) => `<path id="arrow" d="${d}" fill="${arrowFill}"/>`),
		'</g>',
	].join('');
	const inner = `<defs>${defs.join('')}</defs>${body}`;
	if (fragment) {
		return inner;
	}
	return `<svg xmlns="http://www.w3.org/2000/svg" width="${px}" height="${px}" viewBox="0 0 512 512">${inner}</svg>`;
}

/**
 * The admin-menu glyph: 20 × 20, one colour, shapes only, so WordPress repaints it for
 * each colour scheme and state. The finder keeps its ring and centre; the arrow leaves it.
 */
export const MENU = {
	finder: [1.5, 1.5, 9, 1.6, 1.4, 0.4, 0.6],
	gap: 1.4,
	arrow: { tip: [17.1, 17.1], back: [13.2, 13.2], w: 1.8, arm: 5.4 },
};

export function menu(fill = 'black') {
	const m = MENU;
	const e = finder(m.finder, m.gap);
	const shapes = [
		`<path fill="${fill}" fill-rule="evenodd" d="${e.ring}"/>`,
		`<path fill="${fill}" d="${e.centre}"/>`,
		...arrow(m.arrow).map((d) => `<path fill="${fill}" d="${d}"/>`),
	];
	return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">${shapes.join('')}</svg>`;
}

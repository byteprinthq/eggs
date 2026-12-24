import type { ReactNode } from 'react';
import type { Look } from './api';

/** Flat scenes of our own, in the colours of the theme. ink 1 is the back, 6 the light. */
const p = (ink: number, d: string) => <path key={d} className={`eggsx-ink-${ink}`} d={d} />;
const c = (ink: number, x: number, y: number, r: number) => <circle key={`${x}-${y}`} className={`eggsx-ink-${ink}`} cx={x} cy={y} r={r} />;
const b = (ink: number, x: number, y: number, w: number, h: number, r = 4) => <rect key={`${x}-${y}-${w}`} className={`eggsx-ink-${ink}`} x={x} y={y} width={w} height={h} rx={r} />;
const tree = (ink: number, x: number, y: number, h: number) => p(ink, `M${x} ${y - h}q3 0 5 4l${h * 0.32} ${h * 0.82}q3 7-5 7h${-h * 0.64}q-8 0-5-7l${h * 0.32} ${-h * 0.82}q2-4 5-4z`);

export const scenes: Record<string, ReactNode[]> = {
    hills: [c(6, 236, 58, 24), p(2, 'M0 128Q70 62 150 112T320 92V180H0z'), p(3, 'M0 150Q90 96 190 142T320 128V180H0z'), p(4, 'M0 168Q120 134 320 164V180H0z')],
    harbour: [
        // Night. The only light comes from the lamps on the quay and from one cabin.
        p(2, 'M0 66l34-16 34 16v46H0zM68 74h52v38H68z'), ...[14, 54].map((x) => b(6, x, 76, 8, 10, 2)), b(5, 82, 86, 24, 26, 2),
        p(3, 'M214 108V58l-52-24 4-8 60 27v55zM246 108V58h-20v-8h28v58z'), b(3, 168, 32, 2.5, 34, 1), b(5, 158, 64, 22, 14, 3),
        b(4, 0, 108, 320, 72, 0), b(3, 0, 104, 320, 7, 0),
        ...[37, 132, 190, 306].flatMap((x) => [b(5, x - 1.5, 80, 3, 26, 1.5), c(6, x, 78, 6), b(6, x - 3, 118, 6, 14, 3), b(6, x - 2, 138, 4, 8, 2), b(6, x - 1.5, 152, 3, 5, 1.5)]),
        b(3, 226, 112, 34, 20, 4), b(6, 233, 118, 9, 8, 2), b(6, 246, 118, 9, 8, 2), p(5, 'M206 130h84q5 0 2 5l-8 14q-2 4-6 4h-58q-4 0-7-4l-10-14q-3-5 3-5z'),
    ],
    forest: [c(6, 96, 46, 18), p(2, 'M0 116Q160 84 320 112V180H0z'), tree(3, 56, 152, 74), tree(3, 130, 146, 58), tree(3, 262, 152, 80), tree(4, 92, 168, 92), tree(4, 206, 168, 100), tree(5, 156, 176, 62), p(4, 'M0 160Q160 146 320 162V180H0z')],
    towers: [b(2, 22, 74, 46, 116), b(2, 118, 54, 40, 136), b(2, 224, 84, 52, 106), b(3, 58, 98, 54, 92), b(3, 170, 72, 46, 118), b(4, 0, 122, 48, 66), b(4, 126, 112, 42, 78), b(4, 256, 116, 70, 74), ...[70, 88].flatMap((x) => [110, 126, 142].map((y) => b(6, x, y, 8, 8, 2))), ...[182, 198].flatMap((x) => [86, 102, 118, 134].map((y) => b(6, x, y, 8, 8, 2)))],
    station: [
        // Above a planet: its edge is the light, and the windows.
        ...[[34, 30], [92, 18], [222, 22], [292, 44]].map(([x, y], n) => c(5, x!, y!, n % 2 ? 1.8 : 2.6)),
        p(6, 'M0 158Q160 104 320 158V180H0z'), p(4, 'M0 163Q160 111 320 163V180H0z'), p(2, 'M0 172Q90 134 176 138T320 168V180H0z'),
        ...[34, 60, 238, 264].map((x) => b(3, x, 58, 22, 34, 3)), b(2, 80, 72, 160, 6, 3), b(5, 96, 60, 128, 30, 15), b(2, 112, 60, 5, 30, 0), b(2, 203, 60, 5, 30, 0),
        p(3, 'M136 60q0-20 24-20t24 20z'), p(6, 'M144 56q1-9 13-10v10zM163 46q12 1 13 10h-13z'), ...[128, 144, 160, 176, 192].map((x) => c(6, x, 75, 4)), b(3, 148, 90, 24, 12, 4),
    ],
    stadium: [
        // An evening match: the light stands at the four corners, the ranks are full.
        p(2, 'M0 118Q10 62 160 60T320 118V180H0z'), ...[0, 1, 2].flatMap((row) => Array.from({ length: 15 - row }, (_, n) => { const x = 28 + row * 10 + n * 19; return c(n % 4 === row ? 6 : n % 3 ? 3 : 5, x, 84 + row * 11 + ((x - 160) / 60) ** 2 * 2.6, 3.4); })),
        p(4, 'M0 128Q160 98 320 128V180H0z'), p(3, 'M58 126H262L312 180H8z'), p(5, 'M106 126h36l-12 54H76zM178 126h36l30 54h-54z'),
        p(6, 'M158.5 126h3v54h-3z'), <ellipse key='ring' className='eggsx-line' cx='160' cy='150' rx='34' ry='11' />,
        ...[34, 286].flatMap((x) => [b(4, x - 2.5, 40, 5, 82, 2), b(4, x - 21, 14, 42, 28, 4), ...[0, 1, 2].flatMap((n) => [c(6, x - 12 + n * 12, 22, 4), c(6, x - 12 + n * 12, 34, 4)])]),
    ],
    cave: [
        // Deep below: rock in layers, a still lake, and crystals that light it.
        p(2, 'M34 180Q22 60 92 42T226 34Q300 58 288 180z'), p(3, 'M70 180Q62 86 116 70T216 66Q262 86 254 180z'),
        p(4, 'M0 0H320V22q-14 4-20 30-6-26-20-28-10 4-15 34-7-34-22-36-12 4-18 22-6-18-20-20-14 2-21 40-8-38-24-40-14 4-19 24-7-22-22-22-14 4-20 38-8-34-24-36-14 4-20 26-4-14-10-18L0 26z'),
        p(4, 'M0 180V120q26-6 44 14t52 14l14 32zM320 180V112q-30 2-44 22t-44 12l-22 34z'), p(5, 'M96 150q64-12 136 0l-10 30H106z'), b(3, 124, 158, 44, 3.5, 1.7), b(3, 158, 167, 34, 3.5, 1.7),
        p(6, 'M58 140l-8-26q0-4 4-5l5 2 9 27zM74 144l-3-46 6-7 7 7-1 46zM90 147l3-28 6-4 4 6-5 27zM246 144l-2-32 6-6 6 6 0 32zM262 140l6-22 6-2 3 6-8 20z'),
    ],
    workshop: [
        // One lamp over the bench, tools on the wall, something half made.
        p(2, 'M160 40L262 134H58z'), p(3, 'M160 40L222 134H98z'), b(4, 158, 0, 4, 24, 0), p(5, 'M150 22h20l16 18q2 4-3 4h-46q-5 0-3-4z'), b(6, 148, 44, 24, 5, 2.5),
        b(5, 18, 52, 84, 6, 3), b(3, 26, 30, 14, 22, 3), b(5, 46, 36, 18, 16, 3), b(3, 70, 26, 10, 26, 3), b(3, 84, 40, 12, 12, 3),
        p(5, 'M226 34h14v8h-14zM242 34h52q3 0 2 3l-6 19q-1 2-3 1l-45-15z'), b(5, 230, 66, 8, 34, 3), p(3, 'M222 62h30q4 0 4 6l-6 4h-28z'), b(5, 268, 66, 6, 26, 3), p(3, 'M266 92h10l-3 16h-4z'),
        b(3, 132, 104, 56, 30, 4), b(6, 140, 112, 18, 14, 2), c(5, 174, 119, 7), b(5, 206, 116, 26, 18, 4), b(3, 213, 110, 12, 7, 3), b(5, 86, 124, 34, 10, 3),
        b(4, 26, 134, 268, 13, 4), b(4, 42, 144, 14, 36, 2), b(4, 264, 144, 14, 36, 2), b(4, 176, 144, 70, 28, 3), b(5, 202, 155, 18, 4, 2),
    ],
    cards: [<g key='left' transform='rotate(-12 124 94)'>{[b(3, 84, 38, 80, 112, 10), c(6, 124, 94, 18)]}</g>, <g key='right' transform='rotate(10 196 94)'>{[b(5, 156, 38, 80, 112, 10), p(2, 'M196 70q3 0 5 3l15 18q2 3 0 6l-15 18q-5 5-10 0l-15-18q-2-3 0-6l15-18q2-3 5-3z')]}</g>],
    voice: [28, 62, 104, 78, 124, 52, 92, 40].map((h, n) => b(n % 3 === 1 ? 6 : n % 2 ? 4 : 5, 50 + n * 29, 90 - h / 2, 15, h, 7.5)),
};

/** The picture the owner chose, or a drawing. It says nothing the name beside it does not say, so it is hidden from screen readers. */
export function Picture({ of, className = '' }: { of: Look; className?: string }) {
    return (
        <div aria-hidden className={`eggsx-picture eggsx:overflow-hidden ${className}`}>
            {of.picture ? (
                <img src={of.picture} alt='' loading='lazy' className='eggsx:block eggsx:size-full eggsx:object-cover' />
            ) : (
                <svg viewBox='0 0 320 180' preserveAspectRatio='xMidYMid slice' className={`eggsx-drawing eggsx-drawing-${of.drawing} eggsx:block eggsx:size-full`}>
                    {scenes[of.drawing] ?? scenes['hills']}
                </svg>
            )}
        </div>
    );
}

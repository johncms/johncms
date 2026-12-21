import { describe, expect, it } from 'vitest';
import { initialCrop, moveCrop, resizeCrop, sizeAt, turnCrop, zoomOf } from '../../themes/default/src/js/avatar-crop.ts';

const photo = {width: 1200, height: 600};

describe('the square an avatar is cut from', () => {
    it('starts as the largest one in the middle', () => {
        expect(initialCrop(photo)).toEqual({x: 300, y: 0, size: 600});
    });

    it('follows the picture and never leaves it', () => {
        const start = initialCrop(photo);

        expect(moveCrop(start, photo, 0.1, 0)).toEqual({x: 240, y: 0, size: 600});
        expect(moveCrop(start, photo, 5, 5)).toEqual({x: 0, y: 0, size: 600});
        expect(moveCrop(start, photo, -5, -5)).toEqual({x: 600, y: 0, size: 600});
    });

    it('zooms around the point under the cursor', () => {
        const crop = resizeCrop(initialCrop(photo), photo, 300, 0.25, 0.5);

        expect(crop).toEqual({x: 375, y: 150, size: 300});
        // The point stood at 300 + 600 / 4 of the picture, and still does.
        expect(crop.x + crop.size * 0.25).toBe(450);
    });

    it('stops at six times, and earlier for a small picture', () => {
        expect(resizeCrop(initialCrop(photo), photo, 1).size).toBe(100);
        expect(resizeCrop(initialCrop({width: 128, height: 128}), {width: 128, height: 128}, 1).size).toBe(64);
        expect(resizeCrop(initialCrop({width: 40, height: 50}), {width: 40, height: 50}, 1).size).toBe(40);
    });

    it('reads the zoom back from what the slider set', () => {
        for (const zoom of [0, 0.35, 1]) {
            expect(zoomOf(resizeCrop(initialCrop(photo), photo, sizeAt(zoom, photo)), photo)).toBeCloseTo(zoom);
        }
        expect(zoomOf(initialCrop({width: 40, height: 40}), {width: 40, height: 40})).toBe(0);
    });

    it('keeps its part of the picture through four turns', () => {
        const crop = {x: 100, y: 50, size: 200};
        const once = turnCrop(crop, photo);

        expect(once).toEqual({x: 50, y: 900, size: 200});
        const turned = {width: 600, height: 1200};
        expect(turnCrop(turnCrop(turnCrop(once, turned), photo), turned)).toEqual(crop);
    });
});

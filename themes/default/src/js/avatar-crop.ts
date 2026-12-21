// The square a round avatar is cut from, in the pixels of the picture. Apart from the dialog
// (avatar-cropper.ts), since it is arithmetic alone.
export interface Crop {
  x: number;
  y: number;
  size: number;
}

export interface Size {
  width: number;
  height: number;
}

const MAX_ZOOM = 6;
// A closer look at fewer pixels than this shows nothing but a blur.
const MIN_PIXELS = 64;

/** The smallest and the largest square of the picture. */
export function limits({width, height}: Size): {min: number, max: number} {
  const max = Math.min(width, height);

  return {min: Math.min(max, Math.max(max / MAX_ZOOM, MIN_PIXELS)), max};
}

/** The largest square, from the middle of the picture. */
export function initialCrop(picture: Size): Crop {
  const {max: size} = limits(picture);

  return {x: (picture.width - size) / 2, y: (picture.height - size) / 2, size};
}

/** The same square kept inside the picture, so the frame never shows an empty edge. */
export function clampCrop(crop: Crop, picture: Size): Crop {
  const {min, max} = limits(picture);
  const size = Math.min(max, Math.max(min, crop.size));

  return {
    x: Math.min(picture.width - size, Math.max(0, crop.x)),
    y: Math.min(picture.height - size, Math.max(0, crop.y)),
    size,
  };
}

/** Moves the picture under the frame by a share of the frame: to the right shows more of the left. */
export function moveCrop(crop: Crop, picture: Size, dx: number, dy: number): Crop {
  return clampCrop({...crop, x: crop.x - dx * crop.size, y: crop.y - dy * crop.size}, picture);
}

/** Sets the size of the square; the point of the frame given, in shares of it, stays where it is. */
export function resizeCrop(crop: Crop, picture: Size, wanted: number, px = 0.5, py = 0.5): Crop {
  const {min, max} = limits(picture);
  const size = Math.min(max, Math.max(min, wanted));

  return clampCrop({x: crop.x + (crop.size - size) * px, y: crop.y + (crop.size - size) * py, size}, picture);
}

/** The zoom as a share from 0 to 1. Even steps of it zoom by the same factor. */
export function zoomOf(crop: Crop, picture: Size): number {
  const {min, max} = limits(picture);

  return min === max ? 0 : Math.log(max / crop.size) / Math.log(max / min);
}

export function sizeAt(zoom: number, picture: Size): number {
  const {min, max} = limits(picture);

  return max * (min / max) ** zoom;
}

/** The same square once the picture is turned a quarter to the left. */
export function turnCrop(crop: Crop, picture: Size): Crop {
  return {x: crop.y, y: picture.width - crop.x - crop.size, size: crop.size};
}

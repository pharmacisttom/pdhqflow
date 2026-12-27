"""Build PDH QFlow logo assets from the attached hospital logo.

The master JPEG is kept untouched next to the generated files; every other
file is derived from it so the brand stays consistent everywhere.
"""
from pathlib import Path

from PIL import Image, ImageFilter

ROOT = Path(__file__).resolve().parents[1]
MASTER = ROOT / "assets" / "brand" / "pdh-logo.jpg"
OUT = ROOT / "assets" / "brand" / "generated"


def transparent(img: Image.Image) -> Image.Image:
    """Drop the white paper background, keeping anti-aliased edges."""
    rgba = img.convert("RGBA")
    px = rgba.load()
    w, h = rgba.size
    for y in range(h):
        for x in range(w):
            r, g, b, _ = px[x, y]
            lum = 0.299 * r + 0.587 * g + 0.114 * b
            if lum >= 246:
                a = 0
            elif lum <= 205:
                a = 255
            else:
                a = int(round((246 - lum) / (246 - 205) * 255))
            px[x, y] = (r, g, b, a)
    return rgba


def main() -> None:
    OUT.mkdir(parents=True, exist_ok=True)
    src = Image.open(MASTER).convert("RGB")
    print("master", src.size)
    # square master, white background is part of the hospital artwork
    side = max(src.size)
    square = Image.new("RGB", (side, side), "white")
    square.paste(src, ((side - src.width) // 2, (side - src.height) // 2))

    for size in (512, 384, 256, 192, 180, 128, 96, 64, 48, 32):
        resized = square.resize((size, size), Image.LANCZOS)
        if size in (512, 256, 96):
            resized.save(OUT / f"pdh-logo-{size}.png", optimize=True)
        if size in (192, 180, 512):
            resized.save(OUT / f"pdh-icon-{size}.png", optimize=True)

    tr = transparent(square)
    for size in (512, 256, 96):
        tr.resize((size, size), Image.LANCZOS).save(
            OUT / f"pdh-logo-transparent-{size}.png", optimize=True
        )

    ico = square.resize((256, 256), Image.LANCZOS)
    ico.save(OUT / "favicon.ico", sizes=[(16, 16), (32, 32), (48, 48), (64, 64)])

    # a wide lockup for print headers: mark + Thai/English wordmark
    print("written", sorted(p.name for p in OUT.iterdir()))


if __name__ == "__main__":
    main()

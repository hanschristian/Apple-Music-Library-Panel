"""Covers and photos in the sizes of the website."""
from io import BytesIO

from PIL import Image

SMALL, LARGE = 300, 600


def _square(data, top):
    """top: share of what is cut that goes above. Faces are high in a photo."""
    image = Image.open(BytesIO(data)).convert("RGB")
    side = min(image.size)
    left, up = (image.width - side) // 2, int((image.height - side) * top)
    return image.crop((left, up, left + side, up + side))


def _save(image, size, **options):
    if image.width > size:
        image = image.resize((size, size), Image.LANCZOS)
    out = BytesIO()
    image.save(out, **options)
    return out.getvalue()


def cover(data):
    """The picture of a file as JPEG by size. The large one is empty when the picture is small."""
    image = _square(data, 0.5)
    options = {"format": "JPEG", "quality": 80, "optimize": True}
    large = _save(image, LARGE, **options) if image.width >= LARGE * 0.9 else b""
    return {LARGE: large, SMALL: _save(image, SMALL, **options)}


def photo(data):
    """A photo as WebP by size, or None when it is too small."""
    image = _square(data, 1 / 3)
    if image.width < 120:
        return None
    return {size: _save(image, size, format="WEBP", quality=82, method=6) for size in (LARGE, SMALL)}

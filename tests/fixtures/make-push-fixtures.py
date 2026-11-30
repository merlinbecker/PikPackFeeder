#!/usr/bin/env python3
"""Erzeugt die Golden-Fixtures für Spec 008 unabhängig vom PHP-Code (nur Python-Standardbibliothek).

- push/anchors.png         400×300 RGB-PNG, nur die vier Ankerfarben (Schwarz, Weiß, Gelb, Rot)
- golden/push-anchors.frame erwarteter Panel-Frame (30 000 Byte) nach contracts/device-api.md:
  2 Bit/Pixel, 4 Pixel/Byte, linkes Pixel in Bits 7–6, Byte-Zeile r enthält Bildzeile 299−r.

Nutzung: python3 tests/fixtures/make-push-fixtures.py   (Ausgabe deterministisch)
"""
import os
import struct
import zlib

W, H = 400, 300
# Code = Index, wie src/Image/Palette.php
ANCHORS = [(0, 0, 0), (255, 255, 255), (255, 255, 0), (255, 0, 0)]


def code(x: int, y: int) -> int:
    # Asymmetrisches Muster: Blöcke, Diagonalen, Rand-Markierungen – Spiegelungen/Verschiebungen fallen auf
    if y == 0:
        return 3 if x < 10 else 1          # rote Marke oben links
    if x == W - 1:
        return 2                           # gelbe rechte Kante
    if y == H - 1:
        return 0                           # schwarze untere Kante
    return ((x // 8) + (y // 6) * 3 + (x * y) % 7 + (x ^ y) % 3) % 4


def png(rows: list[bytes]) -> bytes:
    def chunk(tag: bytes, data: bytes) -> bytes:
        return struct.pack('>I', len(data)) + tag + data + struct.pack('>I', zlib.crc32(tag + data) & 0xFFFFFFFF)

    raw = b''.join(b'\x00' + r for r in rows)
    return (b'\x89PNG\r\n\x1a\n'
            + chunk(b'IHDR', struct.pack('>IIBBBBB', W, H, 8, 2, 0, 0, 0))
            + chunk(b'IDAT', zlib.compress(raw, 9))
            + chunk(b'IEND', b''))


def main() -> None:
    here = os.path.dirname(os.path.abspath(__file__))
    codes = [[code(x, y) for x in range(W)] for y in range(H)]
    rows = [bytes(c for x in range(W) for c in ANCHORS[codes[y][x]]) for y in range(H)]
    frame = bytearray()
    for r in range(H):
        line = codes[H - 1 - r]
        for x in range(0, W, 4):
            frame.append((line[x] << 6) | (line[x + 1] << 4) | (line[x + 2] << 2) | line[x + 3])
    assert len(frame) == W * H // 4
    os.makedirs(os.path.join(here, 'push'), exist_ok=True)
    with open(os.path.join(here, 'push', 'anchors.png'), 'wb') as f:
        f.write(png(rows))
    with open(os.path.join(here, 'golden', 'push-anchors.frame'), 'wb') as f:
        f.write(bytes(frame))


if __name__ == '__main__':
    main()

"""Decode all emitted QR images using ZBar, an independent scanner, and validate PNGs.
Requires zbarimg + rsvg-convert (only dev/CI, not PHP runtime).
"""
from pathlib import Path
import argparse
import binascii
import json
import struct
import subprocess
import tempfile
import xml.etree.ElementTree as ET
import zlib

ROOT = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser()
parser.add_argument("--zbar", default="zbarimg")
parser.add_argument("--rsvg", default="rsvg-convert")
args = parser.parse_args()

def verify_png(path, scale):
    raw = path.read_bytes()
    assert raw[:8] == b"\x89PNG\r\n\x1a\n", path
    offset = 8
    compressed = b""
    width = None
    height = None
    ended = False
    while offset < len(raw):
        size = struct.unpack_from(">I", raw, offset)[0]
        typ = raw[offset+4:offset+8]
        data = raw[offset+8:offset+8+size]
        crc = struct.unpack_from(">I", raw, offset+8+size)[0]
        assert crc == (binascii.crc32(typ + data) & 0xffffffff), (path, typ)
        if typ == b"IHDR":
            width, height, depth, color, compression, filter_method, interlace = struct.unpack(">IIBBBBB", data)
            assert width == height and width % scale == 0
            assert (depth, color, compression, filter_method, interlace) == (8, 0, 0, 0, 0)
        elif typ == b"IDAT":
            compressed += data
        elif typ == b"IEND":
            ended = True
        offset += size + 12
    assert ended and offset == len(raw)
    pixels = zlib.decompress(compressed)
    stride = width + 1
    assert len(pixels) == height * stride
    quiet = 4 * scale
    white = b"\xff" * width
    blank = b"\0" + white
    assert pixels[:stride*quiet] == blank * quiet
    assert pixels[-stride*quiet:] == blank * quiet
    for row in range(height):
        line = pixels[row*stride:(row+1)*stride]
        assert line[0] == 0
        assert line[1:quiet+1] == b"\xff" * quiet
        assert line[-quiet:] == b"\xff" * quiet
        assert set(line[1:]) <= {0,255}

def scan(path, expected):
    result = subprocess.run([args.zbar, "--quiet", "--raw", str(path)],
                            check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    assert result.stdout.rstrip(b"\r\n") == expected.encode("ascii"), path

folder = ROOT / "build/test-images"
manifest = json.loads((folder / "manifest.json").read_text())
with tempfile.TemporaryDirectory() as tmp:
    for name, payload in manifest.items():
        # Independent CRC implementation in Python.
        assert payload[-4:] == f"{binascii.crc_hqx(payload[:-4].encode('ascii'), 0xffff):04X}"
        png, svg = folder/(name+".png"), folder/(name+".svg")
        verify_png(png, int(name.rsplit("-",1)[1]))
        scan(png, payload)
        root = ET.fromstring(svg.read_text())
        ns = "{http://www.w3.org/2000/svg}"
        assert [child.tag for child in root] == [ns+"rect", ns+"path"]
        output = Path(tmp) / (name+".png")
        subprocess.run([args.rsvg, "-b", "white", "-o", str(output), str(svg)],
                       check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
        scan(output, payload)
print(f"PASS: {len(manifest)*2} independent image decodes (PNG + rasterized SVG), {len(manifest)} cross-language CRC vectors")

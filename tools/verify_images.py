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


def rgb_pixels(path, scale):
    """Read our RGB PNG profile and validate chunk CRCs and row lengths."""
    raw = path.read_bytes()
    assert raw[:8] == b"\x89PNG\r\n\x1a\n", path
    offset, compressed = 8, b""
    width = height = None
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
            assert (depth, color, compression, filter_method, interlace) == (8, 2, 0, 0, 0), path
        elif typ == b"IDAT":
            compressed += data
        elif typ == b"IEND":
            ended = True
        offset += size + 12
    assert ended and offset == len(raw)
    pixels = zlib.decompress(compressed)
    stride = width * 3 + 1
    assert len(pixels) == height * stride
    rows = []
    for row in range(height):
        i = row * stride
        assert pixels[i] == 0
        rows.append(pixels[i+1:i+stride])
    return width, rows


def alignment_centers(modules):
    version = (modules - 17) // 4
    if version == 1:
        return []
    count = version // 7 + 2
    step = 26 if version == 32 else ((version * 4 + count * 2 + 1) // (count * 2 - 2)) * 2
    return [6] + [modules - 7 - i * step for i in reversed(range(count - 1))]


def verify_style(path, style):
    scale = style["scale"]
    side, rows = rgb_pixels(path, scale)
    border = style["border"] * scale
    quiet = 4 * scale
    start = border + quiet
    modules = (side - 2 * start) // scale
    assert side == modules * scale + 2 * start, path
    assert modules >= 21 and (modules - 21) % 4 == 0, path
    white, black = b"\xff\xff\xff", b"\0\0\0"
    frame = bytes.fromhex(style["color"][1:]) if style["color"] else white
    for y, row in enumerate(rows):
        if y < border or y >= side - border:
            assert row == frame * side, (path, "frame")
        else:
            assert row[:border*3] == frame * border and row[(side-border)*3:] == frame * border
            if y < start or y >= side - start:
                assert row[border*3:(side-border)*3] == white * (side - 2 * border), (path, "quiet row")
            else:
                assert row[border*3:start*3] == white * quiet
                assert row[(side-start)*3:(side-border)*3] == white * quiet
    if style["percent"]:
        size = modules * style["percent"] // 100
        if size % 2 == 0:
            size -= 1
        box0 = start + (modules-size)//2 * scale
        box1 = box0 + size * scale
        # White one-module padding outside the actual nonwhite logo pixels.
        for y in range(box0, box1):
            row = rows[y]
            if y < box0 + scale or y >= box1 - scale:
                assert row[box0*3:box1*3] == white * (box1-box0), (path, "logo inset")
            else:
                assert row[box0*3:(box0+scale)*3] == white * scale
                assert row[(box1-scale)*3:box1*3] == white * scale
        assert any(rows[y][x*3:x*3+3] not in (black, white)
                   for y in range(box0, box1) for x in range(box0, box1)), path
    else:
        box0, box1 = 0, 0

    # Check exact alignment patterns independently of the encoder's location
    # table; the centered logo must never erase these function patterns.
    centers = alignment_centers(modules)
    last = len(centers)-1
    for yi, y in enumerate(centers):
        for xi, x in enumerate(centers):
            if (xi, yi) in ((0, 0), (0, last), (last, 0)):
                continue  # finder corners omit alignment pattern
            for dy in range(-2, 3):
                for dx in range(-2, 3):
                    py = start + (y+dy)*scale
                    px = start + (x+dx)*scale
                    expected = white if max(abs(dx), abs(dy)) == 1 else black
                    assert rows[py][px*3:px*3+3] == expected, (path, "alignment", x, y)
                    assert not (box0 <= py < box1 and box0 <= px < box1), path


styled = json.loads((folder / "styled-manifest.json").read_text())
with tempfile.TemporaryDirectory() as tmp:
    for name, style in styled.items():
        payload = style["payload"]
        assert payload[-4:] == f"{binascii.crc_hqx(payload[:-4].encode('ascii'), 0xffff):04X}"
        png, svg = folder/(name+".png"), folder/(name+".svg")
        verify_style(png, style)
        scan(png, payload)
        root = ET.fromstring(svg.read_text())
        ns = "{http://www.w3.org/2000/svg}"
        links = root.findall(ns+"image")
        assert len(links) == bool(style["percent"]), name
        assert all(link.attrib["{http://www.w3.org/1999/xlink}href"].startswith("data:image/png;base64,")
                   for link in links), name
        output = Path(tmp) / (name+".png")
        subprocess.run([args.rsvg, "-b", "white", "-o", str(output), str(svg)],
                       check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
        scan(output, payload)
print(f"PASS: {len(styled)*2} styled PNG/SVG decodes, frame/quiet-zone/center/alignment geometry and CRC")


def png_rgb_rows(path):
    raw = path.read_bytes()
    assert raw[:8] == b"\x89PNG\r\n\x1a\n"
    offset, compressed = 8, b""
    while offset < len(raw):
        size = struct.unpack_from(">I", raw, offset)[0]
        typ = raw[offset+4:offset+8]
        data = raw[offset+8:offset+8+size]
        assert struct.unpack_from(">I", raw, offset+8+size)[0] == (binascii.crc32(typ + data) & 0xffffffff)
        if typ == b"IHDR":
            width, height, depth, color, compression, filter_method, interlace = struct.unpack(">IIBBBBB", data)
            assert (depth, compression, filter_method, interlace) == (8, 0, 0, 0)
            assert color in (0, 2)
        elif typ == b"IDAT":
            compressed += data
        offset += size + 12
    channels = 3 if color == 2 else 1
    stride = width * channels + 1
    pixels = zlib.decompress(compressed)
    assert len(pixels) == height * stride
    rows = []
    for y in range(height):
        assert pixels[y*stride] == 0
        row = pixels[y*stride+1:(y+1)*stride]
        rows.append(row if channels == 3 else b"".join(bytes([value])*3 for value in row))
    return width, height, rows

detail_cards = json.loads((folder / "details-manifest.json").read_text())
with tempfile.TemporaryDirectory() as tmp:
    for name, payload in detail_cards.items():
        png, svg = folder/(name+".png"), folder/(name+".svg")
        ow, oh, original = png_rgb_rows(folder/(name+"-original.png"))
        w, h, rows = png_rgb_rows(png)
        assert w >= ow and h > oh
        x = (w-ow)//2
        for y in range(oh):
            assert rows[y][:x*3] == b"\xff"*x*3
            assert rows[y][x*3:(x+ow)*3] == original[y], (name, "QR pixel changed")
            assert rows[y][(x+ow)*3:] == b"\xff"*(w-x-ow)*3
        scan(png, payload)
        root = ET.fromstring(svg.read_text())
        assert int(root.attrib['width']) == w and int(root.attrib['height']) == h
        ns = "{http://www.w3.org/2000/svg}"
        assert all(link.attrib["{http://www.w3.org/1999/xlink}href"].startswith("data:image/png;base64,")
                   for link in root.iter(ns+"image"))
        output = Path(tmp)/(name+".png")
        subprocess.run([args.rsvg, "-b", "white", "-o", str(output), str(svg)],
                       check=True, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
        scan(output, payload)
print(f"PASS: {len(detail_cards)*2} details PNG/SVG decodes and unchanged original QR pixels")

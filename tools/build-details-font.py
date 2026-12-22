"""Build the small embedded Vietnamese glyph atlas (dev-only: Pillow + DejaVu Sans).
Usage: python3 tools/build-details-font.py /path/to/DejaVuSans.ttf
Font notice: data/fonts/LICENSE-DejaVu.txt. No external font is loaded at runtime.
"""
import base64, json, sys, unicodedata, zlib
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont

font = ImageFont.truetype(sys.argv[1], 32)
chars = set(chr(x) for x in range(32, 127))
chars.update("àáảãạăằắẳẵặâầấẩẫậèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵđ")
chars.update("–—’")
chars.update(c.upper() for c in list(chars))
compose = {}
glyphs={}
for c in sorted(chars):
    nfd=unicodedata.normalize('NFD', c)
    for i in range(1,len(nfd)):
        compose[unicodedata.normalize('NFC',nfd[:i])+nfd[i:]]=c
    w=max(1,round(font.getlength(c))); h=44
    im=Image.new('L',(w+8,h))
    ImageDraw.Draw(im).text((4,34),c,fill=255,font=font,anchor='ls')
    glyphs[c]=[w,base64.b64encode(zlib.compress(im.tobytes(),9)).decode()]
output={'em':32,'height':44,'padding':4,'compose':compose,'glyphs':glyphs}
Path('data/fonts/details-glyphs.json').write_text(json.dumps(output,ensure_ascii=False,separators=(',',':'))+'\n')

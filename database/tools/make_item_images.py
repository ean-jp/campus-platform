#!/usr/bin/env python3
"""
Generates a flat-illustration SVG for every seeded marketplace item.

Output : public/assets/images/items/<item_id>.svg   (800x600, 4:3 like the cards)
Run    : python3 database/tools/make_item_images.py
These are stand-ins until vendors upload real photos; they live in
public/assets/images (committed to git), NOT public/uploads (git-ignored).
"""
import os

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
OUT = os.path.join(ROOT, 'public', 'assets', 'images', 'items')

# background tints per category (light, lighter)
BG = {
    1: ('#FFE9CC', '#FFF6E8'),  # food
    2: ('#FFE0E6', '#FFF3F5'),  # snacks & drinks
    3: ('#DDEBFF', '#F1F7FF'),  # stationery
    4: ('#F0E1FF', '#F9F3FF'),  # fashion
    5: ('#D9F4EE', '#EFFBF8'),  # electronics
}

# ------------------------------------------------------------------ helpers
# Small drawing helpers: each returns a piece of SVG text (shapes for the product pictures)
def shadow(cx=400, cy=470, rx=210, ry=26):
    return f'<ellipse cx="{cx}" cy="{cy}" rx="{rx}" ry="{ry}" fill="#000" opacity=".10"/>'

def plate(cy=380):
    return (shadow(400, cy + 95, 250, 30) +
            f'<ellipse cx="400" cy="{cy}" rx="250" ry="95" fill="#fff"/>'
            f'<ellipse cx="400" cy="{cy}" rx="250" ry="95" fill="none" stroke="#e3e3e8" stroke-width="6"/>'
            f'<ellipse cx="400" cy="{cy}" rx="190" ry="68" fill="#f6f6f8"/>')

def bowl(fill='#fff', rim='#e3e3e8', cy=330):
    return (shadow(400, 478, 230, 28) +
            f'<path d="M160 {cy} h480 a240 190 0 0 1 -480 0z" fill="{fill}"/>'
            f'<ellipse cx="400" cy="{cy}" rx="240" ry="48" fill="{rim}"/>')

def circle(x, y, r, c, extra=''):
    return f'<circle cx="{x}" cy="{y}" r="{r}" fill="{c}" {extra}/>'

def ell(x, y, rx, ry, c, extra=''):
    return f'<ellipse cx="{x}" cy="{y}" rx="{rx}" ry="{ry}" fill="{c}" {extra}/>'

def rect(x, y, w, h, c, r=0, extra=''):
    return f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="{r}" fill="{c}" {extra}/>'

def path(d, fill='none', stroke=None, sw=0, extra=''):
    s = f' stroke="{stroke}" stroke-width="{sw}" stroke-linecap="round" stroke-linejoin="round"' if stroke else ''
    return f'<path d="{d}" fill="{fill}"{s} {extra}/>'

def dots(points, r, c):
    return ''.join(circle(x, y, r, c) for x, y in points)

def steam(x, y):
    return path(f'M{x} {y} q-18 -30 0 -55 q18 -25 0 -50', stroke='#fff', sw=10, extra='opacity=".85"')

def glass(x, w, top, bottom, fill, taper=40):
    return path(f'M{x} {top} h{w} l-{taper//2} {bottom-top} h-{w-taper} z', fill=fill)

# ------------------------------------------------------------------ motifs
# Motifs: combine the helpers into one picture per food or product
def drumstick(x, y, rot=0):
    return (f'<g transform="translate({x} {y}) rotate({rot})">'
            + ell(0, 0, 70, 45, '#B5651D') + ell(-10, -10, 50, 25, '#C9792B')
            + rect(40, -10, 80, 20, '#F3E3C3', 10) + circle(125, -14, 14, '#F3E3C3') + circle(125, 14, 14, '#F3E3C3')
            + '</g>')

def fish(x, y, c='#C58E4B', s=1.0):
    return (f'<g transform="translate({x} {y}) scale({s})">'
            + ell(0, 0, 130, 55, c) + path('M115 0 l65 -45 v90z', fill=c)
            + path('M-60 -30 q70 -22 150 0', stroke='#a8743a', sw=6)
            + path('M-60 0 q70 -20 150 0', stroke='#a8743a', sw=6)
            + path('M-60 28 q70 -20 150 0', stroke='#a8743a', sw=6)
            + circle(-90, -8, 9, '#fff') + circle(-92, -8, 4, '#222') + '</g>')

def jollof(): return plate() + ell(400, 360, 150, 70, '#E4572E') + ell(400, 335, 120, 50, '#EE6C3A') + \
    dots([(330, 330), (380, 310), (440, 325), (470, 350), (360, 365), (420, 370)], 7, '#F28F5C') + drumstick(540, 330, -25)
def waakye(): return plate() + ell(400, 372, 160, 65, '#6B3A2A') + ell(400, 350, 130, 48, '#7C4630') + \
    ell(330, 335, 38, 28, '#fff') + circle(330, 335, 16, '#F6C343') + \
    ell(480, 345, 55, 28, '#C0392B') + dots([(430, 395), (470, 395), (510, 390)], 9, '#F4D58D')
def banku(): return plate() + fish(380, 372, '#C58E4B', .85) + circle(560, 360, 55, '#F4EAD5') + circle(545, 345, 18, '#fff', 'opacity=".5"')
def fried_rice(): return plate() + ell(400, 360, 160, 68, '#F2D58A') + \
    dots([(330, 335), (380, 320), (440, 335), (470, 355), (350, 372), (420, 375)], 8, '#6BAA4C') + \
    dots([(360, 350), (450, 320), (400, 365)], 11, '#8A4B2B') + dots([(310, 365), (490, 372)], 8, '#E4572E')
def red_red(): return plate() + ell(360, 360, 130, 55, '#B23A1E') + ell(360, 345, 105, 40, '#C9482A') + \
    dots([(320, 345), (350, 335), (390, 350), (370, 365), (330, 365)], 8, '#E8C97A') + \
    ''.join(ell(520, 330 + i * 38, 62, 20, '#F3C23E', f'transform="rotate(-18 520 {330 + i*38})"') for i in range(3)) + \
    ''.join(ell(520, 336 + i * 38, 62, 8, '#D9A21B', f'transform="rotate(-18 520 {336 + i*38})"') for i in range(3))
def kenkey(): return plate() + path('M250 400 q70 -110 140 0 q-70 40 -140 0z', fill='#EAD9A8') + \
    path('M270 395 q50 -70 100 0', stroke='#C8B57F', sw=6) + fish(520, 360, '#B87333', .6) + dots([(430, 420), (460, 428)], 10, '#C0392B')
def plain_rice(): return plate() + ell(350, 360, 120, 60, '#FFFFFF', 'stroke="#e3e3e8" stroke-width="4"') + \
    dots([(310, 345), (350, 335), (390, 350), (330, 375), (370, 378)], 5, '#ececf0') + \
    ell(500, 370, 80, 38, '#C9482A') + ell(500, 358, 60, 24, '#E0603A')
def salad(): return bowl('#fff', '#E5F2DA') + ell(400, 332, 225, 40, '#79B957') + \
    dots([(300, 325), (340, 340), (420, 322), (480, 338)], 24, '#E4572E') + ell(430, 335, 40, 28, '#fff') + circle(430, 335, 14, '#F6C343') + \
    dots([(360, 320), (500, 320)], 18, '#9BD07A')

def pie(): return shadow() + path('M170 380 q40 -190 230 -190 q190 0 230 190 q-40 70 -230 70 q-190 0 -230 -70z', fill='#D79A3E') + \
    path('M170 380 q40 -150 230 -150 q190 0 230 150', fill='#E8B25B') + \
    ''.join(path(f'M{250 + i*55} {330 - abs(i-3)*8} l10 40', stroke='#B97A24', sw=7) for i in range(7)) + \
    path('M180 378 q220 70 440 0', stroke='#B97A24', sw=8)
def samosa(): return shadow() + ''.join(
    f'<g transform="translate({x} {y})">' + path('M0 -85 L95 70 H-95z', fill='#D9923A') + path('M0 -62 L66 52 H-66z', fill='#E9AE5B') + '</g>'
    for x, y in [(250, 360), (550, 360), (400, 300)]) + ell(400, 450, 80, 16, '#7BAA46')
def doughnut(): return shadow() + circle(400, 320, 175, '#D9923A') + circle(400, 300, 175, '#E8B25B') + \
    circle(400, 300, 150, '#F7A8C0') + circle(400, 300, 58, '#FFF6E8') + \
    dots([(300, 230), (360, 190), (470, 200), (520, 260), (290, 320), (330, 380), (480, 380), (520, 330)], 7, '#fff')
def bofrot(): return shadow() + ''.join(circle(x, y, 62, '#D9923A') + circle(x - 8, y - 10, 50, '#E8B25B')
                                        for x, y in [(290, 380), (400, 400), (510, 380), (345, 300), (455, 300), (400, 220)])
def spring_rolls(): return shadow() + ''.join(
    f'<g transform="translate(400 {y}) rotate({r})">' + rect(-190, -34, 380, 68, '#D9923A', 34) + rect(-190, -34, 380, 34, '#E8B25B', 34) + '</g>'
    for y, r in [(260, -6), (350, 4), (440, -3)]) + ell(640, 430, 60, 22, '#C0392B')
def peanuts(): return shadow() + path('M250 130 h300 l30 350 h-360z', fill='#E0B04A') + path('M250 130 h300 l8 60 h-316z', fill='#C9962F') + \
    rect(300, 250, 200, 120, '#fff', 14) + ell(400, 310, 55, 30, '#C58E4B') + ell(400, 310, 25, 20, '#E8C27A') + \
    ''.join(ell(x, y, 22, 14, '#D9A45C', f'transform="rotate({r} {x} {y})"') for x, y, r in [(170, 470, 20), (200, 495, 160), (610, 480, 30)])
def plantain_chips(): return bowl('#E0A33A', '#F1C45E') + ''.join(
    circle(x, y, 42, '#F6D26B') + circle(x, y, 30, '#EFC04A') for x, y in [(330, 320), (400, 305), (470, 322), (365, 348), (435, 345), (500, 340), (300, 345)])
def fruit_cup(): return shadow() + glass(270, 260, 190, 470, '#fff', 50) + \
    path('M285 260 h230 l-30 190 h-170z', fill='#FFE6EA') + rect(318, 285, 70, 70, '#FF6B81', 10) + rect(410, 300, 70, 60, '#FFC857', 10) + \
    rect(350, 370, 80, 55, '#6BCB77', 10) + ell(400, 190, 135, 22, '#fff', 'opacity=".9"')
def iced_coffee(): return shadow() + glass(290, 220, 150, 470, '#E9F4F7', 50) + path('M303 230 h194 l-30 230 h-134z', fill='#6F4E37') + \
    path('M303 230 h194 l-8 60 h-178z', fill='#8B6A4F') + rect(325, 255, 52, 52, '#fff', 8, 'opacity=".75" transform="rotate(12 351 281)"') + \
    rect(420, 300, 50, 50, '#fff', 8, 'opacity=".75" transform="rotate(-10 445 325)"') + path('M440 150 l40 -90', stroke='#E4572E', sw=14)
def smoothie(): return shadow() + glass(290, 220, 170, 470, '#fff', 50) + path('M302 230 h196 l-30 230 h-136z', fill='#FFB627') + \
    path('M302 230 h196 l-6 50 h-184z', fill='#FFCB5C') + path('M450 170 l30 -100 h40', stroke='#E4572E', sw=14) + circle(520, 70, 6, '#E4572E') + \
    path('M270 480 q130 40 260 0', stroke='#6BAA4C', sw=0)
def sobolo(): return shadow() + rect(325, 270, 150, 220, '#8E1B3A', 36) + rect(360, 130, 80, 150, '#8E1B3A', 18) + rect(352, 100, 96, 44, '#C9C9D2', 10) + \
    rect(325, 330, 150, 90, '#fff', 0, 'opacity=".9"') + path('M345 375 h110', stroke='#8E1B3A', sw=10) + path('M365 400 h70', stroke='#C0486A', sw=8)
def orange_juice(): return shadow() + glass(290, 220, 190, 470, '#fff', 50) + path('M302 270 h196 l-26 190 h-144z', fill='#FF9F1C') + \
    circle(560, 400, 62, '#FFB347') + circle(560, 400, 48, '#FFD08A') + path('M560 352 v96 M512 400 h96 M526 366 l68 68 M594 366 l-68 68', stroke='#FFB347', sw=5)
def hot_choc(): return shadow() + path('M260 230 h260 v170 a130 90 0 0 1 -260 0z', fill='#fff') + \
    path('M520 270 h40 a50 50 0 0 1 0 100 h-45', stroke='#fff', sw=24) + ell(390, 232, 130, 24, '#5A3825') + ell(390, 232, 95, 14, '#7B4F34') + \
    steam(350, 190) + steam(430, 200) + path('M260 330 h260', stroke='#C0486A', sw=14)
def water(): return shadow() + rect(325, 260, 150, 230, '#BEE3F8', 36, 'opacity=".95"') + rect(360, 150, 80, 120, '#BEE3F8', 18) + \
    rect(352, 120, 96, 44, '#2B6CB0', 10) + rect(325, 340, 150, 70, '#2B6CB0', 0) + path('M345 375 h110', stroke='#fff', sw=10) + \
    path('M345 300 q55 -20 110 0', stroke='#fff', sw=6, extra='opacity=".6"')

def notebook(): return shadow() + rect(250, 100, 300, 380, '#2F5BEA', 14) + rect(250, 100, 40, 380, '#1E3FAF', 14) + \
    rect(330, 170, 170, 120, '#fff', 10) + path('M350 205 h130 M350 235 h130 M350 265 h90', stroke='#B8C6F5', sw=8) + path('M520 100 v140 l-22 -24 l-22 24 v-140z', fill='#F6C343')
def pens(): return shadow() + ''.join(
    f'<g transform="translate({x} 300) rotate({r})">' + rect(-18, -200, 36, 330, '#fff', 8) + rect(-18, -200, 36, 90, '#2F5BEA', 8) +
    path('M-18 130 L0 190 L18 130z', fill='#F3E3C3') + path('M-6 172 L0 190 L6 172z', fill='#222') + rect(-8, -150, 16, 60, '#fff', 4, 'opacity=".6"') + '</g>'
    for x, r in [(240, -14), (320, -6), (400, 0), (480, 6), (560, 14)])
def highlighters(): return shadow() + ''.join(
    f'<g transform="translate({x} 300) rotate({r})">' + rect(-30, -90, 60, 220, c, 12) + rect(-24, -170, 48, 90, c, 6, 'opacity=".75"') + rect(-30, -90, 60, 50, '#fff', 0, 'opacity=".35"') + '</g>'
    for x, r, c in [(220, -12, '#FFD93D'), (310, -6, '#6BCB77'), (400, 0, '#FF6B9A'), (490, 6, '#4D96FF'), (580, 12, '#FF9F45')])
def calculator(): return shadow() + rect(270, 90, 260, 400, '#2D3142', 28) + rect(298, 120, 204, 80, '#B7E4C7', 10) + path('M320 180 h60', stroke='#2D6A4F', sw=10) + \
    ''.join(rect(298 + c * 53, 232 + r * 58, 44, 44, ('#EF476F' if (r, c) == (3, 3) else '#8D99AE'), 10) for r in range(4) for c in range(4))
def sticky(): return shadow() + ''.join(
    f'<g transform="translate({x} {y}) rotate({r})">' + rect(-95, -95, 190, 190, c, 6) + rect(-95, 60, 190, 35, '#000', 0, 'opacity=".07"') + path('M-60 -30 h110 M-60 0 h80', stroke='#000', sw=8, extra='opacity=".15"') + '</g>'
    for x, y, r, c in [(310, 330, -8, '#FFE066'), (490, 320, 7, '#FF9AA2'), (400, 220, -2, '#9AE6B4')])
def printing(): return shadow() + rect(240, 250, 320, 190, '#4A5568', 24) + rect(270, 170, 260, 100, '#fff', 6) + path('M290 200 h220 M290 225 h160', stroke='#CBD5E0', sw=8) + \
    rect(290, 380, 220, 100, '#fff', 6) + path('M310 410 h180 M310 435 h120', stroke='#CBD5E0', sw=8) + circle(520, 300, 12, '#68D391') + rect(270, 290, 170, 16, '#2D3748', 8)
def usb(): return shadow() + rect(280, 220, 260, 150, '#2B2D42', 26) + rect(520, 250, 120, 90, '#C9C9D2', 6) + rect(545, 270, 22, 18, '#2B2D42') + rect(585, 270, 22, 18, '#2B2D42') + \
    circle(340, 295, 22, '#EF476F') + path('M390 295 h100', stroke='#8D99AE', sw=10)
def pencil_case(): return shadow() + rect(180, 230, 440, 200, '#EF476F', 70) + path('M200 330 h400', stroke='#C72F55', sw=8) + rect(520, 300, 36, 70, '#FFD166', 18) + path('M180 330 h440', stroke='#C72F55', sw=0) + \
    ''.join(path(f'M{250 + i*40} 200 v-60', stroke=c, sw=18) for i, c in enumerate(['#4D96FF', '#6BCB77', '#FFD93D', '#FF9F45']))

def kente_stripes(x, y, w, h, rot=0):
    cols = ['#E8B923', '#C0392B', '#1E8449', '#111', '#E8B923', '#C0392B']
    sw = w / len(cols)
    return ''.join(rect(x + i * sw, y, sw + 1, h, c, 0) for i, c in enumerate(cols))
def bracelet(): return shadow() + circle(400, 290, 170, '#C0392B') + \
    circle(400, 290, 170, 'none', 'stroke="#E8B923" stroke-width="64"') + circle(400, 290, 170, 'none', 'stroke="#1E8449" stroke-width="64" stroke-dasharray="60 160" stroke-dashoffset="20"') + \
    circle(400, 290, 170, 'none', 'stroke="#111" stroke-width="64" stroke-dasharray="26 200" stroke-dashoffset="140"') + circle(400, 290, 106, '#F9F3FF') + circle(400, 290, 138, 'none', 'stroke="#C0392B" stroke-width="8" opacity=".7"')
def tote(): return shadow() + path('M310 210 q0 -130 90 -130 q90 0 90 130', stroke='#8B5E3C', sw=22) + rect(230, 200, 340, 280, '#F3E3C3', 14) + \
    '<g clip-path="url(#tc)">' + kente_stripes(230, 380, 340, 100) + '</g><clipPath id="tc"><rect x="230" y="200" width="340" height="280" rx="14"/></clipPath>' + \
    path('M250 300 h300', stroke='#E8B923', sw=0) + rect(230, 372, 340, 12, '#111')
def hoodie(): return shadow(400, 490, 230, 24) + path('M290 130 q110 50 220 0 l130 90 l-60 80 l-50 -30 v230 h-240 v-230 l-50 30 l-60 -80z', fill='#6C5CE7') + \
    path('M290 130 q110 80 220 0 q-30 -50 -110 -50 q-80 0 -110 50z', fill='#4B3FC4') + path('M360 190 v90 M440 190 v90', stroke='#fff', sw=8) + \
    rect(320, 340, 160, 80, '#5A4BD6', 18) + path('M170 220 l50 -30', stroke='#fff', sw=0)
def beaded_necklace():
    import math
    beads = ''.join(circle(400 + 220 * math.cos(math.radians(a)), 150 + 290 * math.sin(math.radians(a)), 22,
                           ['#E8B923', '#C0392B', '#1E8449', '#111', '#4D96FF'][i % 5]) for i, a in enumerate(range(20, 161, 10)))
    return shadow(400, 480, 150, 14) + beads + circle(400, 445, 38, '#E8B923') + circle(400, 445, 18, '#C0392B')
def cap(): return shadow() + path('M200 360 q0 -190 200 -190 q200 0 200 190z', fill='#2D9CDB') + path('M200 360 h400 q-40 40 -200 40 q-160 0 -200 -40z', fill='#1B6FA3') + \
    path('M590 365 q130 5 170 40 q-80 40 -200 5z', fill='#1B6FA3') + circle(400, 160, 20, '#1B6FA3') + path('M400 175 v185 M300 200 q-20 80 -30 160 M500 200 q20 80 30 160', stroke='#1B6FA3', sw=6)
def bowtie(): return shadow() + path('M390 300 L190 190 v220z', fill='#C0392B') + path('M410 300 L610 190 v220z', fill='#C0392B') + \
    '<g clip-path="url(#bw)">' + kente_stripes(190, 190, 420, 220) + '</g><clipPath id="bw"><path d="M390 300 L190 190 v220z M410 300 L610 190 v220z"/></clipPath>' + \
    rect(370, 260, 60, 80, '#8E2A1E', 14)
def backpack(): return shadow() + rect(250, 150, 300, 340, '#2A9D8F', 70) + path('M330 150 q0 -70 70 -70 q70 0 70 70', stroke='#1F7A70', sw=22) + \
    rect(300, 330, 200, 130, '#228176', 26) + rect(340, 360, 120, 18, '#E9C46A', 9) + rect(250, 270, 300, 14, '#1F7A70') + rect(190, 300, 55, 130, '#228176', 22) + rect(555, 300, 55, 130, '#228176', 22)

def charger(): return shadow() + rect(300, 190, 200, 200, '#fff', 26, 'stroke="#d9d9e0" stroke-width="6"') + rect(355, 390, 90, 36, '#C9C9D2', 6) + \
    path('M400 426 v50 q0 50 -90 60', stroke='#2D3142', sw=16) + rect(375, 130, 14, 60, '#9AA0AE', 3) + rect(411, 130, 14, 60, '#9AA0AE', 3) + circle(400, 290, 22, '#2D3142')
def earphones(): return shadow() + path('M320 250 q-10 150 70 190 q60 20 70 -60', stroke='#2D3142', sw=12) + path('M480 250 q10 150 -70 190', stroke='#2D3142', sw=0) + \
    ''.join(circle(x, 230, 52, '#fff', 'stroke="#d9d9e0" stroke-width="6"') + circle(x, 230, 22, '#2D3142') for x in (300, 500)) + \
    path('M300 282 q10 150 100 150 q90 0 100 -150', stroke='#2D3142', sw=10) + circle(400, 440, 16, '#EF476F')
def power_bank(): return shadow() + rect(270, 120, 260, 350, '#2D3142', 36) + rect(298, 150, 204, 14, '#4D96FF', 7) + \
    ''.join(rect(318 + i * 52, 210, 40, 22, '#6BCB77' if i < 3 else '#4A5068', 8) for i in range(4)) + rect(320, 360, 160, 60, '#3B4058', 12) + rect(365, 370, 70, 24, '#161824', 8)
def phone_case(): return shadow() + rect(290, 70, 220, 410, '#EF476F', 44) + rect(312, 92, 176, 366, '#2D3142', 30) + rect(326, 106, 148, 338, '#8EC9F5', 20) + \
    rect(318, 100, 78, 78, '#EF476F', 22) + circle(342, 126, 15, '#2D3142') + circle(372, 126, 15, '#2D3142')
def laptop_stand(): return shadow(400, 490, 260, 24) + path('M260 460 L350 190 h100 L540 460', stroke='#A0A7B8', sw=22) + rect(210, 160, 380, 44, '#C9CED9', 12) + \
    rect(240, 90, 320, 80, '#3B4058', 12, 'opacity=".95"') + rect(250, 100, 300, 60, '#8EC9F5', 8) + rect(250, 455, 300, 20, '#8E96A8', 8)
def speaker(): return shadow() + rect(180, 190, 440, 250, '#2D3142', 120) + circle(290, 315, 76, '#161824') + circle(290, 315, 46, '#4D96FF') + circle(290, 315, 16, '#161824') + \
    circle(480, 270, 28, '#161824') + circle(480, 360, 28, '#161824') + circle(540, 315, 28, '#161824') + rect(360, 215, 50, 10, '#EF476F', 5)
def earbuds(): return shadow() + rect(210, 260, 380, 210, '#fff', 60, 'stroke="#d9d9e0" stroke-width="6"') + path('M210 340 h380', stroke='#d9d9e0', sw=6) + \
    ''.join(f'<g transform="translate({x} 170) rotate({r})">' + ell(0, 0, 44, 52, '#fff', 'stroke="#d9d9e0" stroke-width="6"') + rect(-12, 30, 24, 110, '#fff', 12, 'stroke="#d9d9e0" stroke-width="6"') + '</g>'
            for x, r in [(330, -12), (470, 12)]) + circle(400, 400, 12, '#68D391')
def textbook(): return shadow() + rect(240, 110, 320, 380, '#1D3557', 14) + rect(240, 110, 40, 380, '#14243D', 14) + rect(250, 470, 300, 22, '#F1FAEE', 6) + \
    rect(310, 170, 200, 70, '#F1FAEE', 8) + path('M330 195 h160 M330 218 h110', stroke='#1D3557', sw=8) + circle(410, 330, 50, '#E63946') + path('M385 330 h50 M410 305 v50', stroke='#F1FAEE', sw=10)
def chinchin(): return shadow() + path('M250 130 h300 l30 350 h-360z', fill='#F4A261') + path('M250 130 h300 l8 60 h-316z', fill='#E76F51') + \
    rect(300, 250, 200, 120, '#fff', 14) + ''.join(rect(x, y, 34, 34, '#D9923A', 6, f'transform="rotate({r} {x+17} {y+17})"') for x, y, r in [(330, 290, 15), (375, 280, -10), (420, 295, 25), (350, 330, -20), (400, 330, 10)]) + \
    ''.join(rect(x, y, 30, 30, '#E8B25B', 6, f'transform="rotate({r} {x+15} {y+15})"') for x, y, r in [(170, 460, 20), (205, 490, -15), (600, 470, 30)])
def desk_lamp(): return shadow() + ell(400, 470, 120, 24, '#4A5068') + rect(388, 280, 24, 190, '#8E96A8', 8) + path('M400 290 L520 140', stroke='#8E96A8', sw=22) + \
    path('M520 140 l-140 -20 l-30 70 l140 40z', fill='#FFD166') + path('M345 190 l-40 110 h80z', fill='#FFE8A3', extra='opacity=".6"') + circle(400, 290, 24, '#2D3142')

# ------------------------------------------------------------------ catalogue
ITEMS = {
    1: (1, jollof), 2: (1, waakye), 3: (1, banku), 4: (1, fried_rice), 5: (1, red_red), 6: (1, kenkey), 7: (1, plain_rice), 8: (1, salad),
    9: (2, pie), 10: (2, samosa), 11: (2, doughnut), 12: (2, bofrot), 13: (2, spring_rolls), 14: (2, peanuts), 15: (2, plantain_chips), 16: (2, fruit_cup),
    17: (2, iced_coffee), 18: (2, smoothie), 19: (2, sobolo), 20: (2, orange_juice), 21: (2, hot_choc), 22: (2, water),
    23: (3, notebook), 24: (3, pens), 25: (3, highlighters), 26: (3, calculator), 27: (3, sticky), 28: (3, printing), 29: (3, usb), 30: (3, pencil_case),
    31: (4, bracelet), 32: (4, tote), 33: (4, hoodie), 34: (4, beaded_necklace), 35: (4, cap), 36: (4, bowtie), 37: (4, backpack),
    38: (5, charger), 39: (5, earphones), 40: (5, power_bank), 41: (5, phone_case), 42: (5, laptop_stand), 43: (5, speaker),
    101: (5, earbuds), 102: (3, textbook), 103: (2, chinchin), 104: (5, desk_lamp),
}

def svg_for(item_id, cat, fn):
    c1, c2 = BG[cat]
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 600" role="img">'
            f'<defs><radialGradient id="g{item_id}" cx="50%" cy="42%" r="75%"><stop offset="0" stop-color="{c2}"/><stop offset="1" stop-color="{c1}"/></radialGradient></defs>'
            f'<rect width="800" height="600" fill="url(#g{item_id})"/>'
            f'{fn()}</svg>\n')

if __name__ == '__main__':
    os.makedirs(OUT, exist_ok=True)
    for item_id, (cat, fn) in ITEMS.items():
        with open(os.path.join(OUT, f'{item_id}.svg'), 'w', encoding='utf-8') as f:
            f.write(svg_for(item_id, cat, fn))
    print(f'wrote {len(ITEMS)} images to {OUT}')

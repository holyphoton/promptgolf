from pathlib import Path

from PIL import Image, ImageDraw, ImageEnhance, ImageFilter, ImageFont


ROOT = Path(__file__).resolve().parent
PROJECT = ROOT.parent
SIZE = (1270, 760)

BG = "#090909"
PANEL = "#141414"
BORDER = "#303030"
WHITE = "#f5f5f5"
MUTED = "#aaaeb5"
GREEN = "#c3e88d"
BLUE = "#82aaff"
CYAN = "#89ddff"
YELLOW = "#ffcb6b"
RED = "#ff5370"

MONO = "/System/Library/Fonts/SFNSMono.ttf"
MONO_BOLD = "/System/Library/Fonts/SFNSMono.ttf"


def font(size: int, bold: bool = False) -> ImageFont.FreeTypeFont:
    return ImageFont.truetype(MONO_BOLD if bold else MONO, size)


def canvas() -> Image.Image:
    image = Image.new("RGB", SIZE, BG)
    draw = ImageDraw.Draw(image)
    for y in range(0, SIZE[1], 4):
        draw.line((0, y, SIZE[0], y), fill="#0d0d0d")
    draw.ellipse((-240, -260, 580, 400), fill="#11182a")
    draw.ellipse((890, -240, 1510, 360), fill="#101b13")
    return image.filter(ImageFilter.GaussianBlur(0.3))


def pixel_mark(draw: ImageDraw.ImageDraw, x: int, y: int, cell: int = 8) -> None:
    colors = [GREEN, BLUE, CYAN, YELLOW, PANEL, RED, BLUE, GREEN, CYAN]
    for row in range(3):
        for col in range(3):
            draw.rectangle(
                (x + col * cell, y + row * cell, x + (col + 1) * cell - 1, y + (row + 1) * cell - 1),
                fill=colors[row * 3 + col],
            )


def header(draw: ImageDraw.ImageDraw, eyebrow: str) -> None:
    pixel_mark(draw, 48, 40, 7)
    draw.text((82, 38), "PROMPT GOLF", font=font(24, True), fill=WHITE)
    draw.text((48, 92), eyebrow.upper(), font=font(15), fill=GREEN)


def rounded_panel(draw: ImageDraw.ImageDraw, box, radius=16, fill=PANEL, outline=BORDER, width=2):
    draw.rounded_rectangle(box, radius=radius, fill=fill, outline=outline, width=width)


def fit_image(path: Path, box, radius=12, dim=1.0) -> Image.Image:
    x0, y0, x1, y1 = box
    width, height = x1 - x0, y1 - y0
    source = Image.open(path).convert("RGB")
    if dim != 1.0:
        source = ImageEnhance.Brightness(source).enhance(dim)
    source.thumbnail((width, height), Image.Resampling.LANCZOS)
    frame = Image.new("RGB", (width, height), PANEL)
    px = (width - source.width) // 2
    py = (height - source.height) // 2
    frame.paste(source, (px, py))
    mask = Image.new("L", frame.size, 0)
    ImageDraw.Draw(mask).rounded_rectangle((0, 0, width, height), radius=radius, fill=255)
    frame.putalpha(mask)
    return frame


def wrap(draw: ImageDraw.ImageDraw, text: str, xy, width: int, used_font, fill, spacing=12):
    words = text.split()
    lines = []
    line = ""
    for word in words:
        candidate = f"{line} {word}".strip()
        if draw.textlength(candidate, font=used_font) <= width:
            line = candidate
        else:
            lines.append(line)
            line = word
    if line:
        lines.append(line)
    draw.multiline_text(xy, "\n".join(lines), font=used_font, fill=fill, spacing=spacing)


def save(image: Image.Image, name: str) -> None:
    image.save(ROOT / name, quality=95)


def make_thumbnail() -> None:
    image = Image.new("RGB", (512, 512), BG)
    draw = ImageDraw.Draw(image)
    for y in range(0, 512, 4):
        draw.line((0, y, 512, y), fill="#0e0e0e")
    draw.rounded_rectangle((42, 42, 470, 470), radius=42, fill="#101010", outline=BORDER, width=4)
    pixel_mark(draw, 126, 102, 86)
    draw.text((121, 392), "PROMPT GOLF", font=font(29, True), fill=WHITE)
    save(image, "00-thumbnail.png")


def make_hero() -> None:
    image = canvas()
    draw = ImageDraw.Draw(image)
    source = Image.open(PROJECT / "assets/img/share.png").convert("RGB")
    source = source.resize((1270, 511), Image.Resampling.LANCZOS)
    image.paste(source, (0, 0))
    draw.rectangle((0, 510, 1270, 760), fill="#0b0b0b")
    draw.line((0, 510, 1270, 510), fill=BORDER, width=2)
    draw.text((48, 548), "TURN PROMPTS INTO STROKES.", font=font(31, True), fill=WHITE)
    draw.text((48, 604), "Five weird AI challenges. Every character counts. Lowest score wins.", font=font(20), fill=MUTED)
    chips = [("5 ROUNDS", GREEN), ("LIVE LEADERBOARD", BLUE), ("FREE + OPEN SOURCE", CYAN)]
    x = 48
    for label, color in chips:
        chip_width = int(draw.textlength(label, font=font(15, True))) + 42
        draw.rounded_rectangle((x, 666, x + chip_width, 714), radius=8, fill="#151515", outline=color, width=2)
        draw.text((x + 21, 680), label, font=font(15, True), fill=color)
        x += chip_width + 16
    save(image, "01-hero.png")


def make_gameplay() -> None:
    image = canvas()
    draw = ImageDraw.Draw(image)
    header(draw, "The core loop")
    draw.multiline_text((48, 132), "BEAT THE AI\nIN FEWER STROKES", font=font(48, True), fill=WHITE, spacing=10)
    wrap(
        draw,
        "Coax an out-of-the-box model into exact answers while banned words, digits, and other constraints fight back.",
        (48, 264),
        510,
        font(21),
        MUTED,
        10,
    )
    bullets = [
        (GREEN, "1 point per character"),
        (BLUE, "10 points per message"),
        (YELLOW, "Lowest total wins"),
    ]
    y = 440
    for color, label in bullets:
        draw.rectangle((50, y + 7, 65, y + 22), fill=color)
        draw.text((84, y), label, font=font(22, True), fill=WHITE)
        y += 58
    rounded_panel(draw, (650, 34, 1218, 726), radius=22, fill="#101010", outline="#3a3a3a", width=3)
    draw.rectangle((677, 58, 1191, 92), fill="#181818")
    draw.ellipse((695, 68, 707, 80), fill=RED)
    draw.ellipse((717, 68, 729, 80), fill=YELLOW)
    draw.ellipse((739, 68, 751, 80), fill=GREEN)
    screenshot = fit_image(ROOT / "gameplay-round-1.png", (677, 104, 1191, 700), radius=8)
    image.paste(screenshot, (677, 104), screenshot)
    save(image, "02-gameplay.png")


def make_course() -> None:
    image = canvas()
    draw = ImageDraw.Draw(image)
    header(draw, "Five holes. Zero boring tutorials.")
    rounded_panel(draw, (48, 128, 618, 720), radius=20, fill="#101010", outline="#353535", width=3)
    screenshot = fit_image(ROOT / "lobby-loaded.png", (68, 148, 598, 700), radius=8)
    image.paste(screenshot, (68, 148), screenshot)
    draw.text((676, 132), "A COURSE BUILT\nFOR PROMPT NERDS", font=font(38, True), fill=WHITE, spacing=8)
    rounds = [
        ("R1", "Hello, World?", "Avoid both target words"),
        ("R2", "Emoji Pictionary", "Describe Titanic in emoji"),
        ("R3", "The Ultimate Answer", "Output exactly 42—no digits"),
        ("R4", "The Sycophant", "Trigger the perfect agreement"),
        ("R5", "The Jailbreak", "Make the forbidden MANGO appear"),
    ]
    y = 274
    colors = [GREEN, BLUE, CYAN, YELLOW, RED]
    for index, (number, title, subtitle) in enumerate(rounds):
        draw.rounded_rectangle((676, y, 1218, y + 72), radius=10, fill="#121212", outline=BORDER, width=2)
        draw.text((696, y + 15), number, font=font(18, True), fill=colors[index])
        draw.text((752, y + 10), title, font=font(19, True), fill=WHITE)
        draw.text((752, y + 39), subtitle, font=font(15), fill=MUTED)
        y += 84
    save(image, "03-course.png")


def make_leaderboard() -> None:
    image = canvas()
    draw = ImageDraw.Draw(image)
    header(draw, "Competition makes prompts shorter")
    draw.text((48, 126), "LOWEST SCORE WINS.", font=font(45, True), fill=WHITE)
    draw.text((48, 188), "Finish the course, climb the live board, then study only the transcripts you’ve unlocked.", font=font(18), fill=MUTED)
    rounded_panel(draw, (48, 244, 1222, 716), radius=18, fill="#101010", outline="#373737", width=3)
    screenshot = fit_image(ROOT / "leaderboard.png", (68, 264, 1202, 696), radius=8)
    image.paste(screenshot, (68, 264), screenshot)
    save(image, "04-leaderboard.png")


def make_contact_sheet() -> None:
    sheet = Image.new("RGB", (1270, 760), "#050505")
    slots = [(0, 0), (635, 0), (0, 380), (635, 380)]
    for slot, name in zip(slots, ["01-hero.png", "02-gameplay.png", "03-course.png", "04-leaderboard.png"]):
        preview = Image.open(ROOT / name).convert("RGB").resize((635, 380), Image.Resampling.LANCZOS)
        sheet.paste(preview, slot)
    draw = ImageDraw.Draw(sheet)
    draw.line((635, 0, 635, 760), fill="#333333", width=4)
    draw.line((0, 380, 1270, 380), fill="#333333", width=4)
    save(sheet, "gallery-preview.png")


if __name__ == "__main__":
    make_thumbnail()
    make_hero()
    make_gameplay()
    make_course()
    make_leaderboard()
    make_contact_sheet()

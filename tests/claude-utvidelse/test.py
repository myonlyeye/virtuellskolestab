"""Kontrollerer at Claude-utvidelsen gir det samme som WordPress-utvidelsen, og prøver hele stab.py."""

import json
import os
import pathlib
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile

HER = pathlib.Path(__file__).parent
ROT = HER.parent.parent
UTVIDELSE = ROT / "claude-utvidelse/virtuell-skolestab"
SKRIPT = UTVIDELSE / "skills/skolesjef/scripts"
sys.path.insert(0, str(SKRIPT))
sys.dont_write_bytecode = True
import docx_bygger  # noqa: E402
import ros  # noqa: E402
import stab  # noqa: E402

feil = 0


def sjekk(navn, ok, forklaring=""):
    global feil
    print(("OK    " if ok else "FEIL  ") + navn + (f": {forklaring}" if not ok and forklaring else ""))
    feil += not ok


def deler(sti):
    with zipfile.ZipFile(sti) as z:
        return {n: z.read(n).decode() for n in z.namelist()}


def like_docx(navn, a, b):
    a, b = deler(a), deler(b)
    sjekk(f"{navn}: samme deler i pakken", sorted(a) == sorted(b))
    for n in a:
        x, y = (re.sub(r"\d{4}-\d\d-\d\dT[\d:]+Z", "", d.get(n, "")) for d in (a, b))
        ulik = next((i for i, (p, q) in enumerate(zip(x, y)) if p != q), min(len(x), len(y)))
        sjekk(f"{navn}: {n}", x == y, f"PHP «{x[ulik-60:ulik+60]}» mot Python «{y[ulik-60:ulik+60]}»")


with tempfile.TemporaryDirectory() as tmp:
    tmp = pathlib.Path(tmp)
    lang = "Dette er en helt vanlig setning i et saksframlegg om skolestruktur i Fjellbygda. " * 40
    dokumenter = [
        ["...", ""], ["# Tittel\n\n…", ""], [lang, ""], [lang + "\n\n...\n\nmer", ""], [lang + "\n\n[…]\n", ""],
        [lang + "\n\nResten av dokumentet er uendret.", ""], [lang + "\n[Uendret fra utkastet]\n", ""],
        [lang[:900], lang], [lang + " Vi venter ... og ser.", ""], [lang + "\nResten av saken gjelder skyss.", ""],
    ]
    (tmp / "dokumenter.json").write_text(json.dumps(dokumenter), encoding="utf-8")
    subprocess.run(["php", HER / "fasit.php", tmp], check=True)

    docx_bygger.lag((HER / "eksempel.md").read_text(encoding="utf-8"), tmp / "eksempel-py.docx", "Tittel & 'test'")
    like_docx("Eksempelet", tmp / "eksempel-php.docx", tmp / "eksempel-py.docx")

    tekst = (HER / "ros-tekst.md").read_text(encoding="utf-8")
    data = json.loads((HER / "ros-data.json").read_text(encoding="utf-8"))
    r = ros.normaliser(tekst, data)
    sak = {"tittel": "T", "verktoy": "Fjellapp", "leverandor": "Fjellapp AS", "kommune": "Fjellbygda"}
    for navn, fikk in (("ros", ros.render(r)), ("lev", ros.leverandorsporsmal_dok(r, sak)), ("uavklart", ros.uavklart_dok(r, sak))):
        sjekk(f"ROS-teksten «{navn}» er lik", fikk == (tmp / f"{navn}-php.md").read_text(encoding="utf-8"))
    docx_bygger.lag(ros.render(r), tmp / "ros-py.docx", "ROS")
    like_docx("ROS", tmp / "ros-php.docx", tmp / "ros-py.docx")

    svar = [(lambda p: "helt" if not p else "feil" if p[1] else "merk")(stab.ufullstendig(*d)) for d in dokumenter]
    fasit = json.loads((tmp / "ufullstendig-php.json").read_text())
    sjekk("Kontrollen av hele dokumenter er lik", svar == fasit, f"{svar} mot {fasit}")
    sjekk("Kontrollen finner feilene", svar == ["feil", "feil", "helt", "feil", "feil", "feil", "feil", "merk", "helt", "helt"], str(svar))

    # De genererte filene skal være oppdatert.
    ny = tmp / "ny"
    subprocess.run(["php", ROT / "bin/bygg-claude-utvidelse.php", ny], check=True, stdout=subprocess.DEVNULL)
    for f in sorted(p for p in ny.rglob("*") if p.is_file()):
        lagret = UTVIDELSE / f.relative_to(ny)
        if not lagret.exists() or lagret.read_bytes() != f.read_bytes():
            sjekk(f"{f.relative_to(ny)} er oppdatert", False, "kjør php bin/bygg-claude-utvidelse.php")
    sjekk("Alle agentene er laget fra rollene", len(list((UTVIDELSE / "agents").glob("*.md"))) == len(list((ny / "agents").glob("*.md"))))
    versjon = json.loads((UTVIDELSE / ".claude-plugin/plugin.json").read_text())["version"]
    php = (ROT / "virtuell-skolestab/virtuell-skolestab.php").read_text(encoding="utf-8")
    sjekk("Samme versjonsnummer i de to utgavene", f"Version: {versjon}" in re.sub(r"[ \t]+", " ", php), versjon)
    roller = {p.stem for p in (UTVIDELSE / "agents").glob("*.md")}
    skolesjef = (UTVIDELSE / "skills/skolesjef/SKILL.md").read_text(encoding="utf-8")
    sjekk("Skolesjefen kjenner hele staben", all(f"- `{x}`" in skolesjef for x in roller), str([x for x in roller if f"- `{x}`" not in skolesjef]))

    def kjor(*a):
        p = subprocess.run([sys.executable, "-B", SKRIPT / "stab.py", *map(str, a)], capture_output=True, text=True)
        return p.returncode, p.stdout + p.stderr

    # En vanlig sak fra ferdig dokument til versjon 2.
    m = tmp / "sak"
    (m / "notater").mkdir(parents=True)
    (m / "sak.json").write_text(json.dumps({"tittel": "Høring", "leveranse": "Høringssvar", "sakstype": "sak", "radgivere": ["radgiver-juss"], "kontrollorer": ["kontroll-pragmatiker"]}), encoding="utf-8")
    for n in ("radgiver-juss", "kontroll-pragmatiker"):
        (m / f"notater/{n}.md").write_text("# Notat\n\nInnhold.", encoding="utf-8")
    (m / "arbeidsplan.md").write_text("# Plan\n", encoding="utf-8")
    (m / "dokument.md").write_text("...", encoding="utf-8")
    kode, ut = kjor("ferdig", m)
    sjekk("Et dokument med bare «...» blir stoppet", kode == 1 and "FEIL" in ut and not (m / "ut").exists(), ut)
    (m / "dokument.md").write_text("# Høringssvar\n\n" + lang, encoding="utf-8")
    kode, ut = kjor("ferdig", m)
    navn = {f.name for f in (m / "ut").iterdir()}
    sjekk("Filene blir laget", kode == 0 and {"horingssvar.docx", "horingssvar.md", "radgivernotater.docx", "kontrollnotater.docx", "arbeidsplan.docx", "horingssvar-alle-dokumenter.zip"} <= navn, ut)
    kjor("ferdig", m)
    sjekk("Samme tekst gir ikke en ny versjon", not (m / "versjoner/v2.md").exists())
    (m / "dokument-klarsprak.md").write_text("# Høringssvar\n\nKlarere. " + lang, encoding="utf-8")
    kode, ut = kjor("ferdig", m, "--instruks", "Språkvask")
    sjekk("Språkvasken blir versjon 2", (m / "versjoner/v2.md").exists() and (m / "ut/horingssvar-klarsprak.docx").exists(), ut)
    (m / "dokument.md").write_text("# Høringssvar\n\nEndret. " + lang, encoding="utf-8")
    framtid = (m / "dokument-klarsprak.md").stat().st_mtime + 5
    os.utime(m / "dokument.md", (framtid, framtid))
    kode, ut = kjor("ferdig", m, "--instruks", "Kortere sammendrag")
    sjekk("En gammel språkvask overtar ikke for en ny versjon", "Endret." in (m / "versjoner/v3.md").read_text() and not (m / "ut/horingssvar-klarsprak.docx").exists(), ut)

    # En ROS-sak med feil i dataene, og så med riktige data.
    m = tmp / "ros"
    (m / "notater").mkdir(parents=True)
    (m / "sak.json").write_text(json.dumps({"tittel": "Fjellapp", "leveranse": "ROS og DPIA", "sakstype": "ros-dpia", "verktoy": "Fjellapp", "leverandor": "Fjellapp AS", "kommune": "Fjellbygda", "radgivere": [], "kontrollorer": []}), encoding="utf-8")
    (m / "arbeidsplan.md").write_text("# Plan\n", encoding="utf-8")
    shutil.copy(HER / "ros-tekst.md", m)
    darlig = json.loads(json.dumps(data))
    darlig["risikoer"][0]["s"] = 7
    darlig["kriterier"].pop()
    (m / "ros-data.json").write_text(json.dumps(darlig), encoding="utf-8")
    kode, ut = kjor("ros", m, "utkast")
    sjekk("Feil i risikoregisteret blir funnet", kode == 1 and "«s»" in ut and "hindrer" in ut, ut)
    shutil.copy(HER / "ros-data.json", m)
    kode, ut = kjor("ros", m, "utkast")
    kode2, ut2 = kjor("ros", m, "dokument")
    kode3, ut3 = kjor("ferdig", m)
    navn = {f.name for f in (m / "ut").iterdir()} if (m / "ut").exists() else set()
    sjekk("ROS-saken gir vurderingen og de to ekstra dokumentene", (kode, kode2, kode3) == (0, 0, 0) and {"ros-og-dpia.docx", "sporsmal-til-leverandoren.docx", "pastander-som-ma-kontrolleres.docx"} <= navn, ut + ut2 + ut3)
    if len(sys.argv) > 1:
        shutil.copytree(m / "ut", sys.argv[1], dirs_exist_ok=True)
        shutil.copy(tmp / "eksempel-py.docx", sys.argv[1])

print(f"\n{feil} feil" if feil else "\nAlt stemmer.")
sys.exit(1 if feil else 0)

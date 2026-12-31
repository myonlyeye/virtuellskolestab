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

    svar = [(lambda p: "helt" if not p else "feil" if p[1] else "merk")(stab.ufullstendig(*d)) for d in dokumenter]
    fasit = json.loads((tmp / "ufullstendig-php.json").read_text())
    sjekk("Kontrollen av hele dokumenter er lik", svar == fasit, f"{svar} mot {fasit}")
    sjekk("Kontrollen finner feilene", svar == ["feil", "feil", "helt", "feil", "feil", "feil", "feil", "merk", "helt", "helt"], str(svar))

    funn = stab.stabsomtale((HER / "stabsomtale.md").read_text(encoding="utf-8"))
    fasit = json.loads((tmp / "stabsomtale-php.json").read_text())
    sjekk("Søket etter omtale av staben er likt", funn == fasit, f"{funn} mot {fasit}")
    sjekk("Søket finner setningene under «Skal finnes» og ingen andre", len(funn) == 15 and not any("ikke finnes" in s for s in funn), str(len(funn)))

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
    hode = lambda p: p.read_text(encoding="utf-8").split("\n---\n")[0].splitlines()
    feil_modell = [r for r in roller if not {"model: opus", "effort: medium"} <= set(hode(UTVIDELSE / f"agents/{r}.md"))]
    sjekk("Alle agentene bruker Opus på middels nivå", len(roller) == 16 and not feil_modell, str(feil_modell))
    feil_modell = [s for s in ("skolesjef", "samtale", "epost-oppdrag") if not {"model: opus", "effort: high"} <= set(hode(UTVIDELSE / f"skills/{s}/SKILL.md"))]
    sjekk("Skolesjefen bruker Opus på høyt nivå", not feil_modell, str(feil_modell))
    utdatert = [f"{p.name}: {o}" for p in UTVIDELSE.rglob("*.md") for o in ("eller Skoleporten", "fra Skoleporten", "Google-søk") if o in p.read_text(encoding="utf-8")]
    sjekk("Ingen utdaterte henvisninger", not utdatert, str(utdatert))
    uten = [r for r in roller if r.startswith("radgiver-") and r != "radgiver-klarsprak" and "**Må avklares:**" not in (UTVIDELSE / f"agents/{r}.md").read_text(encoding="utf-8")]
    sjekk("Alle rådgiverne har den felles oppbygningen av notatet", not uten, str(uten))
    maler = {p.name for p in (UTVIDELSE / "skills/skolesjef/assets").glob("*-mal.md")}
    sjekk("Alle fire malene er med", maler == {"saksframlegg-mal.md", "horingssvar-mal.md", "uttalelse-mal.md", "notat-mal.md"}, str(maler))
    skolesjef = (UTVIDELSE / "skills/skolesjef/SKILL.md").read_text(encoding="utf-8")
    sjekk("Skolesjefen kjenner hele staben", all(f"- `{x}`" in skolesjef for x in roller), str([x for x in roller if f"- `{x}`" not in skolesjef]))

    def kjor(*a):
        p = subprocess.run([sys.executable, "-B", SKRIPT / "stab.py", *map(str, a)], capture_output=True, text=True)
        return p.returncode, p.stdout + p.stderr

    regel = "## Vurderingene i dokumentet er kommunens egne"
    sjekk("Regelen om kommunens egne vurderinger er med i alle agentene", all(regel in p.read_text(encoding="utf-8") for p in (UTVIDELSE / "agents").glob("*.md")))

    # En vanlig sak fra ferdig dokument til versjon 2.
    m = tmp / "sak"
    (m / "notater").mkdir(parents=True)
    (m / "sak.json").write_text(json.dumps({"tittel": "Høring", "leveranse": "Høringssvar", "radgivere": ["radgiver-juss"], "kontrollorer": ["kontroll-pragmatiker"]}), encoding="utf-8")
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
    vedtak = "# Sak\n\n## Forslag til vedtak\n\n1. {}\n\n## Bakgrunn\n\n" + lang
    sjekk("Endret forslag til vedtak oppdages", stab.vedtak_endret(vedtak.format("Skolen legges ned."), vedtak.format("Vi legger ned skolen.")))
    sjekk("Uendret forslag til vedtak godtas", not stab.vedtak_endret(vedtak.format("Skolen legges ned."), vedtak.format("Skolen  legges ned.").replace("helt vanlig", "vanlig")))
    (m / "dokument.md").write_text("# Høringssvar\n\nEndret. Juridisk rådgiver anbefaler varsomhet. " + lang, encoding="utf-8")
    framtid = (m / "dokument-klarsprak.md").stat().st_mtime + 5
    os.utime(m / "dokument.md", (framtid, framtid))
    kode, ut = kjor("ferdig", m, "--instruks", "Kortere sammendrag")
    sjekk("En gammel språkvask overtar ikke for en ny versjon", "Endret." in (m / "versjoner/v3.md").read_text() and not (m / "ut/horingssvar-klarsprak.docx").exists(), ut)

    sjekk("Omtale av staben blir meldt når filene lages", "Juridisk rådgiver anbefaler varsomhet." in ut, ut)
    if len(sys.argv) > 1:
        shutil.copytree(m / "ut", sys.argv[1], dirs_exist_ok=True)
        shutil.copy(tmp / "eksempel-py.docx", sys.argv[1])

print(f"\n{feil} feil" if feil else "\nAlt stemmer.")
sys.exit(1 if feil else 0)

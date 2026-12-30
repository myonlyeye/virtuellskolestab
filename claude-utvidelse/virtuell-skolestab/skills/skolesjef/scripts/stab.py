#!/usr/bin/env python3
"""Hjelpeverktøyet til skolesjefen. Trenger bare Python 3.8 eller nyere.

  stab.py sjekk FIL [--forrige FIL]   Er dokumentet helt, og er det fritt for omtale av staben?
  stab.py ferdig SAKSMAPPE            Lagrer ny versjon og lager Word-, Markdown- og ZIP-filene i ut/
        [--instruks "det som ble bedt om"]

Saksmappen må ha sak.json med feltene tittel, leveranse, radgivere og kontrollorer.
"""

import argparse
import json
import pathlib
import re
import shutil
import sys
import unicodedata
import zipfile

sys.path.insert(0, str(pathlib.Path(__file__).parent))
import docx_bygger  # noqa: E402

NAVN = json.loads((pathlib.Path(__file__).parent / "rollenavn.json").read_text(encoding="utf-8"))


def les(sti):
    return sti.read_text(encoding="utf-8") if sti.exists() else ""


def ufullstendig(dokument, forrige=""):
    """Samme kontroll som ufullstendig() i WordPress-utvidelsen. Gir (forklaring, alvorlig) eller None."""
    tekst = dokument.strip()
    if len(re.sub(r"[\s#*_>|\-.…]+", " ", tekst).strip()) < 80:
        return "dokumentet er tomt eller bare et plassholdertegn som «...»", True
    if re.search(r"^[ \t>*-]*(?:\.{3,}|…|\[\s*(?:\.{3}|…)\s*\]|\(\s*(?:\.{3}|…)\s*\))[ \t]*$", tekst, re.M):
        return "dokumentet har linjer med bare «...» der teksten skulle stått", True
    henvisning = (
        r"\b(?:resten av|øvrige deler av|resterende del(?:er)? av|de øvrige delene av)\s+"
        r"(?:dokumentet|teksten|saken|saksframlegget|høringssvaret|uttalelsen|notatet|vurderingen|utkastet)\b"
        r"[^.\n]{0,40}\b(?:uendret|uendra|som før|som i utkastet|som tidligere|beholdes)"
    )
    linje = r"^[ \t>*-]*[\[(]\s*(?:uendret|uendra|som før|som i utkastet|tekst som før|resten)[^\])\n]{0,80}[\])][ \t]*$"
    if re.search(henvisning, tekst, re.I) or re.search(linje, tekst, re.I | re.M):
        return "dokumentet viser til deler som ikke er tatt med, for eksempel «resten er uendret»", True
    lengde = len(forrige.strip())
    if lengde > 2000 and len(tekst) < 0.4 * lengde:
        return f"dokumentet er mye kortere enn forrige versjon ({len(tekst)} mot {lengde} tegn)", False
    return None


RADGIVER = "råd(?:giver|givar|gjevar)"
FAGFELT = (
    r"(?:barn(?!evern)|økonomi|juss|jus\b|skolefag|spesialpedagogikk|personvern|informasjonssikkerhet|personal|samfunnsplan"
    r"|kvalitet|minoritetsspråklige|flerspråklige|fleirspråklege|klarspråk)"
)
STABSOMTALE = re.compile("|".join((
    r"\b(?:juridiske?|økonomiske?|(?:skole|skule)faglige?|(?:skole|skule)faglege?|spesialpedagogiske?|virtuelle?)\s+" + RADGIVER,
    r"\b" + RADGIVER + r"(?:en|ne|ane|e|ar)?\s+(?:for|i|innen)\s+" + FAGFELT,
    r"\b(?:personvern|informasjonssikkerhets|sikkerhets|personal|klarspråk|fag|økonomi)" + RADGIVER,
    r"\b" + RADGIVER + r"(?:ne|ane)\b(?!\s+(?:ved|på|i)\b)",
    r"\b" + RADGIVER + "notat",
    r"\bnotat(?:et|ene|a)?\s+(?:fra|frå)\s+(?:staben|" + RADGIVER + "|" + FAGFELT + ")",
    r"\bmotpartsleser",
    r"\bpragmatikeren\b",
    r"\bkildekontrollør",
    r"\bfolkevalgt\s+leser",
    r"\bkontrollør(?:ene|ane)\b",
    r"\b(?:skole|skule)stab(?:en)?\b",
    r"\bstaben\s+(?:har|peker|peiker|mener|meiner|anbefaler|vurderer|viser)\b",
)), re.I)


def stabsomtale(dokument):
    """Setninger som ser ut til å vise til den virtuelle staben. Samme søk som i class-roller.php."""
    funn = []
    for avsnitt in re.split(r"\n+", dokument):
        start = 0
        deler = []
        for m in re.finditer(r"(?<=[.!?])\s+", avsnitt):
            if avsnitt[m.end():m.end() + 1].isupper():
                deler.append(avsnitt[start:m.start()])
                start = m.end()
        for setning in deler + [avsnitt[start:]]:
            setning = re.sub(r"^[\s>#*\-|]+", "", setning).strip()
            if setning and STABSOMTALE.search(setning):
                setning = setning[:300] + " …" if len(setning) > 300 else setning
                if setning not in funn:
                    funn.append(setning)
    return funn


def meld_stabsomtale(dokument):
    funn = stabsomtale(dokument)
    if funn:
        print("Merk: disse setningene ser ut til å vise til den virtuelle staben. Skriv dem om som kommunens egen vurdering:")
        print("\n".join(f"  - {s}" for s in funn))


def kildestans(notat):
    """Forklaring på hvorfor kildekontrollen stanser leveransen, eller None når den er klar."""
    linjer = [l for l in notat.splitlines() if l.strip()]
    if not linjer:
        return "notatet fra kildekontrollen mangler"
    svar = re.sub(r"[`*#_]", "", linjer[0]).strip().rstrip(".").lower()
    if svar == "konklusjon: stanset":
        return "kildekontrollen har stanset dokumentet"
    if svar not in ("konklusjon: klar", "konklusjon: klar med forbehold"):
        return "den første linjen i notatet fra kildekontrollen er ikke en gyldig konklusjon"
    return None


VEDTAK = re.compile(
    r"^(#{1,6})[ \t]+(?:Forslag|Framlegg)[ \t]+til[ \t]+(?:vedtak|innstilling|tilråding)[^\n]*\n(.*?)(?=^#{1,6}[ \t]|\Z)",
    re.M | re.S | re.I,
)


def vedtak_endret(dokument, klarsprak):
    """Sant når forslaget til vedtak ikke står ordrett i den språkvaskede teksten."""
    a, b = VEDTAK.search(dokument), VEDTAK.search(klarsprak)
    return bool(a) and (not b or a[2].split() != b[2].split())


def filnavn(tekst):
    tekst = tekst.lower().replace("æ", "ae").replace("ø", "o").replace("å", "a")
    tekst = unicodedata.normalize("NFKD", tekst).encode("ascii", "ignore").decode()
    return re.sub(r"[^a-z0-9]+", "-", tekst).strip("-") or "dokument"


def til_nedlasting(md):
    return re.sub(r"^[ \t]*<<<SIDESKIFT>>>[ \t]*$", "---", md, flags=re.M).rstrip() + "\n"


def kommando_sjekk(a):
    problem = ufullstendig(les(pathlib.Path(a.fil)), les(pathlib.Path(a.forrige)) if a.forrige else "")
    meld_stabsomtale(les(pathlib.Path(a.fil)))
    if not problem:
        print("Dokumentet er helt.")
        return 0
    print(("FEIL: " if problem[1] else "Merk: ") + problem[0] + ".")
    return 1 if problem[1] else 0


def kommando_ferdig(a):
    mappe = pathlib.Path(a.saksmappe)
    sak = json.loads(les(mappe / "sak.json"))
    ut = mappe / "ut"
    versjoner = mappe / "versjoner"
    versjoner.mkdir(exist_ok=True)

    klar = mappe / "dokument-klarsprak.md"
    # En språkvask som er eldre enn teksten den bygger på, gjelder en tidligere versjon.
    if klar.exists() and (mappe / "dokument.md").exists() and klar.stat().st_mtime < (mappe / "dokument.md").stat().st_mtime:
        print("Merk: språkvasken er eldre enn dokumentet og er ikke tatt med.")
        klar.unlink()
    dokument = les(mappe / "dokument.md")
    for navn, innhold in (("dokument.md", dokument),) + ((("dokument-klarsprak.md", les(klar)),) if klar.exists() else ()):
        problem = ufullstendig(innhold, dokument)
        if problem and problem[1]:
            print(f"FEIL i {navn}: {problem[0]}. Skriv hele dokumentet før du lager filene.")
            return 1

    if "kontroll-kilder" in (sak.get("kontrollorer") or []):
        kildenotat = mappe / "notater" / "kontroll-kilder.md"
        stans = kildestans(les(kildenotat))
        if stans:
            print(f"FEIL: {stans}. Rett eller stryk opplysningene, og la kildekontrolløren lese på nytt.")
            return 1
        if kildenotat.stat().st_mtime < (mappe / "dokument.md").stat().st_mtime:
            print("Merk: dokumentet er endret etter kildekontrollen. Nye tall, sitater, lovhenvisninger og kilder må kontrolleres.")
    else:
        print("Merk: kildene i dokumentet er ikke kontrollert av kontroll-kilder.")

    if klar.exists() and vedtak_endret(dokument, les(klar)):
        print("FEIL i dokument-klarsprak.md: forslaget til vedtak er endret i språkvasken. Sett tilbake ordlyden fra dokument.md.")
        return 1

    # Alle versjonene beholdes, og ingenting overskrives.
    gjeldende = les(klar) if klar.exists() else dokument
    numre = [int(m[1]) for f in versjoner.iterdir() if (m := re.match(r"^v(\d+)\.md$", f.name))]
    siste = max(numre, default=0)
    if not siste or les(versjoner / f"v{siste}.md") != gjeldende:
        siste += 1
        (versjoner / f"v{siste}.md").write_text(gjeldende, encoding="utf-8")
        with open(versjoner / "historikk.md", "a", encoding="utf-8") as f:
            f.write(f"- Versjon {siste}: {a.instruks or 'første ferdige versjon'}\n")

    if ut.exists():
        shutil.rmtree(ut)
    ut.mkdir()
    slug = filnavn(sak.get("leveranse") or "dokument")
    tittel = sak["tittel"]
    filer = []

    def lag(md, navn, doktittel):
        docx_bygger.lag(md, ut / f"{navn}.docx", doktittel)
        (ut / f"{navn}.md").write_text(til_nedlasting(md), encoding="utf-8")
        filer.append(ut / f"{navn}.docx")

    def samling(overskrift, roller):
        md = f"# {overskrift}\n\n*{tittel}*\n"
        for r in roller:
            notat = les(mappe / "notater" / f"{r}.md")
            if not notat:
                print(f"Merk: notater/{r}.md mangler.")
                notat = "[Notatet mangler.]"
            md += f"\n<<<SIDESKIFT>>>\n\n# {NAVN.get(r, r)}\n\n" + re.sub(r"^(#{1,5}) ", r"#\1 ", notat, flags=re.M)
        return md

    lag(dokument, slug, tittel)
    if klar.exists():
        lag(les(klar), f"{slug}-klarsprak", tittel)
    lag(samling("Notater fra staben", sak.get("radgivere") or []), "radgivernotater", "Notater fra staben")
    kontroll = samling("Kontrollørenes merknader", sak.get("kontrollorer") or [])
    if (mappe / "notater/klarsprak-endringer.md").exists():
        kontroll += "\n<<<SIDESKIFT>>>\n\n" + les(mappe / "notater/klarsprak-endringer.md")
    lag(kontroll, "kontrollnotater", "Kontrollørenes merknader")
    lag(les(mappe / "arbeidsplan.md"), "arbeidsplan", "Arbeidsplan")

    with zipfile.ZipFile(ut / f"{slug}-alle-dokumenter.zip", "w", zipfile.ZIP_DEFLATED) as z:
        for f in filer:
            z.write(f, f"word/{f.name}")
        for f in sorted(mappe.glob("*.md")) + sorted((mappe / "notater").glob("*.md")) + sorted(versjoner.glob("*.md")):
            z.write(f, f"markdown/{f.relative_to(mappe)}")
    meld_stabsomtale(gjeldende)
    print(f"Versjon {siste} er lagret. Filene ligger i {ut}:")
    for f in sorted(ut.iterdir()):
        print(f"  {f.name}")
    return 0


def main():
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    u = p.add_subparsers(dest="kommando", required=True)
    s = u.add_parser("sjekk")
    s.add_argument("fil")
    s.add_argument("--forrige")
    s.set_defaults(kjor=kommando_sjekk)
    s = u.add_parser("ferdig")
    s.add_argument("saksmappe")
    s.add_argument("--instruks", default="")
    s.set_defaults(kjor=kommando_ferdig)
    a = p.parse_args()
    sys.exit(a.kjor(a))


if __name__ == "__main__":
    main()

#!/usr/bin/env python3
"""Hjelpeverktøyet til skolesjefen. Trenger bare Python 3.8 eller nyere.

  stab.py sjekk FIL [--forrige FIL]   Er dokumentet helt, eller står det «...» der teksten skulle vært?
  stab.py ros SAKSMAPPE utkast        Lager utkast.md av ros-tekst.md og ros-data.json
  stab.py ros SAKSMAPPE dokument      Lager dokument.md på samme måte
  stab.py ferdig SAKSMAPPE            Lagrer ny versjon og lager Word-, Markdown- og ZIP-filene i ut/
        [--instruks "det som ble bedt om"]

Saksmappen må ha sak.json med feltene tittel, leveranse, sakstype (sak eller ros-dpia),
radgivere og kontrollorer. ROS-saker har også verktoy, leverandor og kommune.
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
import ros as rosverktoy  # noqa: E402

NAVN = rosverktoy.FELLES["rollenavn"]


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


def filnavn(tekst):
    tekst = tekst.lower().replace("æ", "ae").replace("ø", "o").replace("å", "a")
    tekst = unicodedata.normalize("NFKD", tekst).encode("ascii", "ignore").decode()
    return re.sub(r"[^a-z0-9]+", "-", tekst).strip("-") or "dokument"


def til_nedlasting(md):
    md = re.sub(r"^[ \t]*<<<SIDESKIFT>>>[ \t]*$", "---", md, flags=re.M)
    return re.sub(r"\{\{(?:lav|middels|hoy)\}\}", "", md).rstrip() + "\n"


def les_ros(mappe, etterledd=""):
    tekstfil = mappe / f"ros-tekst{etterledd}.md"
    try:
        data = json.loads(les(mappe / "ros-data.json"))
    except json.JSONDecodeError as e:
        sys.exit(f"FEIL: ros-data.json er ikke gyldig JSON: {e}")
    return les(tekstfil), data


def kommando_sjekk(a):
    problem = ufullstendig(les(pathlib.Path(a.fil)), les(pathlib.Path(a.forrige)) if a.forrige else "")
    if not problem:
        print("Dokumentet er helt.")
        return 0
    print(("FEIL: " if problem[1] else "Merk: ") + problem[0] + ".")
    return 1 if problem[1] else 0


def kommando_ros(a):
    mappe = pathlib.Path(a.saksmappe)
    tekst, data = les_ros(mappe)
    problem = ufullstendig(tekst)
    meldinger = ([f"FEIL: {problem[0]}."] if problem else []) + rosverktoy.kontroller(tekst, data)
    print("\n".join(meldinger))
    if any(m.startswith("FEIL") for m in meldinger):
        return 1
    ut = mappe / f"{a.hva}.md"
    ut.write_text(rosverktoy.render(rosverktoy.normaliser(tekst, data)), encoding="utf-8")
    print(f"Laget {ut}")
    return 0


def kommando_ferdig(a):
    mappe = pathlib.Path(a.saksmappe)
    sak = json.loads(les(mappe / "sak.json"))
    er_ros = sak.get("sakstype") == "ros-dpia"
    ut = mappe / "ut"
    versjoner = mappe / "versjoner"
    versjoner.mkdir(exist_ok=True)

    klar = mappe / "dokument-klarsprak.md"
    # En språkvask som er eldre enn teksten den bygger på, gjelder en tidligere versjon.
    stamme = "ros-tekst" if er_ros else "dokument"
    vasket, kilde = mappe / f"{stamme}-klarsprak.md", mappe / f"{stamme}.md"
    if vasket.exists() and kilde.exists() and vasket.stat().st_mtime < kilde.stat().st_mtime:
        print("Merk: språkvasken er eldre enn dokumentet og er ikke tatt med.")
        vasket.unlink()
    if er_ros and not vasket.exists() and klar.exists():
        klar.unlink()
    if er_ros and (mappe / "ros-tekst-klarsprak.md").exists():
        tekst, data = les_ros(mappe, "-klarsprak")
        klar.write_text(rosverktoy.render(rosverktoy.normaliser(tekst, data)), encoding="utf-8")
    dokument = les(mappe / "dokument.md")
    for navn, innhold in (("dokument.md", dokument),) + ((("dokument-klarsprak.md", les(klar)),) if klar.exists() else ()):
        problem = ufullstendig(innhold, dokument)
        if problem and problem[1]:
            print(f"FEIL i {navn}: {problem[0]}. Skriv hele dokumentet før du lager filene.")
            return 1

    # Alle versjonene beholdes, og ingenting overskrives.
    gjeldende = les(klar) if klar.exists() else dokument
    numre = [int(m[1]) for f in versjoner.iterdir() if (m := re.match(r"^v(\d+)\.md$", f.name))]
    siste = max(numre, default=0)
    if not siste or les(versjoner / f"v{siste}.md") != gjeldende:
        siste += 1
        (versjoner / f"v{siste}.md").write_text(gjeldende, encoding="utf-8")
        if er_ros:
            kilde = mappe / "ros-tekst-klarsprak.md"
            shutil.copy(kilde if kilde.exists() else mappe / "ros-tekst.md", versjoner / f"v{siste}-ros-tekst.md")
            shutil.copy(mappe / "ros-data.json", versjoner / f"v{siste}-ros-data.json")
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
    if er_ros:
        ros = rosverktoy.normaliser(*les_ros(mappe))
        lag(rosverktoy.leverandorsporsmal_dok(ros, sak), "sporsmal-til-leverandoren", "Spørsmål til leverandøren")
        lag(rosverktoy.uavklart_dok(ros, sak), "pastander-som-ma-kontrolleres", "Påstander og forutsetninger som må kontrolleres")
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
    s = u.add_parser("ros")
    s.add_argument("saksmappe")
    s.add_argument("hva", choices=("utkast", "dokument"))
    s.set_defaults(kjor=kommando_ros)
    s = u.add_parser("ferdig")
    s.add_argument("saksmappe")
    s.add_argument("--instruks", default="")
    s.set_defaults(kjor=kommando_ferdig)
    a = p.parse_args()
    sys.exit(a.kjor(a))


if __name__ == "__main__":
    main()

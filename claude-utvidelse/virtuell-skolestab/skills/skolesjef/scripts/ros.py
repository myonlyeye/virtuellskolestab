"""Tabellene i en ROS og DPIA, bygd av skolesjefens data. Svarer til class-ros.php i WordPress-utvidelsen.

Kriteriene, kategoriene og anbefalingene ligger i ros-felles.json, som lages fra PHP-koden.
"""

import json
import pathlib
import re

FELLES = json.loads((pathlib.Path(__file__).parent / "ros-felles.json").read_text(encoding="utf-8"))
RISIKOFELT = ("hendelse", "arsak", "konsekvens", "eksisterende", "tiltak", "ansvarlig")


def _tekst(v):
    if isinstance(v, (list, tuple)):
        v = " ".join(str(x) for x in v if not isinstance(x, (list, dict)) and x)
    return "" if v is None or isinstance(v, dict) else str(v).strip()


def _skala(v):
    try:
        n = int(float(v) + 0.5)
    except (TypeError, ValueError):
        return 0
    return n if 1 <= n <= 4 else 0


def kontroller(tekst, data):
    """Feil i dataene som skolesjefen må rette før dokumentet lages."""
    feil = []
    for m in FELLES["markorer"]:
        if f"[[{m}]]" not in tekst:
            feil.append(f"Merk: [[{m}]] mangler i teksten, så tabellen legges til sist i dokumentet.")
    if not data.get("risikoer"):
        feil.append("FEIL: risikoregisteret er tomt.")
    for i, r in enumerate(data.get("risikoer") or [], 1):
        navn = f"risiko {i} («{_tekst(r.get('hendelse'))[:50]}»)"
        if not _tekst(r.get("hendelse")):
            feil.append(f"FEIL: risiko {i} mangler «hendelse».")
        if _tekst(r.get("kategori")) not in FELLES["kategorier"]:
            feil.append(f"FEIL: {navn} har ukjent kategori. Bruk {', '.join(FELLES['kategorier'])}.")
        for f in ("s", "k", "rs", "rk"):
            if not _skala(r.get(f)):
                feil.append(f"FEIL: {navn} må ha «{f}» fra 1 til 4.")
    kjente = {_tekst(k.get("kriterium")) for k in data.get("kriterier") or [] if isinstance(k, dict)}
    for k in FELLES["kriterier"]:
        if k not in kjente:
            feil.append(f"FEIL: DPIA-kriteriet «{k}» er ikke vurdert.")
    for k in kjente - set(FELLES["kriterier"]):
        feil.append(f"FEIL: ukjent DPIA-kriterium «{k}».")
    if data.get("anbefaling") not in FELLES["anbefalinger"]:
        feil.append(f"FEIL: «anbefaling» må være én av {', '.join(FELLES['anbefalinger'])}.")
    return feil


def normaliser(tekst, data):
    rekke = list(FELLES["kategorier"])
    risikoer = []
    for r in data.get("risikoer") or []:
        x = {f: _tekst(r.get(f)) for f in RISIKOFELT}
        x["kategori"] = _tekst(r.get("kategori"))
        x["kategori"] = x["kategori"] if x["kategori"] in rekke else "Personvernprinsipper"
        x.update({f: _skala(r.get(f)) for f in ("s", "k", "rs", "rk")})
        if x["hendelse"]:
            risikoer.append(x)
    # Sortert etter kategori, slik at nummereringen følger tabellene.
    risikoer.sort(key=lambda x: rekke.index(x["kategori"]))
    kriterier = {
        _tekst(k.get("kriterium")): {"oppfylt": k.get("oppfylt") in (True, 1, "true", "ja", "Ja"), "begrunnelse": _tekst(k.get("begrunnelse"))}
        for k in data.get("kriterier") or [] if isinstance(k, dict)
    }
    uavklart = [
        {f: _tekst(u.get(f)) for f in ("pastand", "hvorfor", "avklaring")}
        for u in data.get("uavklart") or [] if isinstance(u, dict) and _tekst(u.get("pastand"))
    ]
    return {
        "mal": tekst.strip(), "risikoer": risikoer, "kriterier": kriterier, "anbefaling": data.get("anbefaling", ""),
        "leverandorsporsmal": [s for s in map(_tekst, data.get("leverandorsporsmal") or []) if s], "uavklart": uavklart,
    }


def _farge(r):
    return "" if not r else "{{lav}}" if r <= 3 else "{{middels}}" if r <= 6 else "{{hoy}}"


def _celle(t):
    return str(t).replace("\r\n", "\n").replace("\r", "\n").replace("|", "/").strip().replace("\n", "<br>")


def _tabell(hode, rader):
    md = "| " + " | ".join(hode) + " |\n|" + "---|" * len(hode) + "\n"
    return md + "".join("| " + " | ".join(_celle(c) for c in rad) + " |\n" for rad in rader)


def kriterier_md(ros):
    rader, antall = [], 0
    for id_, k in FELLES["kriterier"].items():
        v = ros["kriterier"].get(id_, {"oppfylt": False, "begrunnelse": ""})
        antall += v["oppfylt"]
        rader.append([k[0], "Ja" if v["oppfylt"] else "Nei", v["begrunnelse"]])
    md = _tabell(["Kriterium", "Oppfylt", "Begrunnelse"], rader) + "\n"
    if antall >= 2:
        md += f"{antall} av kriteriene er oppfylt. Da skal det som hovedregel gjennomføres en DPIA etter personvernforordningen artikkel 35.\n"
    elif antall == 1:
        md += "Ett av kriteriene er oppfylt. Ett kriterium kan være nok til at det trengs en DPIA når risikoen for elevene er høy.\n"
    else:
        md += "Ingen av kriteriene er oppfylt. Det trengs trolig ingen DPIA, men vurderingen bør dokumenteres.\n"
    return md + "\n*Kriteriene kommer fra Personvernrådets retningslinjer (WP248), som Datatilsynet bygger på.*\n"


def risikotabell_md(ros):
    r = ros["risikoer"]
    if not r:
        return "Ingen risikoer er registrert.\n"
    md = "Sannsynlighet (S) og konsekvens (K) er vurdert fra 1 til 4, og konsekvensen er vurdert ut fra hva hendelsen betyr for de registrerte. Risiko (R) er sannsynlighet ganget med konsekvens: 1–3 er lav, 4–6 middels og 8–16 høy. Restrisiko (RR) er risikoen etter at de nye tiltakene er gjennomført.\n"
    for kat, tittel in FELLES["kategorier"].items():
        rader = []
        for i, x in enumerate(r, 1):
            if x["kategori"] != kat:
                continue
            ri, rr = x["s"] * x["k"], x["rs"] * x["rk"]
            rader.append([
                f"R{i}", f"**{x['hendelse']}**" + (f"\n{x['arsak']}" if x["arsak"] else ""), x["konsekvens"],
                x["s"] or "", x["k"] or "", f"{_farge(ri)}{ri}" if ri else "", x["tiltak"], f"{_farge(rr)}{rr}" if rr else "",
            ])
        if rader:
            md += f"\n### {tittel}\n\n" + _tabell(["ID", "Uønsket hendelse og årsak", "Konsekvens", "S", "K", "R", "Nye tiltak", "RR"], rader)
    har = [[f"R{i}", x["eksisterende"]] for i, x in enumerate(r, 1) if x["eksisterende"]]
    if har:
        md += "\n### Tiltak kommunen allerede har\n\n" + _tabell(["ID", "Eksisterende tiltak"], har)
    return md


def risikomatrise_md(ros):
    md = "\n### Risikobildet før og etter tiltak\n"
    navn = {4: "S4 Svært sannsynlig", 3: "S3 Sannsynlig", 2: "S2 Mindre sannsynlig", 1: "S1 Lite sannsynlig"}
    for etter in (False, True):
        celler = {}
        for i, x in enumerate(ros["risikoer"], 1):
            rest = etter and x["rs"] and x["rk"]
            s, k = (x["rs"], x["rk"]) if rest else (x["s"], x["k"])
            if s and k:
                celler.setdefault((s, k), []).append(f"R{i}")
        rader = [[f"**{t}**"] + [_farge(s * k) + " ".join(celler.get((s, k), [])) for k in range(1, 5)] for s, t in navn.items()]
        md += f"\n**{'Etter tiltak' if etter else 'Før tiltak'}**\n\n" + _tabell(["", "K1 Ubetydelig", "K2 Moderat", "K3 Alvorlig", "K4 Svært alvorlig"], rader)
    return md


def tiltaksplan_md(ros):
    rader = [[f"R{i}", x["tiltak"], x["ansvarlig"] or "[ansvarlig]", "[frist]", "Ikke startet"] for i, x in enumerate(ros["risikoer"], 1) if x["tiltak"]]
    return _tabell(["ID", "Tiltak", "Ansvarlig", "Frist", "Status"], rader) if rader else "Ingen nye tiltak er foreslått.\n"


def uavklart_md(ros):
    if not ros["uavklart"]:
        return "Staben har ikke registrert noen uavklarte forhold. Kontroller likevel tall, lovhenvisninger og opplysninger om leverandøren før vurderingen godkjennes.\n"
    md = _tabell(["Påstand eller forutsetning", "Hvorfor den ikke er kontrollert", "Hvordan den kan avklares"], [[u["pastand"], u["hvorfor"], u["avklaring"]] for u in ros["uavklart"]])
    if ros["leverandorsporsmal"]:
        md += "\nSpørsmålene staben foreslår å sende leverandøren, står i et eget dokument.\n"
    return md


def render(ros):
    """Setter tabellene inn i teksten og legger til merknaden om at dette er et utkast."""
    md = ros["mal"].replace("\r\n", "\n").replace("\r", "\n")
    mangler = ""
    for markor, tittel, tabell in (
        ("KRITERIER", "Behov for DPIA", kriterier_md(ros)), ("RISIKOTABELL", "Risikovurdering", risikotabell_md(ros)),
        ("RISIKOMATRISE", "Risikobildet", risikomatrise_md(ros)), ("TILTAKSPLAN", "Tiltaksplan", tiltaksplan_md(ros)),
        ("UAVKLART", "Forutsetninger og forhold som ikke er avklart", uavklart_md(ros)),
    ):
        monster = re.compile(rf"^[ \t]*\[\[{markor}\]\][ \t]*$", re.M)
        if monster.search(md):
            md = monster.sub(lambda _: "\n" + tabell.strip() + "\n", md, count=1)
            md = monster.sub("", md)
        else:
            mangler += f"\n## {tittel}\n\n{tabell.strip()}\n"
    md = re.sub(r"\[\[(?:" + "|".join(FELLES["markorer"]) + r")\]\]", "", md)
    md = md.rstrip() + "\n" + mangler
    anbefaling = FELLES["anbefalinger"].get(ros["anbefaling"], "")
    merknad = (
        "> **Utkast laget med KI-støtte.** Ansvaret for vurderingen ligger hos kommunen som behandlingsansvarlig, og personvernombudet skal gi råd før verktøyet tas i bruk. Det som står under forutsetninger og forhold som ikke er avklart, må kontrolleres."
        + (f" Staben mener at verktøyet {anbefaling}." if anbefaling else "") + "\n"
    )
    m = re.search(r"^## ", md, re.M)
    md = md[: m.start()] + merknad + "\n" + md[m.start():] if m else merknad + "\n" + md
    return re.sub(r"\n{3,}", "\n\n", md.strip()) + "\n"


def leverandorsporsmal_dok(ros, sak):
    verktoy = sak.get("verktoy") or sak["tittel"]
    md = f"# Spørsmål til leverandøren\n\nGjelder: {verktoy}"
    md += f"\nLeverandør: {sak['leverandor']}" if sak.get("leverandor") else ""
    md += f"\nFra: {sak['kommune']}" if sak.get("kommune") else ""
    md += f"\n\nKommunen vurderer personvernkonsekvensene og risikoen ved å ta i bruk {verktoy} i skolen. For at vurderingen skal bli riktig, ber vi om svar på spørsmålene under. Vis gjerne til punktet i databehandleravtalen, personvernerklæringen eller sikkerhetsdokumentasjonen svaret bygger på.\n\n"
    if not ros["leverandorsporsmal"]:
        return md + "Staben har ikke foreslått noen spørsmål.\n"
    return md + "".join(f"{i}. " + s.replace("\n", " ") + "\n" for i, s in enumerate(ros["leverandorsporsmal"], 1))


def uavklart_dok(ros, sak):
    return (
        f"# Påstander og forutsetninger som må kontrolleres\n\n*{sak.get('verktoy') or sak['tittel']}*\n\n"
        "Listen viser det staben ikke har kunnet kontrollere. Gå gjennom den før vurderingen sendes til personvernombudet.\n\n" + uavklart_md(ros)
    )

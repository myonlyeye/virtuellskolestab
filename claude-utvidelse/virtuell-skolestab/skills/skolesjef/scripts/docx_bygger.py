"""Gjør Markdown om til et Word-dokument (.docx) uten eksterne bibliotek.

Dette er den samme byggeren som class-docx.php i WordPress-utvidelsen, slik at dokumentene
blir like i de to utgavene. tests/claude-utvidelse.sh sammenligner dem.
"""

import datetime
import math
import re
import zipfile

BUNNTEKST = "Utarbeidet med KI-støtte i Virtuell skolestab. Kontroller fakta, tall og lovhenvisninger før bruk."
FARGER = {"lav": "CFE8D5", "middels": "FCE7B0", "hoy": "F8C9C4"}
W = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
R = 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
XML = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
RELTYPE = "http://schemas.openxmlformats.org/officeDocument/2006/relationships/"

LISTEPUNKT = re.compile(r"^(\s*)([-*+•]|\d+[.)])\s+(.*)$")
INLINE = re.compile(
    r"\*\*(.+?)\*\*|__(.+?)__|\[([^\]]+)\]\((https?://[^\s)]+)\)|`([^`]+)`"
    r"|(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])|(?<![\w])_(?!\s)(.+?)(?<!\s)_(?![\w])"
)


def xml(s):
    s = re.sub("[^\t\n\r\u0020-\ud7ff\ue000-\ufffd\U00010000-\U0010ffff]", "", str(s))
    return (
        s.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;")
        .replace('"', "&quot;").replace("'", "&apos;")
    )


def _sum(tall):
    # Vanlig summering i rekkefølge, slik PHP gjør det. sum() i nyere Python avrunder annerledes.
    s = 0
    for t in tall:
        s = s + t
    return s


def _ren(t):
    t = re.sub(r"^\{\{(?:lav|middels|hoy)\}\}", "", t)
    t = t.replace("**", "").replace("__", "").replace("`", "")
    return re.sub(r"\[([^\]]+)\]\([^)]+\)", r"\1", t)


class Bygger:
    def __init__(self):
        self.lenker = {}
        self.nummereringer = []

    # Markdown til WordprocessingML

    def blokker(self, md):
        linjer = md.replace("\r\n", "\n").replace("\r", "\n").split("\n")
        n = len(linjer)
        ut = []
        avsnitt = []
        liste_num = None
        i = 0

        def tom():
            if avsnitt:
                ut.append("<w:p>" + self.inline("\n".join(avsnitt)) + "</w:p>")
                avsnitt.clear()

        while i < n:
            linje = linjer[i]
            trim = linje.strip()
            if not trim:
                tom()
                liste_num = None
                i += 1
                continue
            if trim == "<<<SIDESKIFT>>>":
                tom()
                ut.append('<w:p><w:r><w:br w:type="page"/></w:r></w:p>')
                i += 1
                continue
            if trim.startswith("```"):
                tom()
                i += 1
                while i < n and not linjer[i].strip().startswith("```"):
                    ut.append('<w:p><w:pPr><w:pStyle w:val="Kode"/></w:pPr>' + self.run(linjer[i], {}) + "</w:p>")
                    i += 1
                i += 1
                continue
            m = re.match(r"^(#{1,6})\s+(.*?)\s*#*\s*$", trim)
            if m:
                tom()
                niva = min(4, len(m[1]))
                ut.append(f'<w:p><w:pPr><w:pStyle w:val="Heading{niva}"/></w:pPr>' + self.inline(m[2]) + "</w:p>")
                i += 1
                continue
            if re.match(r"^([-*_])(\s*\1){2,}$", trim):
                tom()
                ut.append('<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="BFBFBF"/></w:pBdr></w:pPr></w:p>')
                i += 1
                continue
            if trim.startswith("|") and i + 1 < n and re.match(
                r"^\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$", linjer[i + 1].strip()
            ):
                tom()
                rader = [self.celler(trim)]
                i += 2
                while i < n and linjer[i].strip().startswith("|"):
                    rader.append(self.celler(linjer[i].strip()))
                    i += 1
                ut.append(self.tabell(rader))
                continue
            if trim.startswith(">"):
                tom()
                sitat = []
                while i < n and linjer[i].strip().startswith(">"):
                    sitat.append(linjer[i].strip()[1:].lstrip())
                    i += 1
                for del_ in re.split(r"\n\s*\n", "\n".join(sitat)):
                    ut.append('<w:p><w:pPr><w:pStyle w:val="Sitat"/></w:pPr>' + self.inline(re.sub(r"\s*\n\s*", " ", del_)) + "</w:p>")
                continue
            m = LISTEPUNKT.match(linje)
            if m:
                tom()
                niva = min(2, len(m[1].replace("\t", "    ")) // 2)
                tekst = m[3]
                i += 1
                while i < n and linjer[i].strip() and re.match(r"^\s+\S", linjer[i]) and not LISTEPUNKT.match(linjer[i]):
                    tekst += " " + linjer[i].strip()
                    i += 1
                if m[2][0].isdigit():
                    if liste_num is None:
                        liste_num = 3 + len(self.nummereringer)
                        self.nummereringer.append(liste_num)
                    num = liste_num
                else:
                    num = 1
                ut.append(
                    f'<w:p><w:pPr><w:pStyle w:val="ListParagraph"/><w:numPr><w:ilvl w:val="{niva}"/><w:numId w:val="{num}"/></w:numPr>'
                    '<w:spacing w:after="60"/></w:pPr>' + self.inline(tekst) + "</w:p>"
                )
                continue
            liste_num = None
            avsnitt.append(trim)
            i += 1
        tom()
        return "".join(ut)

    @staticmethod
    def celler(linje):
        linje = re.sub(r"^\||\|$", "", linje.strip())
        return [c.replace("\\|", "|").strip() for c in re.split(r"(?<!\\)\|", linje)]

    @staticmethod
    def bredder(rader, kolonner):
        """Korte kolonner (ID, tall) blir smale, og tekstkolonner blir brede."""
        total = 9070
        minst, vekt = [], []
        for k in range(kolonner):
            hode = _ren(rader[0][k] if k < len(rader[0]) else "")
            minst.append(max(480, min(1500, len(hode) * 115 + 240)))
            lengder = []
            for rad in rader[1:]:
                linjer = re.split(r"<br\s*/?>|\n", _ren(rad[k] if k < len(rad) else ""))
                lengder.append(min(400, max(len(x) for x in linjer)))
            vekt.append(max(1, _sum(lengder) / len(lengder) if lengder else len(hode)))
        rest = total - _sum(minst)
        if rest < 0:
            return [total // max(1, kolonner)] * kolonner
        nevner = _sum([math.sqrt(v) for v in vekt])
        return [minst[k] + math.floor(rest * math.sqrt(vekt[k]) / nevner) for k in range(kolonner)]

    def tabell(self, rader):
        kolonner = max(len(r) for r in rader)
        bredder = self.bredder(rader, kolonner)
        x = (
            '<w:tbl><w:tblPr><w:tblStyle w:val="Tabell"/><w:tblW w:w="5000" w:type="pct"/><w:tblLayout w:type="fixed"/>'
            '<w:tblLook w:val="04A0" w:firstRow="1" w:lastRow="0" w:firstColumn="0" w:lastColumn="0" w:noHBand="0" w:noVBand="1"/></w:tblPr><w:tblGrid>'
        )
        x += "".join(f'<w:gridCol w:w="{b}"/>' for b in bredder) + "</w:tblGrid>"
        for r, celler in enumerate(rader):
            x += "<w:tr>" + ("<w:trPr><w:tblHeader/><w:cantSplit/></w:trPr>" if r == 0 else "<w:trPr><w:cantSplit/></w:trPr>")
            for k in range(kolonner):
                tekst = celler[k] if k < len(celler) else ""
                fyll = "DCE6F2" if r == 0 else None
                m = re.match(r"^\{\{(lav|middels|hoy)\}\}", tekst)
                if m:
                    fyll = FARGER[m[1]]
                    tekst = tekst[len(m[0]):]
                x += f'<w:tc><w:tcPr><w:tcW w:w="{bredder[k]}" w:type="dxa"/>'
                if fyll:
                    x += f'<w:shd w:val="clear" w:color="auto" w:fill="{fyll}"/>'
                x += "</w:tcPr>"
                fmt = {"sz": 19} if kolonner >= 6 else {}
                if r == 0:
                    fmt["b"] = True
                x += '<w:p><w:pPr><w:spacing w:before="40" w:after="40"/></w:pPr>' + self.inline(tekst, fmt) + "</w:p></w:tc>"
            x += "</w:tr>"
        return x + "</w:tbl><w:p/>"

    def inline(self, tekst, fmt=None):
        """**fet**, *kursiv*, _kursiv_, `kode` og [lenker](https://…)."""
        fmt = fmt or {}
        for br in ("<br>", "<br/>", "<br />"):
            tekst = tekst.replace(br, "\n")
        ut = ""
        pos = 0
        for m in INLINE.finditer(tekst):
            ut += self.run(tekst[pos:m.start()], fmt)
            if m[1] or m[2]:
                ut += self.inline(m[1] or m[2], {**fmt, "b": True})
            elif m[3]:
                ut += self.lenke(m[3], m[4])
            elif m[5]:
                ut += self.run(m[5], {**fmt, "kode": True})
            else:
                ut += self.inline(m[6] or m[7], {**fmt, "i": True})
            pos = m.end()
        return ut + self.run(tekst[pos:], fmt)

    @staticmethod
    def run(tekst, fmt):
        if tekst == "":
            return ""
        rpr = ""
        if fmt.get("stil"):
            rpr += f'<w:rStyle w:val="{fmt["stil"]}"/>'
        if fmt.get("kode"):
            rpr += '<w:rFonts w:ascii="Consolas" w:hAnsi="Consolas" w:cs="Consolas"/>'
        if fmt.get("b"):
            rpr += "<w:b/><w:bCs/>"
        if fmt.get("i"):
            rpr += "<w:i/><w:iCs/>"
        if fmt.get("sz"):
            rpr += f'<w:sz w:val="{fmt["sz"]}"/><w:szCs w:val="{fmt["sz"]}"/>'
        start = "<w:r>" + (f"<w:rPr>{rpr}</w:rPr>" if rpr else "")
        x = ""
        for k, linje in enumerate(tekst.split("\n")):
            if k:
                x += start + "<w:br/></w:r>"
            if linje:
                x += start + '<w:t xml:space="preserve">' + xml(linje) + "</w:t></w:r>"
        return x

    def lenke(self, tekst, url):
        rid = f"rIdL{len(self.lenker) + 1}"
        self.lenker[rid] = url
        return f'<w:hyperlink r:id="{rid}" w:history="1">' + self.run(tekst, {"stil": "Hyperlink"}) + "</w:hyperlink>"

    # Delene i pakken

    @staticmethod
    def dokument(kropp):
        return (
            f"{XML}<w:document {W} {R}><w:body>{kropp}"
            '<w:sectPr><w:footerReference w:type="default" r:id="rIdFot"/><w:pgSz w:w="11906" w:h="16838"/>'
            '<w:pgMar w:top="1417" w:right="1417" w:bottom="1417" w:left="1417" w:header="708" w:footer="567" w:gutter="0"/></w:sectPr>'
            "</w:body></w:document>"
        )

    @staticmethod
    def bunntekst():
        return (
            f'{XML}<w:ftr {W} {R}><w:p><w:pPr><w:pStyle w:val="Footer"/><w:tabs><w:tab w:val="right" w:pos="9072"/></w:tabs></w:pPr>'
            f'<w:r><w:t xml:space="preserve">{xml(BUNNTEKST)}</w:t></w:r><w:r><w:tab/></w:r>'
            '<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r>'
            '<w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:t>1</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r></w:p></w:ftr>'
        )

    @staticmethod
    def innholdstyper():
        ord_ = "application/vnd.openxmlformats-officedocument.wordprocessingml."
        x = (
            f'{XML}<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            '<Default Extension="xml" ContentType="application/xml"/>'
            f'<Override PartName="/word/document.xml" ContentType="{ord_}document.main+xml"/>'
        )
        for navn, type_ in (("styles", "styles"), ("numbering", "numbering"), ("settings", "settings"), ("footer1", "footer")):
            x += f'<Override PartName="/word/{navn}.xml" ContentType="{ord_}{type_}+xml"/>'
        return x + (
            '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>'
        )

    @staticmethod
    def rot_relasjoner():
        return (
            f'{XML}<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            f'<Relationship Id="rId1" Type="{RELTYPE}officeDocument" Target="word/document.xml"/>'
            '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            f'<Relationship Id="rId3" Type="{RELTYPE}extended-properties" Target="docProps/app.xml"/></Relationships>'
        )

    def dokument_relasjoner(self):
        x = f'{XML}<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        for rid, type_, mal in (
            ("rIdStil", "styles", "styles"), ("rIdNum", "numbering", "numbering"),
            ("rIdInn", "settings", "settings"), ("rIdFot", "footer", "footer1"),
        ):
            x += f'<Relationship Id="{rid}" Type="{RELTYPE}{type_}" Target="{mal}.xml"/>'
        for rid, url in self.lenker.items():
            x += f'<Relationship Id="{rid}" Type="{RELTYPE}hyperlink" Target="{xml(url)}" TargetMode="External"/>'
        return x + "</Relationships>"

    @staticmethod
    def kjerneegenskaper(tittel):
        naa = datetime.datetime.now(datetime.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
        return (
            f'{XML}<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            f"<dc:title>{xml(tittel)}</dc:title><dc:creator>Virtuell skolestab</dc:creator><dc:language>nb-NO</dc:language>"
            f'<dcterms:created xsi:type="dcterms:W3CDTF">{naa}</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">{naa}</dcterms:modified>'
            "</cp:coreProperties>"
        )

    def nummerering(self):
        def niva(n, format_, tekst):
            return (
                f'<w:lvl w:ilvl="{n}"><w:start w:val="1"/><w:numFmt w:val="{format_}"/><w:lvlText w:val="{tekst}"/><w:lvlJc w:val="left"/>'
                f'<w:pPr><w:ind w:left="{720 + 360 * n}" w:hanging="360"/></w:pPr></w:lvl>'
            )

        x = f'{XML}<w:numbering {W}><w:abstractNum w:abstractNumId="0"><w:multiLevelType w:val="hybridMultilevel"/>'
        x += "".join(niva(n, "bullet", t) for n, t in enumerate("•◦▪"))
        x += '</w:abstractNum><w:abstractNum w:abstractNumId="1"><w:multiLevelType w:val="hybridMultilevel"/>'
        x += "".join(niva(n, f, t) for n, (f, t) in enumerate((("decimal", "%1."), ("lowerLetter", "%2)"), ("lowerRoman", "%3."))))
        x += '</w:abstractNum><w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num><w:num w:numId="2"><w:abstractNumId w:val="1"/></w:num>'
        for num in self.nummereringer:
            x += f'<w:num w:numId="{num}"><w:abstractNumId w:val="1"/>'
            x += "".join(f'<w:lvlOverride w:ilvl="{n}"><w:startOverride w:val="1"/></w:lvlOverride>' for n in range(3)) + "</w:num>"
        return x + "</w:numbering>"

    @staticmethod
    def stiler():
        def overskrift(niva, storrelse, farge, for_, kursiv=False):
            return (
                f'<w:style w:type="paragraph" w:styleId="Heading{niva}"><w:name w:val="heading {niva}"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:uiPriority w:val="9"/><w:qFormat/>'
                f'<w:pPr><w:keepNext/><w:keepLines/><w:spacing w:before="{for_}" w:after="120"/><w:outlineLvl w:val="{niva - 1}"/></w:pPr>'
                f'<w:rPr><w:rFonts w:ascii="Calibri Light" w:hAnsi="Calibri Light" w:cs="Calibri Light"/><w:b/><w:bCs/>{"<w:i/>" if kursiv else ""}<w:color w:val="{farge}"/><w:sz w:val="{storrelse}"/><w:szCs w:val="{storrelse}"/></w:rPr></w:style>'
            )

        kanter = "".join(
            f'<w:{k} w:val="single" w:sz="4" w:space="0" w:color="A6A6A6"/>' for k in ("top", "left", "bottom", "right", "insideH", "insideV")
        )
        return (
            f"{XML}<w:styles {W}>"
            '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/><w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="nb-NO" w:eastAsia="en-US" w:bidi="ar-SA"/></w:rPr></w:rPrDefault>'
            '<w:pPrDefault><w:pPr><w:spacing w:after="140" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            + overskrift(1, 34, "1F3864", 240) + overskrift(2, 27, "2F5496", 300) + overskrift(3, 24, "2F5496", 240) + overskrift(4, 22, "404040", 200, True)
            + '<w:style w:type="paragraph" w:styleId="ListParagraph"><w:name w:val="List Paragraph"/><w:basedOn w:val="Normal"/><w:uiPriority w:val="34"/><w:qFormat/><w:pPr><w:ind w:left="720"/><w:contextualSpacing/></w:pPr></w:style>'
            '<w:style w:type="paragraph" w:customStyle="1" w:styleId="Sitat"><w:name w:val="Sitat"/><w:basedOn w:val="Normal"/><w:qFormat/><w:pPr><w:pBdr><w:left w:val="single" w:sz="18" w:space="8" w:color="BFBFBF"/></w:pBdr><w:ind w:left="567"/></w:pPr><w:rPr><w:i/><w:color w:val="404040"/></w:rPr></w:style>'
            '<w:style w:type="paragraph" w:customStyle="1" w:styleId="Kode"><w:name w:val="Kode"/><w:basedOn w:val="Normal"/><w:pPr><w:shd w:val="clear" w:color="auto" w:fill="F2F2F2"/><w:spacing w:after="0" w:line="240" w:lineRule="auto"/></w:pPr><w:rPr><w:rFonts w:ascii="Consolas" w:hAnsi="Consolas" w:cs="Consolas"/><w:sz w:val="19"/></w:rPr></w:style>'
            '<w:style w:type="paragraph" w:styleId="Footer"><w:name w:val="footer"/><w:basedOn w:val="Normal"/><w:pPr><w:spacing w:after="0"/></w:pPr><w:rPr><w:color w:val="7F7F7F"/><w:sz w:val="16"/><w:szCs w:val="16"/></w:rPr></w:style>'
            '<w:style w:type="character" w:styleId="Hyperlink"><w:name w:val="Hyperlink"/><w:rPr><w:color w:val="0563C1"/><w:u w:val="single"/></w:rPr></w:style>'
            f'<w:style w:type="table" w:customStyle="1" w:styleId="Tabell"><w:name w:val="Tabell"/><w:tblPr><w:tblBorders>{kanter}'
            '</w:tblBorders><w:tblCellMar><w:left w:w="85" w:type="dxa"/><w:right w:w="85" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style></w:styles>'
        )


def lag(markdown, sti, tittel=""):
    b = Bygger()
    kropp = b.blokker(markdown)
    with zipfile.ZipFile(sti, "w", zipfile.ZIP_DEFLATED) as z:
        z.writestr("[Content_Types].xml", b.innholdstyper())
        z.writestr("_rels/.rels", b.rot_relasjoner())
        z.writestr("docProps/core.xml", b.kjerneegenskaper(tittel))
        z.writestr("docProps/app.xml", f'{XML}<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>Virtuell skolestab</Application></Properties>')
        z.writestr("word/document.xml", b.dokument(kropp))
        z.writestr("word/styles.xml", b.stiler())
        z.writestr("word/numbering.xml", b.nummerering())
        z.writestr("word/settings.xml", f'{XML}<w:settings {W}><w:defaultTabStop w:val="709"/><w:characterSpacingControl w:val="doNotCompress"/><w:compat><w:compatSetting w:name="compatibilityMode" w:uri="http://schemas.microsoft.com/office/word" w:val="15"/></w:compat></w:settings>')
        z.writestr("word/footer1.xml", b.bunntekst())
        z.writestr("word/_rels/document.xml.rels", b.dokument_relasjoner())

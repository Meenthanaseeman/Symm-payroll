<?php
// Minimal .xlsx writer (no Composer needed). Needs PHP's zip extension.
// Styles: 0 normal, 1 bold, 2 money, 3 bold money, 4 header (bold, yellow), 5 holiday column (light yellow), 6 title (bold, big)
class XlsxSheet {
    public array $cells = [];
    public array $widths = [];
    public function __construct(public string $name) {}
    public function set(int $row, int $col, $value, int $style = 0): void { $this->cells[$row][$col] = [$value, $style]; }
    public function row(int $row, array $values, $style = 0, int $startCol = 1): void { foreach (array_values($values) as $i => $v) if ($v !== null) $this->set($row, $startCol + $i, $v, is_array($style) ? $style[$i] : $style); }
    public function width(int $col, float $w): void { $this->widths[$col] = $w; }
    public function lastRow(): int { return $this->cells ? max(array_keys($this->cells)) : 0; }
}

class Xlsx {
    private array $sheets = [];
    public function sheet(string $name): XlsxSheet {
        $name = mb_substr(preg_replace('/[\\\\\/?*\[\]:]/u', '', $name), 0, 31) ?: 'Sheet';
        $base = $name; $n = 2;
        while (isset($this->sheets[$name])) $name = mb_substr($base, 0, 28) . '_' . $n++;
        return $this->sheets[$name] = new XlsxSheet($name);
    }
    public static function col(int $c): string { $s = ''; while ($c > 0) { $m = ($c - 1) % 26; $s = chr(65 + $m) . $s; $c = intdiv($c - 1, 26); } return $s; }
    private static function x(string $s): string { return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }

    private function sheetXml(XlsxSheet $s): string {
        $o = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        if ($s->widths) { ksort($s->widths); $o .= '<cols>'; foreach ($s->widths as $c => $w) $o .= "<col min=\"$c\" max=\"$c\" width=\"$w\" customWidth=\"1\"/>"; $o .= '</cols>'; }
        $o .= '<sheetData>';
        ksort($s->cells);
        foreach ($s->cells as $r => $cols) {
            ksort($cols);
            $o .= "<row r=\"$r\">";
            foreach ($cols as $c => [$v, $st]) {
                $ref = self::col($c) . $r; $sa = $st ? " s=\"$st\"" : '';
                if (is_array($v)) $o .= "<c r=\"$ref\"$sa><f>" . self::x(ltrim($v['f'], '=')) . '</f>' . (isset($v['v']) ? '<v>' . (float)$v['v'] . '</v>' : '') . '</c>';
                elseif (is_int($v) || is_float($v)) $o .= "<c r=\"$ref\"$sa><v>" . $v . '</v></c>';
                elseif (is_string($v) && str_starts_with($v, '=')) $o .= "<c r=\"$ref\"$sa><f>" . self::x(substr($v, 1)) . '</f></c>';
                else $o .= "<c r=\"$ref\"$sa t=\"inlineStr\"><is><t xml:space=\"preserve\">" . self::x((string)$v) . '</t></is></c>';
            }
            $o .= '</row>';
        }
        return $o . '</sheetData></worksheet>';
    }

    public function output(string $filename): void {
        if (!class_exists('ZipArchive')) {
            http_response_code(500);
            exit('ต้องเปิด PHP extension "zip" ก่อน (XAMPP: เปิด php.ini แล้วเอา ; หน้า extension=zip ออก แล้ว restart Apache)');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
        $names = array_keys($this->sheets);
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($names as $i => $n) {
            $k = $i + 1;
            $ct .= "<Override PartName=\"/xl/worksheets/sheet$k.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $wb .= '<sheet name="' . self::x($n) . "\" sheetId=\"$k\" r:id=\"rId$k\"/>";
            $rels .= "<Relationship Id=\"rId$k\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$k.xml\"/>";
            $z->addFromString("xl/worksheets/sheet$k.xml", $this->sheetXml($this->sheets[$n]));
        }
        $k = count($names) + 1;
        $rels .= "<Relationship Id=\"rId$k\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/></Relationships>";
        $wb .= '</sheets><calcPr fullCalcOnLoad="1"/></workbook>';
        $z->addFromString('[Content_Types].xml', $ct . '</Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->addFromString('xl/workbook.xml', $wb);
        $z->addFromString('xl/_rels/workbook.xml.rels', $rels);
        $z->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="3"><font><sz val="11"/><name val="Tahoma"/></font><font><b/><sz val="11"/><name val="Tahoma"/></font><font><b/><sz val="14"/><name val="Tahoma"/></font></fonts>'
            . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFE680"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFF6C2"/></patternFill></fill></fills>'
            . '<borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="4" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="0" fillId="3" borderId="0" xfId="0" applyFill="1"/><xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>');
        $z->close();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        unlink($tmp);
    }
}

<?php
// Crea un archivo .xlsx sin librerías ni internet. Cada celda es un valor o [valor, estilo, fórmula].
// Estilos: 0 normal, 1 título, 2 nota, 3 encabezado, 4 dinero, 5 entero, 6 porcentaje,
//          7 total dinero, 8 total entero, 9 total texto, 10 aviso
class ExcelSimple {
    private $hojas = [];

    /** $filaEnc: número de la fila de encabezados (queda fija y con filtros). */
    function hoja($nombre, $anchos, $filas, $filaEnc) {
        $cols = '';
        foreach ($anchos as $i => $a) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $a . '" customWidth="1"/>';
        $datos = '';
        foreach (array_values($filas) as $n => $fila) {
            $r = $n + 1; $datos .= "<row r=\"$r\">";
            foreach (array_values($fila) as $c => $celda) {
                [$v, $s, $f] = (is_array($celda) ? $celda : [$celda]) + [null, 0, null];
                $ref = chr(65 + $c) . $r;
                if ($v === null || $v === '') { if ($s) $datos .= "<c r=\"$ref\" s=\"$s\"/>"; continue; }
                if (is_int($v) || is_float($v)) $datos .= "<c r=\"$ref\" s=\"$s\">" . ($f ? "<f>$f</f>" : '') . '<v>' . round($v, 6) . '</v></c>';
                else $datos .= "<c r=\"$ref\" s=\"$s\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . self::xml($v) . '</t></is></c>';
            }
            $datos .= '</row>';
        }
        $ult = chr(64 + count($anchos));
        $this->hojas[] = [$nombre, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"' . ($this->hojas ? '' : ' tabSelected="1"') . '><pane ySplit="' . $filaEnc . '" topLeftCell="A' . ($filaEnc + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>' . $cols . "</cols><sheetData>$datos</sheetData><autoFilter ref=\"A$filaEnc:$ult" . max($filaEnc, count($filas)) . '"/></worksheet>'];
    }

    static function xml($t) {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string)$t), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    function contenido() {
        $cab = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $a = ['[Content_Types].xml' => '', '_rels/.rels' => "$cab<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"$rel/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>"];
        $tipos = $lista = $rels = '';
        foreach ($this->hojas as $i => [$nombre, $xml]) {
            $n = $i + 1; $a["xl/worksheets/sheet$n.xml"] = $xml;
            $tipos .= "<Override PartName=\"/xl/worksheets/sheet$n.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $lista .= '<sheet name="' . self::xml($nombre) . "\" sheetId=\"$n\" r:id=\"rId$n\"/>";
            $rels .= "<Relationship Id=\"rId$n\" Type=\"$rel/worksheet\" Target=\"worksheets/sheet$n.xml\"/>";
        }
        $a['[Content_Types].xml'] = "$cab<Types xmlns=\"http://schemas.openxmlformats.org/package/2006/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/>$tipos</Types>";
        $a['xl/workbook.xml'] = "$cab<workbook xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\" xmlns:r=\"$rel\"><sheets>$lista</sheets><calcPr calcId=\"191029\" fullCalcOnLoad=\"1\"/></workbook>";
        $a['xl/_rels/workbook.xml.rels'] = "$cab<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\">$rels<Relationship Id=\"rIdE\" Type=\"$rel/styles\" Target=\"styles.xml\"/></Relationships>";
        $x = fn($num, $fuente = 0, $fondo = 0, $al = '') => "<xf numFmtId=\"$num\" fontId=\"$fuente\" fillId=\"$fondo\" borderId=\"0\" xfId=\"0\" applyNumberFormat=\"1\" applyFont=\"1\" applyFill=\"1\"" . ($al ? " applyAlignment=\"1\">$al</xf>" : '/>');
        $a['xl/styles.xml'] = "$cab<styleSheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\"><fonts count=\"6\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"16\"/><color rgb=\"FF35541D\"/><name val=\"Calibri\"/></font><font><i/><sz val=\"10\"/><color rgb=\"FF666666\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><color rgb=\"FFFFFFFF\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font><font><sz val=\"11\"/><color rgb=\"FFB45309\"/><name val=\"Calibri\"/></font></fonts>"
            . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF4E7A2B"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE6EFDB"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="11">'
            . $x(0) . $x(0, 1) . $x(0, 2) . $x(0, 3, 2, '<alignment horizontal="center" vertical="center" wrapText="1"/>') . $x(4) . $x(3) . $x(10) . $x(4, 4, 3) . $x(3, 4, 3) . $x(0, 4, 3) . $x(0, 5)
            . '</cellXfs></styleSheet>';
        return self::zip($a);
    }

    // Un .xlsx es un ZIP. Se arma a mano para no depender de la extensión zip de PHP.
    private static function zip($archivos) {
        $cuerpo = $indice = '';
        foreach ($archivos as $nombre => $dato) {
            $z = gzdeflate($dato, 6);
            $info = pack('vvvvvVVVvv', 20, 0x0800, 8, 0, 0x5A21, crc32($dato), strlen($z), strlen($dato), strlen($nombre), 0);
            $indice .= "PK\x01\x02" . pack('v', 20) . $info . pack('vvvVV', 0, 0, 0, 0, strlen($cuerpo)) . $nombre;
            $cuerpo .= "PK\x03\x04" . $info . $nombre . $z;
        }
        $n = count($archivos);
        return $cuerpo . $indice . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $n, $n, strlen($indice), strlen($cuerpo), 0);
    }
}

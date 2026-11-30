<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Tạo file Excel (.xlsx) chuẩn OOXML không cần thư viện ngoài, hỗ trợ nhiều sheet,
 * tiêu đề in đậm nền xanh nhạt, giữ đúng kiểu số và tiếng Việt UTF-8.
 */
class SimpleXlsxWriter
{
    /** @var list<array{name: string, headers: list<string>, rows: list<list<int|float|string|null>>}> */
    private array $sheets = [];

    /**
     * @param  list<string>  $headers
     * @param  list<list<int|float|string|null>>  $rows
     */
    public function addSheet(string $name, array $headers, array $rows): self
    {
        // Excel giới hạn tên sheet <= 31 ký tự, không chứa []:*?/\
        $clean = preg_replace('/[\[\]:\*\?\/\\\\]/u', ' ', trim($name)) ?: 'Sheet';
        $clean = mb_substr($clean, 0, 31);

        $this->sheets[] = [
            'name' => $clean,
            'headers' => $headers,
            'rows' => $rows,
        ];

        return $this;
    }

    /** Xuất nội dung nhị phân của file .xlsx. */
    public function toBinary(): string
    {
        if ($this->sheets === []) {
            $this->addSheet('Sheet1', ['Trống'], []);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'sf_xlsx_');
        if ($tmp === false) {
            throw new RuntimeException('Không tạo được file tạm để xuất Excel.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new RuntimeException('Không mở được gói nén .xlsx.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());

        foreach ($this->sheets as $idx => $sheet) {
            $num = $idx + 1;
            $zip->addFromString("xl/worksheets/sheet{$num}.xml", $this->sheetXml($sheet['headers'], $sheet['rows']));
        }

        $zip->close();
        $binary = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $binary;
    }

    private function contentTypesXml(): string
    {
        $overrides = '';
        foreach ($this->sheets as $idx => $_) {
            $num = $idx + 1;
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$num.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookXml(): string
    {
        $sheetsXml = '';
        foreach ($this->sheets as $idx => $sheet) {
            $num = $idx + 1;
            $sheetsXml .= '<sheet name="'.$this->esc($sheet['name']).'" sheetId="'.$num.'" r:id="rId'.$num.'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheetsXml.'</sheets>'
            .'</workbook>';
    }

    private function workbookRelsXml(): string
    {
        $rels = '';
        foreach ($this->sheets as $idx => $_) {
            $num = $idx + 1;
            $rels .= '<Relationship Id="rId'.$num.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$num.'.xml"/>';
        }
        $styleId = count($this->sheets) + 1;
        $rels .= '<Relationship Id="rId'.$styleId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>';
    }

    private function stylesXml(): string
    {
        // Style 0: thường; Style 1: tiêu đề in đậm + nền xanh lá nhạt; Style 2: số nguyên có dấu phân cách
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FF065F46"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFD1D5DB"/></left>'
            .'<right style="thin"><color rgb="FFD1D5DB"/></right>'
            .'<top style="thin"><color rgb="FFD1D5DB"/></top>'
            .'<bottom style="thin"><color rgb="FF059669"/></bottom>'
            .'<diagonal/>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<int|float|string|null>>  $rows
     */
    private function sheetXml(array $headers, array $rows): string
    {
        $colCount = count($headers);
        $widths = array_fill(0, max(1, $colCount), 12);

        foreach ($headers as $c => $h) {
            $widths[$c] = max($widths[$c], min(42, mb_strlen($h) + 5));
        }

        foreach (array_slice($rows, 0, 200) as $row) {
            foreach ($row as $c => $val) {
                $len = mb_strlen((string) ($val ?? ''));
                $widths[$c] = max($widths[$c] ?? 12, min(42, $len + 3));
            }
        }

        $colsXml = '<cols>';
        foreach ($widths as $c => $w) {
            $colNum = $c + 1;
            $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$w.'" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $sheetData = '<sheetData>';
        $sheetData .= $this->rowXml(1, $headers, true);
        foreach ($rows as $rIdx => $row) {
            $sheetData .= $this->rowXml($rIdx + 2, $row, false);
        }
        $sheetData .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .$colsXml
            .$sheetData
            .'</worksheet>';
    }

    /** @param  list<int|float|string|null>  $cells */
    private function rowXml(int $rowNum, array $cells, bool $isHeader): string
    {
        $xml = '<row r="'.$rowNum.'">';
        foreach ($cells as $cIdx => $val) {
            $ref = self::colLetter($cIdx).$rowNum;
            if ($isHeader) {
                $xml .= '<c r="'.$ref.'" t="inlineStr" s="1"><is><t>'.$this->esc((string) ($val ?? '')).'</t></is></c>';
            } elseif (is_int($val) || is_float($val)) {
                $xml .= '<c r="'.$ref.'" s="2"><v>'.$val.'</v></c>';
            } else {
                $xml .= '<c r="'.$ref.'" t="inlineStr"><is><t>'.$this->esc((string) ($val ?? '')).'</t></is></c>';
            }
        }
        $xml .= '</row>';

        return $xml;
    }

    private static function colLetter(int $index): string
    {
        $letter = '';
        $i = $index;
        while ($i >= 0) {
            $letter = chr(65 + ($i % 26)).$letter;
            $i = intdiv($i, 26) - 1;
        }

        return $letter;
    }

    private function esc(string $text): string
    {
        // Loại bỏ ký tự điều khiển không hợp lệ trong XML 1.0
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

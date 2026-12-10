<?php

namespace App\Support\Kho;

use SimpleXMLElement;
use Throwable;
use ZipArchive;

/**
 * Đọc kiểu của từng ô trong file .xlsx (màu nền, màu chữ, đậm, nghiêng, cỡ chữ, phông, căn lề, xuống dòng) và chiều cao
 * dòng, để trang web tô màu từng dòng giống sheet. Đọc thẳng XML vì OpenSpout không trả kiểu ô.
 */
final class KieuXlsx
{
    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** Màu theo theme của Google Sheets: 0 là nền (trắng), 1 là chữ (đen). */
    private const MAU_THEME = [0 => 'FFFFFF', 1 => '000000'];

    /**
     * @param  array<string, list<string>>  $cotTheoTab  tên tab => các cột cần đọc (chữ cái)
     * @return array<string, array<int, array<string, mixed>>> tên tab => số dòng => ['cao' => pt, 'A' => kiểu, ...]
     */
    public static function doc(string $duongDan, array $cotTheoTab): array
    {
        $zip = new ZipArchive;

        if ($zip->open($duongDan) !== true) {
            return [];
        }

        try {
            $kieuO = self::kieuO($zip);
            $ra = [];

            foreach (self::duongDanTab($zip) as $ten => $tep) {
                if (! isset($cotTheoTab[$ten])) {
                    continue;
                }

                $xml = self::xml($zip, $tep);

                if ($xml === null) {
                    continue;
                }

                $ra[$ten] = self::docTab($xml, $cotTheoTab[$ten], $kieuO);
            }

            return $ra;
        } catch (Throwable) {
            return [];
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  list<string>  $cot
     * @param  list<array<string, mixed>>  $kieuO
     * @return array<int, array<string, mixed>>
     */
    private static function docTab(SimpleXMLElement $xml, array $cot, array $kieuO): array
    {
        $ra = [];
        $can = array_flip($cot);

        foreach ($xml->sheetData->row ?? [] as $hang) {
            $so = (int) $hang['r'];
            $dong = [];

            if (isset($hang['ht']) && (string) $hang['customHeight'] === '1') {
                $dong['cao'] = round((float) $hang['ht'], 2);
            }

            foreach ($hang->c as $o) {
                $chu = preg_replace('/\d+/', '', (string) $o['r']);

                if (! isset($can[$chu])) {
                    continue;
                }

                $kieu = $kieuO[(int) ($o['s'] ?? 0)] ?? [];

                if ($kieu !== []) {
                    $dong[$chu] = $kieu;
                }
            }

            if ($dong !== []) {
                $ra[$so] = $dong;
            }
        }

        return $ra;
    }

    /** @return array<string, string> tên tab => đường dẫn XML trong file zip */
    private static function duongDanTab(ZipArchive $zip): array
    {
        $so = self::xml($zip, 'xl/workbook.xml');
        $lienKet = self::xml($zip, 'xl/_rels/workbook.xml.rels');

        if ($so === null || $lienKet === null) {
            return [];
        }

        $dich = [];

        foreach ($lienKet->Relationship as $r) {
            $dich[(string) $r['Id']] = 'xl/'.ltrim(preg_replace('#^/?xl/#', '', (string) $r['Target']), '/');
        }

        $ra = [];

        foreach ($so->sheets->sheet ?? [] as $tab) {
            $id = (string) $tab->attributes(self::NS_R)['id'];

            if (isset($dich[$id])) {
                $ra[(string) $tab['name']] = $dich[$id];
            }
        }

        return $ra;
    }

    /** @return list<array<string, mixed>> kiểu theo chỉ số xf (thuộc tính s của ô) */
    private static function kieuO(ZipArchive $zip): array
    {
        $xml = self::xml($zip, 'xl/styles.xml');

        if ($xml === null) {
            return [];
        }

        $phong = [];

        foreach ($xml->fonts->font ?? [] as $f) {
            $phong[] = array_filter([
                'dam' => isset($f->b) && (string) ($f->b['val'] ?? '1') !== '0',
                'nghieng' => isset($f->i) && (string) ($f->i['val'] ?? '1') !== '0',
                'gach' => isset($f->strike) && (string) ($f->strike['val'] ?? '1') !== '0',
                'co' => isset($f->sz) ? (float) $f->sz['val'] : null,
                'mau' => isset($f->color) ? self::mau($f->color) : null,
                'phong' => isset($f->name) ? trim((string) $f->name['val'], '"\' ') : null,
            ], fn (mixed $v): bool => $v !== null && $v !== false);
        }

        $nen = [];

        foreach ($xml->fills->fill ?? [] as $f) {
            $mau = isset($f->patternFill) && (string) $f->patternFill['patternType'] === 'solid' && isset($f->patternFill->fgColor)
                ? self::mau($f->patternFill->fgColor)
                : null;
            $nen[] = $mau;
        }

        $ra = [];

        foreach ($xml->cellXfs->xf ?? [] as $xf) {
            $kieu = $phong[(int) $xf['fontId']] ?? [];
            $mauNen = $nen[(int) $xf['fillId']] ?? null;

            if ($mauNen !== null) {
                $kieu['nen'] = $mauNen;
            }

            if (isset($xf->alignment)) {
                $kieu += array_filter([
                    'can' => (string) $xf->alignment['horizontal'] ?: null,
                    'can_doc' => (string) $xf->alignment['vertical'] ?: null,
                    'xuong_dong' => (string) $xf->alignment['wrapText'] === '1',
                ], fn (mixed $v): bool => $v !== null && $v !== false);
            }

            $ra[] = $kieu;
        }

        return $ra;
    }

    private static function mau(SimpleXMLElement $mau): ?string
    {
        if (isset($mau['rgb'])) {
            $rgb = strtoupper((string) $mau['rgb']);

            return preg_match('/\A(?:[0-9A-F]{2})?([0-9A-F]{6})\z/', $rgb, $m) === 1 ? $m[1] : null;
        }

        return isset($mau['theme']) ? (self::MAU_THEME[(int) $mau['theme']] ?? null) : null;
    }

    /**
     * Kiểu một ô thành CSS: cỡ chữ đổi từ pt sang px (×4/3), ô không ghi cỡ chữ là 10pt như sheet.
     * Chỉ nhận giá trị đúng dạng (màu hex, tên phông chữ cái) vì kiểu lấy từ file người dùng tải lên.
     *
     * @param  array<string, mixed>|null  $kieu
     */
    public static function css(?array $kieu): string
    {
        if ($kieu === null || $kieu === []) {
            return '';
        }

        $css = [];
        $mau = fn (mixed $m): ?string => is_string($m) && preg_match('/\A[0-9A-F]{6}\z/', $m) === 1 ? '#'.$m : null;

        if ($nen = $mau($kieu['nen'] ?? null)) {
            $css[] = 'background:'.$nen;
        }

        if ($chu = $mau($kieu['mau'] ?? null)) {
            $css[] = 'color:'.$chu;
        }

        $co = is_numeric($kieu['co'] ?? null) ? (float) $kieu['co'] : 10.0;
        $css[] = 'font-size:'.round(min(max($co, 6), 72) * 4 / 3, 2).'px';
        $phong = preg_replace('/[^A-Za-z0-9 ]/', '', (string) ($kieu['phong'] ?? ''));

        if ($phong !== '') {
            $css[] = "font-family:'{$phong}',".(str_contains($phong, 'Times') ? 'serif' : 'Arial,sans-serif');
        }

        $css[] = 'font-weight:'.(! empty($kieu['dam']) ? 700 : 400);

        if (! empty($kieu['nghieng'])) {
            $css[] = 'font-style:italic';
        }

        if (! empty($kieu['gach'])) {
            $css[] = 'text-decoration:line-through';
        }

        if (in_array($kieu['can'] ?? null, ['left', 'center', 'right'], true)) {
            $css[] = 'text-align:'.$kieu['can'];
        }

        $css[] = 'vertical-align:'.match ($kieu['can_doc'] ?? 'bottom') {
            'center' => 'middle',
            'top' => 'top',
            default => 'bottom',
        };

        return implode(';', $css);
    }

    private static function xml(ZipArchive $zip, string $tep): ?SimpleXMLElement
    {
        $noiDung = $zip->getFromName($tep);

        if ($noiDung === false) {
            return null;
        }

        $xml = simplexml_load_string($noiDung, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);

        return $xml === false ? null : $xml;
    }
}

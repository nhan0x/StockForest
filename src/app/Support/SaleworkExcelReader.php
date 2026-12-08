<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Đọc các dòng xuất bán hàng từ tệp Excel Salework dạng .xlsx.
 *
 * Dòng có mã sản phẩm chưa ghép với danh mục (ví dụ quà tặng đã ngừng theo dõi) không làm hỏng cả file:
 * chúng bị bỏ khỏi phần so sánh và được gom lại trong {@see maChuaGhep()} để màn hình cảnh báo.
 */
class SaleworkExcelReader
{
    /** @var array<string, array{so_luong: int, phieu: list<string>}> */
    private array $chuaGhep = [];

    /** @return array<string, array{kenh: string, so_don: int, dong: array<string, int>}> */
    public function read(string $path): array
    {
        $this->chuaGhep = [];
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('Không mở được tệp Excel.');
        }

        try {
            $sharedStrings = $this->sharedStrings($zip);
            $sheetPath = $this->firstSheetPath($zip);
            $xml = simplexml_load_string($zip->getFromName($sheetPath) ?: '', SimpleXMLElement::class, LIBXML_NONET);

            if (! $xml) {
                throw new RuntimeException('Tệp Excel không có bảng tính hợp lệ.');
            }

            $rows = $this->rows($xml, $sharedStrings);
            $headerIndex = $this->findHeader($rows);

            if ($headerIndex === null) {
                throw new RuntimeException('Không tìm thấy các cột Mã phiếu, Sản phẩm và Số lượng trong Excel.');
            }

            $headers = $this->headers($rows[$headerIndex]);
            $products = $this->productKeys();
            $records = [];

            foreach (array_slice($rows, $headerIndex + 1) as $row) {
                $ma = strtoupper(trim((string) ($row[$headers['ma']] ?? '')));
                $loai = trim((string) ($row[$headers['loai']] ?? ''));

                if ($ma === '' || ($loai !== '' && mb_stripos($loai, 'xuất bán hàng') === false)) {
                    continue;
                }

                $status = trim((string) ($row[$headers['trang_thai']] ?? ''));
                if ($status !== '' && ! str_contains($this->normalize($status), 'hoan thanh')) {
                    continue;
                }

                $maSanPham = trim((string) ($row[$headers['san_pham']] ?? ''));
                $sanPham = $products[mb_strtolower($maSanPham)] ?? null;
                $soLuong = (int) ($row[$headers['so_luong']] ?? 0);

                if ($soLuong <= 0) {
                    continue;
                }

                if ($sanPham === null) {
                    $this->ghiChuaGhep($maSanPham, $ma, $soLuong);

                    continue;
                }

                $nguoiXuLy = (string) ($row[$headers['nguoi_xu_ly']] ?? '');
                $moTa = (string) ($row[$headers['mo_ta']] ?? '');
                $kenh = $this->channel($nguoiXuLy.' '.$moTa);
                $records[$ma] ??= ['kenh' => $kenh, 'so_don' => $this->orderCount($moTa), 'dong' => []];
                $records[$ma]['dong'][$sanPham] = ($records[$ma]['dong'][$sanPham] ?? 0) + $soLuong;
                if ($records[$ma]['kenh'] === 'Khác' && $kenh !== 'Khác') {
                    $records[$ma]['kenh'] = $kenh;
                }
                if ($records[$ma]['so_don'] === 0) {
                    $records[$ma]['so_don'] = $this->orderCount($moTa);
                }
            }

            if ($records === [] && $this->chuaGhep !== []) {
                throw new RuntimeException('File chỉ có mã sản phẩm chưa ghép với danh mục StockForest: '
                    .implode(', ', array_keys($this->chuaGhep)).'. Ghép mã Salework ở Sản phẩm và combo rồi so lại.');
            }

            if ($records === []) {
                throw new RuntimeException('Không đọc được dòng xuất bán hợp lệ. Kiểm tra mã sản phẩm và dữ liệu trong file.');
            }

            return $records;
        } finally {
            $zip->close();
        }
    }

    /**
     * Các dòng của lần đọc gần nhất bị bỏ qua vì mã sản phẩm chưa ghép, gộp theo mã Salework.
     *
     * @return array<string, array{so_luong: int, phieu: list<string>}>
     */
    public function maChuaGhep(): array
    {
        return $this->chuaGhep;
    }

    private function ghiChuaGhep(string $maSanPham, string $maPhieu, int $soLuong): void
    {
        $khoa = $maSanPham === '' ? '(trống)' : $maSanPham;
        $this->chuaGhep[$khoa] ??= ['so_luong' => 0, 'phieu' => []];
        $this->chuaGhep[$khoa]['so_luong'] += $soLuong;

        if (! in_array($maPhieu, $this->chuaGhep[$khoa]['phieu'], true)) {
            $this->chuaGhep[$khoa]['phieu'][] = $maPhieu;
        }
    }

    /** @return array<string, string> */
    private function productKeys(): array
    {
        $keys = [];

        foreach (DuLieuMau::sanPham() as $key => $product) {
            if (filled($product['ma_salework'])) {
                $keys[mb_strtolower($product['ma_salework'])] = $key;
            }
        }

        return $keys;
    }

    /** @return array<int, string> */
    private function sharedStrings(ZipArchive $zip): array
    {
        $content = $zip->getFromName('xl/sharedStrings.xml');
        if ($content === false) {
            return [];
        }

        $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET);
        if (! $xml) {
            return [];
        }

        $xml->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        return collect($xml->xpath('//x:si') ?: [])
            ->map(fn (SimpleXMLElement $item): string => implode('', array_map(
                fn (SimpleXMLElement $text): string => (string) $text,
                $item->xpath('.//x:t') ?: [],
            )))
            ->all();
    }

    private function firstSheetPath(ZipArchive $zip): string
    {
        $workbookContent = $zip->getFromName('xl/workbook.xml');
        $relationshipsContent = $zip->getFromName('xl/_rels/workbook.xml.rels');
        $workbook = $workbookContent ? simplexml_load_string($workbookContent, SimpleXMLElement::class, LIBXML_NONET) : false;
        $relationships = $relationshipsContent ? simplexml_load_string($relationshipsContent, SimpleXMLElement::class, LIBXML_NONET) : false;

        if (! $workbook || ! $relationships) {
            throw new RuntimeException('Không đọc được cấu trúc bảng tính Excel.');
        }

        $workbook->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $workbook->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $sheet = ($workbook->xpath('//x:sheets/x:sheet') ?: [])[0] ?? null;
        $relationshipId = $sheet ? (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] : '';

        foreach ($relationships->Relationship as $relationship) {
            $attributes = $relationship->attributes();
            if ((string) $attributes['Id'] !== $relationshipId) {
                continue;
            }

            $target = ltrim((string) $attributes['Target'], '/');

            return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
        }

        throw new RuntimeException('Không tìm thấy trang tính đầu tiên trong Excel.');
    }

    /** @return list<array<int, string>> */
    private function rows(SimpleXMLElement $xml, array $sharedStrings): array
    {
        $xml->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $rows = [];

        foreach ($xml->xpath('//x:sheetData/x:row') ?: [] as $rowXml) {
            $row = [];

            foreach ($rowXml->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main')->c as $cell) {
                $attributes = $cell->attributes();
                preg_match('/^([A-Z]+)/', (string) $attributes['r'], $match);
                $column = $this->columnIndex($match[1] ?? 'A');
                $type = (string) $attributes['t'];
                $value = match ($type) {
                    's' => $sharedStrings[(int) ($cell->v ?? 0)] ?? '',
                    'inlineStr' => implode('', array_map(fn (SimpleXMLElement $text): string => (string) $text, $cell->xpath('.//*[local-name()="t"]') ?: [])),
                    default => (string) ($cell->v ?? ''),
                };
                $row[$column] = $value;
            }

            if ($row !== []) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function findHeader(array $rows): ?int
    {
        foreach (array_slice($rows, 0, 30, true) as $index => $row) {
            $names = array_map(fn (string $value): string => $this->normalize($value), $row);
            if (in_array('ma phieu', $names, true) && in_array('san pham', $names, true) && in_array('so luong', $names, true)) {
                return $index;
            }
        }

        return null;
    }

    /** @return array<string, int> */
    private function headers(array $row): array
    {
        $positions = [];
        foreach ($row as $index => $value) {
            $positions[$this->normalize($value)] = $index;
        }

        return [
            'ma' => $positions['ma phieu'],
            'loai' => $positions['loai'] ?? -1,
            'trang_thai' => $positions['trang thai'] ?? -1,
            'san_pham' => $positions['san pham'],
            'so_luong' => $positions['so luong'],
            'nguoi_xu_ly' => $positions['nguoi xu ly'] ?? -1,
            'mo_ta' => $positions['mo ta'] ?? -1,
        ];
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = strtr($value, ['á' => 'a', 'à' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a', 'ă' => 'a', 'ắ' => 'a', 'ằ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a', 'â' => 'a', 'ấ' => 'a', 'ầ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a', 'é' => 'e', 'è' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e', 'ê' => 'e', 'ế' => 'e', 'ề' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e', 'í' => 'i', 'ì' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i', 'ó' => 'o', 'ò' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o', 'ô' => 'o', 'ố' => 'o', 'ồ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o', 'ơ' => 'o', 'ớ' => 'o', 'ờ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o', 'ú' => 'u', 'ù' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u', 'ư' => 'u', 'ứ' => 'u', 'ừ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u', 'ý' => 'y', 'ỳ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y', 'đ' => 'd']);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '');
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }

        return max(0, $index - 1);
    }

    private function channel(string $value): string
    {
        return match (true) {
            mb_stripos($value, 'shopee') !== false => 'Shopee',
            mb_stripos($value, 'tiktok') !== false => 'TikTok',
            default => 'Khác',
        };
    }

    private function orderCount(string $description): int
    {
        return preg_match('/(\d+)\s*đơn/iu', $description, $match) ? (int) $match[1] : 0;
    }
}

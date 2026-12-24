<?php

namespace App\Services\Greasing;

use Phar;
use PharData;
use RuntimeException;
use SimpleXMLElement;

/**
 * Reads the first sheet of a "SCHEDULE GREASING" workbook into a plain grid
 * that GreasingScheduleImporter understands. The schedule itself is drawn
 * with cell colours (yellow = planned week), so fills are read along with
 * the values.
 *
 * An .xlsx file is a zip of XML parts. It is opened with PHP's bundled Phar
 * extension and parsed directly, so the import does not depend on the zip
 * extension (ZipArchive), which the dev container lacks.
 *
 * Grid shape, keyed by row number:
 *   ['values' => [colIndex => value], 'yellow' => [colIndex, ...], 'filled' => [colIndex, ...]]
 * Column indexes are 1-based (A = 1). Empty cells are left out.
 */
class GreasingWorkbookReader
{
    private const YELLOW = 'FFFF00';

    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @return array<int, array{values: array<int, mixed>, yellow: list<int>, filled: list<int>}>
     */
    public function read(string $path): array
    {
        // Phar only opens archives whose name ends in a known extension, and
        // uploads are stored without one: work on a uniquely named copy.
        $base = tempnam(sys_get_temp_dir(), 'greasing');
        $copy = $base.'.zip';

        if (! copy($path, $copy)) {
            @unlink($base);

            throw new RuntimeException('Could not copy the uploaded workbook.');
        }

        try {
            new PharData($copy);
            $root = 'phar://'.$copy.'/';

            $sharedStrings = $this->sharedStrings($root);
            [$fillOf, $fills] = $this->styles($root);

            return $this->sheet($this->part($root, $this->firstSheetPath($root)), $sharedStrings, $fillOf, $fills);
        } finally {
            try {
                Phar::unlinkArchive($copy);
            } catch (\Throwable) {
                @unlink($copy);
            }
            @unlink($base);
        }
    }

    private function part(string $root, string $name): SimpleXMLElement
    {
        $xml = @file_get_contents($root.$name);

        if ($xml === false) {
            throw new RuntimeException("Workbook part {$name} is missing.");
        }

        return new SimpleXMLElement($xml);
    }

    /** Path inside the archive of the first worksheet, e.g. "xl/worksheets/sheet1.xml". */
    private function firstSheetPath(string $root): string
    {
        $sheet = $this->part($root, 'xl/workbook.xml')->sheets->sheet[0] ?? null;

        if (! $sheet) {
            throw new RuntimeException('The workbook has no sheet.');
        }

        $relId = (string) $sheet->attributes(self::NS_REL)['id'];

        foreach ($this->part($root, 'xl/_rels/workbook.xml.rels')->Relationship as $rel) {
            if ((string) $rel['Id'] === $relId) {
                $target = ltrim((string) $rel['Target'], '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        throw new RuntimeException('The first sheet could not be located.');
    }

    /** @return list<string> */
    private function sharedStrings(string $root): array
    {
        if (! file_exists($root.'xl/sharedStrings.xml')) {
            return [];
        }

        $strings = [];

        foreach ($this->part($root, 'xl/sharedStrings.xml')->si as $si) {
            $strings[] = $this->text($si);
        }

        return $strings;
    }

    /**
     * @return array{0: list<int>, 1: list<array{solid: bool, rgb: ?string}>} style index => fill id, fill id => fill
     */
    private function styles(string $root): array
    {
        if (! file_exists($root.'xl/styles.xml')) {
            return [[], []];
        }

        $styles = $this->part($root, 'xl/styles.xml');
        $fills = [];

        foreach ($styles->fills->fill ?? [] as $fill) {
            $pattern = $fill->patternFill;
            $rgb = isset($pattern->fgColor) ? (string) $pattern->fgColor['rgb'] : '';

            $fills[] = [
                'solid' => isset($pattern) && (string) $pattern['patternType'] === 'solid',
                'rgb' => $rgb !== '' ? strtoupper(substr($rgb, -6)) : null,
            ];
        }

        $fillOf = [];

        foreach ($styles->cellXfs->xf ?? [] as $xf) {
            $fillOf[] = (int) $xf['fillId'];
        }

        return [$fillOf, $fills];
    }

    private function sheet(SimpleXMLElement $sheet, array $sharedStrings, array $fillOf, array $fills): array
    {
        $grid = [];

        foreach ($sheet->sheetData->row ?? [] as $row) {
            $entry = ['values' => [], 'yellow' => [], 'filled' => []];

            foreach ($row->c as $cell) {
                $col = $this->columnIndex((string) $cell['r']);
                $value = $this->value($cell, $sharedStrings);

                if ($value !== null && $value !== '') {
                    $entry['values'][$col] = $value;
                }

                $fill = $fills[$fillOf[(int) $cell['s']] ?? 0] ?? null;

                if ($fill && $fill['solid']) {
                    $entry['filled'][] = $col;

                    if ($fill['rgb'] === self::YELLOW) {
                        $entry['yellow'][] = $col;
                    }
                }
            }

            if ($entry['values'] || $entry['yellow']) {
                $grid[(int) $row['r']] = $entry;
            }
        }

        return $grid;
    }

    private function value(SimpleXMLElement $cell, array $sharedStrings): mixed
    {
        $type = (string) $cell['t'];

        if ($type === 'inlineStr') {
            return $this->text($cell->is);
        }

        $raw = isset($cell->v) ? (string) $cell->v : null;

        if ($raw === null || $raw === '') {
            return null;
        }

        return match ($type) {
            's' => $sharedStrings[(int) $raw] ?? null,
            'str', 'e' => $raw,
            'b' => $raw === '1',
            default => is_numeric($raw) ? $raw + 0 : $raw,
        };
    }

    /** Text of a shared or inline string, rich-text runs included. */
    private function text(SimpleXMLElement $node): string
    {
        $text = '';

        foreach ($node->xpath('.//*[local-name()="t"]') ?: [] as $t) {
            $text .= (string) $t;
        }

        return $text;
    }

    /** "BJ240" -> 62. */
    private function columnIndex(string $ref): int
    {
        $index = 0;

        foreach (str_split(preg_replace('/\d+/', '', $ref)) as $letter) {
            $index = $index * 26 + (ord(strtoupper($letter)) - 64);
        }

        return $index;
    }
}

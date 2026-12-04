<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Parsers de CSV/XLSX/XLS sem dependências externas — extraídos verbatim de
 * php/api/import-csv.php (mesma lógica, só realocada para um helper do CI3).
 */

if (!function_exists('readCSV')) {
    function readCSV($file) {
        $rows = [];
        if (($handle = fopen($file, 'r')) !== false) {
            while (($row = fgetcsv($handle)) !== false) {
                $rows[] = $row;
            }
            fclose($handle);
        }
        return $rows;
    }
}

if (!function_exists('readXlsx')) {
    function readXlsx($file) {
        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            return [];
        }

        $sharedStrings = [];
        if (($idx = $zip->locateName('xl/sharedStrings.xml')) !== false) {
            $sharedXml = $zip->getFromIndex($idx);
            if ($sharedXml !== false) {
                $shared = simplexml_load_string($sharedXml);
                if ($shared && isset($shared->si)) {
                    foreach ($shared->si as $si) {
                        if (isset($si->t)) {
                            $sharedStrings[] = (string) $si->t;
                        } else {
                            $text = '';
                            foreach ($si->xpath('.//t') as $t) {
                                $text .= (string) $t;
                            }
                            $sharedStrings[] = $text;
                        }
                    }
                }
            }
        }

        $sheetName = 'xl/worksheets/sheet1.xml';
        if (($idx = $zip->locateName($sheetName)) === false) {
            $zip->close();
            return [];
        }

        $sheetXml = $zip->getFromIndex($idx);
        $zip->close();
        if ($sheetXml === false) {
            return [];
        }

        $sheet = simplexml_load_string($sheetXml);
        if (!$sheet || !isset($sheet->sheetData->row)) {
            return [];
        }

        $rows = [];
        foreach ($sheet->sheetData->row as $row) {
            $rowData = [];
            foreach ($row->c as $cell) {
                $value = '';
                $cellType = (string) $cell['t'];
                if (isset($cell->v)) {
                    $cellValue = (string) $cell->v;
                    if ($cellType === 's') {
                        $index = (int) $cellValue;
                        $value = $sharedStrings[$index] ?? '';
                    } else {
                        $value = $cellValue;
                    }
                }
                $rowData[] = $value;
            }
            $rows[] = $rowData;
        }

        return $rows;
    }
}

if (!function_exists('readXls')) {
    function readXls($file) {
        $data = file_get_contents($file);
        if ($data === false || substr($data, 0, 8) !== "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
            return [];
        }

        $sectorSize = 1 << unpack('v', substr($data, 30, 2))[1];
        $numFATSectors = unpack('V', substr($data, 44, 4))[1];
        $firstDirSector = unpack('V', substr($data, 48, 4))[1];

        $fat = [];
        for ($i = 0; $i < $numFATSectors; $i++) {
            $sectorData = substr($data, 512 + $i * $sectorSize, $sectorSize);
            for ($j = 0; $j < $sectorSize; $j += 4) {
                $fat[] = unpack('V', substr($sectorData, $j, 4))[1];
            }
        }

        $dirStream = '';
        $sector = $firstDirSector;
        while ($sector !== 0xFFFFFFFE && $sector < count($fat)) {
            $dirStream .= substr($data, 512 + $sector * $sectorSize, $sectorSize);
            $sector = $fat[$sector];
        }

        $entries = [];
        for ($pos = 0; $pos < strlen($dirStream); $pos += 128) {
            $entry = substr($dirStream, $pos, 128);
            $nameLen = unpack('v', substr($entry, 0, 2))[1];
            if ($nameLen <= 0) {
                continue;
            }
            $name = mb_convert_encoding(substr($entry, 0, $nameLen - 2), 'UTF-8', 'UTF-16LE');
            $type = ord($entry[66]);
            $startSector = unpack('V', substr($entry, 116, 4))[1];
            $size = unpack('V', substr($entry, 120, 4))[1];
            $entries[$name] = [
                'type'  => $type,
                'start' => $startSector,
                'size'  => $size,
            ];
        }

        $streamName = isset($entries['Workbook']) ? 'Workbook' : (isset($entries['Book']) ? 'Book' : null);
        if ($streamName === null) {
            return [];
        }

        $stream = '';
        $sector = $entries[$streamName]['start'];
        while ($sector !== 0xFFFFFFFE && $sector < count($fat)) {
            $stream .= substr($data, 512 + $sector * $sectorSize, $sectorSize);
            $sector = $fat[$sector];
        }
        $stream = substr($stream, 0, $entries[$streamName]['size']);

        return parseXlsBiff($stream);
    }
}

if (!function_exists('parseXlsBiff')) {
    function parseXlsBiff($stream) {
        $rows = [];
        $sharedStrings = [];
        $pos = 0;
        $streamLen = strlen($stream);

        while ($pos + 4 <= $streamLen) {
            $recType = unpack('v', substr($stream, $pos, 2))[1];
            $recLen = unpack('v', substr($stream, $pos + 2, 2))[1];
            $recData = substr($stream, $pos + 4, $recLen);

            if ($recType === 0x00FC) { // SST
                $sstData = $recData;
                $nextPos = $pos + 4 + $recLen;
                while ($nextPos + 4 <= $streamLen && unpack('v', substr($stream, $nextPos, 2))[1] === 0x003C) {
                    $contLen = unpack('v', substr($stream, $nextPos + 2, 2))[1];
                    $sstData .= substr($stream, $nextPos + 4, $contLen);
                    $nextPos += 4 + $contLen;
                }
                $sharedStrings = parseXlsSst($sstData);
                $pos = $nextPos;
                continue;
            }

            if ($recType === 0x00FD) { // LABELSST
                $row = unpack('v', substr($recData, 0, 2))[1];
                $col = unpack('v', substr($recData, 2, 2))[1];
                $sstIndex = unpack('V', substr($recData, 6, 4))[1];
                $rows[$row][$col] = $sharedStrings[$sstIndex] ?? '';
            } elseif ($recType === 0x0204) { // LABEL
                $row = unpack('v', substr($recData, 0, 2))[1];
                $col = unpack('v', substr($recData, 2, 2))[1];
                $str = parseXlsString(substr($recData, 6));
                $rows[$row][$col] = $str;
            } elseif ($recType === 0x0203) { // NUMBER
                $row = unpack('v', substr($recData, 0, 2))[1];
                $col = unpack('v', substr($recData, 2, 2))[1];
                $value = unpack('d', substr($recData, 6, 8))[1];
                $rows[$row][$col] = $value;
            }

            $pos += 4 + $recLen;
        }

        ksort($rows);
        return array_map(function ($row) {
            ksort($row);
            return array_values($row);
        }, $rows);
    }
}

if (!function_exists('parseXlsSst')) {
    function parseXlsSst($data) {
        $strings = [];
        $pos = 8;
        $length = strlen($data);

        while ($pos + 2 <= $length) {
            $charCount = unpack('v', substr($data, $pos, 2))[1];
            $optionFlags = ord($data[$pos + 2]);
            $pos += 3;

            $isUtf16 = ($optionFlags & 0x01) !== 0;
            $hasRich = ($optionFlags & 0x08) !== 0;
            $hasExt = ($optionFlags & 0x04) !== 0;

            $richRuns = 0;
            if ($hasRich) {
                $richRuns = unpack('v', substr($data, $pos, 2))[1];
                $pos += 2;
            }
            $extLen = 0;
            if ($hasExt) {
                $extLen = unpack('V', substr($data, $pos, 4))[1];
                $pos += 4;
            }

            if ($isUtf16) {
                $text = mb_convert_encoding(substr($data, $pos, $charCount * 2), 'UTF-8', 'UTF-16LE');
                $pos += $charCount * 2;
            } else {
                $text = substr($data, $pos, $charCount);
                $pos += $charCount;
            }

            if ($hasRich) {
                $pos += 2 * $richRuns;
            }
            if ($hasExt) {
                $pos += $extLen;
            }

            $strings[] = $text;
        }

        return $strings;
    }
}

if (!function_exists('parseXlsString')) {
    function parseXlsString($data) {
        $charCount = unpack('v', substr($data, 0, 2))[1];
        $optionFlags = ord($data[2]);
        $pos = 3;
        $isUtf16 = ($optionFlags & 0x01) !== 0;
        $text = '';

        if ($isUtf16) {
            $text = mb_convert_encoding(substr($data, $pos, $charCount * 2), 'UTF-8', 'UTF-16LE');
        } else {
            $text = substr($data, $pos, $charCount);
        }

        return $text;
    }
}

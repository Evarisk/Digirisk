<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    lib/digiriskdolibarr_rpsgridimport.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Reading of the RPS-DU grid of the INRS (ED 6403, "grille-evaluation-rps.xlsx") filled outside Digirisk,
 *          to fill the psychosocial assessment of a work unit with it (#5324).
 *
 * Layout of the INRS spreadsheet, for each of the 26 criteria:
 * - a header row: "n -" in column A, the name of the criterion, then the four answers "Jamais / Non",
 *   "Parfois / Plutot non", "Souvent / Plutot oui", "Toujours / Oui" in four columns (D to G);
 * - the row of the question, where the working group marks its answer under one of the four columns: a text
 *   ("X", "x", a tick...) or a filled cell;
 * - the row of the notes ("Notez ici les situations concretes..."), kept as the comment of the criterion once
 *   the sentence of the template is replaced.
 * The criteria are found by their number, so rows inserted or deleted do not shift them. The spreadsheet is
 * read through PhpSpreadsheet, shipped with Dolibarr.
 */

/**
 * Normalize a text of the spreadsheet: lower case, without accents nor extra spaces
 *
 * @param  string $text Text
 * @return string       Normalized text
 */
function digiriskRpsGridImportNormalize(string $text): string
{
    $text = dol_string_unaccent(dol_strtolower(trim($text)));

    return (string) preg_replace('/\s+/', ' ', $text);
}

/**
 * Text of a cell, rich text included
 *
 * @param  \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet      Sheet
 * @param  string                                         $coordinate Coordinate of the cell, "D5"
 * @return string                                                     Text of the cell
 */
function digiriskRpsGridImportCellText($sheet, string $coordinate): string
{
    $value = $sheet->getCell($coordinate)->getValue();
    if ($value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
        $value = $value->getPlainText();
    }

    return trim((string) $value);
}

/**
 * Whether a cell under an answer column is marked: a text, or a fill other than white
 *
 * @param  \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet      Sheet
 * @param  string                                         $coordinate Coordinate of the cell
 * @return bool                                                       True when the cell carries the answer
 */
function digiriskRpsGridImportCellMarked($sheet, string $coordinate): bool
{
    if (digiriskRpsGridImportCellText($sheet, $coordinate) !== '') {
        return true;
    }

    $fill = $sheet->getStyle($coordinate)->getFill();
    if ($fill->getFillType() === \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_NONE || $fill->getFillType() === null) {
        return false;
    }

    $color = strtoupper((string) $fill->getStartColor()->getARGB());

    return !in_array(substr($color, -6), ['FFFFFF', ''], true);
}

/**
 * Read a filled RPS-DU grid
 *
 * @param  string $file Path of the spreadsheet (xlsx, xls or ods)
 * @param  array  $grid Criteria of digiriskRpsQuestionnaireGrid(), by position
 * @return array        found (criteria found in the file), answers (level by position), frequencies (answer picked, 1 for
 *                      never to 4 for always, by position), comments (by position), unanswered and ambiguous (positions
 *                      with no answer, with several), error (translation key when the file is not the grid)
 */
function digiriskRpsGridImportRead(string $file, array $grid): array
{
    $result = ['found' => 0, 'answers' => [], 'frequencies' => [], 'comments' => [], 'unanswered' => [], 'ambiguous' => [], 'error' => ''];

    require_once DOL_DOCUMENT_ROOT . '/includes/phpoffice/phpspreadsheet/src/autoloader.php';
    require_once DOL_DOCUMENT_ROOT . '/includes/Psr/autoloader.php';
    require_once PHPEXCELNEW_PATH . 'Spreadsheet.php';

    try {
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file);
        $book   = $reader->load($file);
    } catch (\Throwable $exception) {
        dol_syslog(__FUNCTION__ . ': ' . $exception->getMessage(), LOG_WARNING);
        $result['error'] = 'PsychosocialGridImportUnreadable';
        return $result;
    }

    // The four answers of the grid, from "never" to "always": the first word of their header cell
    $answerWords = ['jamais' => 1, 'parfois' => 2, 'souvent' => 3, 'toujours' => 4, 'never' => 1, 'sometimes' => 2, 'often' => 3, 'always' => 4];
    // The sentence of the template in the notes, replaced once the group writes there
    $notesTemplate = 'notez ici';

    foreach ($book->getAllSheets() as $sheet) {
        $lastRow    = min($sheet->getHighestRow(), 1000);
        $lastColumn = min(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn()), 30);

        $criteriaRows = [];
        for ($row = 1; $row <= $lastRow; $row++) {
            if (preg_match('/^\s*(\d{1,2})\s*-/', digiriskRpsGridImportCellText($sheet, 'A' . $row), $matches) && isset($grid[(int) $matches[1]]) && !isset($criteriaRows[(int) $matches[1]])) {
                $criteriaRows[(int) $matches[1]] = $row;
            }
        }
        // Another sheet of the workbook, the grid is not there
        if (count($criteriaRows) < count($grid) / 2) {
            continue;
        }

        $result['found'] = count($criteriaRows);

        foreach ($grid as $position => $criterion) {
            if (!isset($criteriaRows[$position])) {
                $result['unanswered'][] = $position;
                continue;
            }
            $row = $criteriaRows[$position];

            // Columns of the four answers, read on the header row of the criterion: D to G in the INRS file
            $columns = [];
            for ($column = 2; $column <= $lastColumn; $column++) {
                $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column);
                $words  = explode(' ', digiriskRpsGridImportNormalize(digiriskRpsGridImportCellText($sheet, $letter . $row)));
                if (isset($answerWords[$words[0]]) && !in_array($answerWords[$words[0]], $columns, true)) {
                    $columns[$letter] = $answerWords[$words[0]];
                }
            }
            if (count($columns) !== 4) {
                $columns = ['D' => 1, 'E' => 2, 'F' => 3, 'G' => 4];
            }

            $marked = [];
            foreach ($columns as $letter => $frequency) {
                if (digiriskRpsGridImportCellMarked($sheet, $letter . ($row + 1))) {
                    $marked[] = $frequency;
                }
            }

            if (count($marked) === 1) {
                $result['frequencies'][$position] = $marked[0];
                $result['answers'][$position]     = digiriskRpsQuestionnaireLevel($criterion, $marked[0]);
            } elseif (count($marked) > 1) {
                $result['ambiguous'][] = $position;
            } else {
                $result['unanswered'][] = $position;
            }

            // Notes of the group, under the question
            $notes = digiriskRpsGridImportCellText($sheet, 'B' . ($row + 2));
            if ($notes !== '' && strpos(digiriskRpsGridImportNormalize($notes), $notesTemplate) !== 0) {
                $result['comments'][$position] = dol_trunc($notes, 1000, 'right', 'UTF-8', 1);
            }
        }

        return $result;
    }

    $result['error'] = 'PsychosocialGridImportNotTheGrid';

    return $result;
}

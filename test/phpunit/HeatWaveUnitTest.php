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
 *      \file       test/phpunit/HeatWaveUnitTest.php
 *      \ingroup    test
 *      \brief      PHPUnit test for the measures against intense heat
 *      \remarks    To run this script as CLI:  phpunit HeatWaveUnitTest.php
 */

global $conf, $user, $langs, $db;

// Load Dolibarr environment
$res = 0;
if (file_exists("../../../htdocs/master.inc.php")) {
    $res = require_once dirname(__FILE__) . '/../../../htdocs/master.inc.php';
}
if (!$res && file_exists("../../../../htdocs/master.inc.php")) {
    $res = require_once dirname(__FILE__) . '/../../../../htdocs/master.inc.php';
}
if (!$res && file_exists("../../../../../htdocs/master.inc.php")) {
    $res = require_once dirname(__FILE__) . '/../../../../../htdocs/master.inc.php';
}
if (!$res) {
    die("Include of main fails");
}

require_once __DIR__ . '/../../lib/digiriskdolibarr_heatwave.lib.php';
require_once __DIR__ . '/../../core/modules/digiriskdolibarr/digiriskdolibarrdocuments/riskassessmentdocument/pdf_riskassessmentdocumentpdf.modules.php';

/**
 * Class for PHPUnit tests
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 * @remarks  backupGlobals must be disabled to have db,conf,user and lang not erased.
 */
class HeatWaveUnitTest extends PHPUnit\Framework\TestCase
{
    /**
     * Texts of the first measures cell printed for a constant.
     *
     * @param  string   $value      Saved text
     * @param  int      $dateUpdate Last save, 0 when the measures were never saved
     * @return string[]             Printed lines
     */
    private function printedLines(string $value, int $dateUpdate): array
    {
        global $conf, $db, $langs;

        $const    = digiriskdolibarr_heatwave_fields()['levels']['yellow']['const'];
        $previous = $conf->global->$const ?? null;

        $conf->global->$const = $value;
        $method = new ReflectionMethod('pdf_riskassessmentdocumentpdf', 'heatWaveCell');
        $method->setAccessible(true);
        $cell = $method->invoke(new pdf_riskassessmentdocumentpdf($db), $const, $dateUpdate, $langs);
        $conf->global->$const = $previous;

        return array_column($cell['blocks'], 'text');
    }

    /**
     * Each text has its own constant, and its name, meaning and suggestion exist in both languages.
     *
     * @return void
     */
    public function testFieldsAreCompleteAndTranslated(): void
    {
        global $conf;

        $fields = digiriskdolibarr_heatwave_fields();
        $this->assertSame(['yellow', 'orange', 'red'], array_keys($fields['levels']));
        $this->assertSame(['water', 'vulnerable', 'alert', 'rescue'], array_keys($fields['topics']));

        $all = array_merge($fields['levels'], $fields['topics']);
        $this->assertCount(count($all), array_unique(array_column($all, 'const')));

        foreach (['fr_FR', 'en_US'] as $code) {
            $outputLangs = new Translate('', $conf);
            $outputLangs->setDefaultLang($code);
            $outputLangs->load('digiriskdolibarr@digiriskdolibarr');
            foreach ($all as $field) {
                foreach (array_filter([$field['label'], $field['label'] . 'Default', $field['meaning'] ?? '']) as $key) {
                    $this->assertNotSame($key, $outputLangs->transnoentities($key), $code . ' ' . $key);
                }
                // The suggestion is a list of measures, not one long sentence
                $this->assertGreaterThan(1, count(digiriskdolibarr_heatwave_lines($outputLangs->transnoentities($field['label'] . 'Default'))), $code . ' ' . $field['label']);
            }
        }
    }

    /**
     * One measure per line: typed bullets and blank lines go, a negative number stays.
     *
     * @return void
     */
    public function testLines(): void
    {
        $this->assertSame([], digiriskdolibarr_heatwave_lines(''));
        $this->assertSame([], digiriskdolibarr_heatwave_lines(" \r\n\n - \n"));
        $this->assertSame(
            ['Pauses', 'Eau', 'Ombre', 'Horaires', '-5 °C en chambre froide', 'Mi-temps'],
            digiriskdolibarr_heatwave_lines("Pauses\r\n- Eau\n\n•Ombre\n  * Horaires  \n-5 °C en chambre froide\nMi-temps")
        );
    }

    /**
     * The document never prints a measure the company did not save.
     *
     * @return void
     */
    public function testDocumentOnlyPrintsSavedMeasures(): void
    {
        global $langs;

        $langs->load('digiriskdolibarr@digiriskdolibarr');
        $toComplete = [$langs->transnoentities('DigiriskDuHeatWaveToComplete')];

        $this->assertSame($toComplete, $this->printedLines('Pauses', 0));
        $this->assertSame($toComplete, $this->printedLines('', dol_now()));
        $this->assertSame(['- Pauses', '- Eau'], $this->printedLines("Pauses\n- Eau", dol_now()));
    }
}

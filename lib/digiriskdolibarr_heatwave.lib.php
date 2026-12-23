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
 * \file    lib/digiriskdolibarr_heatwave.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Library of the measures against intense heat (articles R. 4463-1 to R. 4463-8 of the French labour code),
 *          written in admin/config/heatwave.php and printed in the risk assessment documents.
 */

/**
 * Date of the last time the company saved its measures. Without it the page only suggests texts, and the documents
 * must not print them: a measure nobody approved is not a measure of the company.
 */
const DIGIRISK_HEATWAVE_DATE_CONST = 'DIGIRISKDOLIBARR_HEATWAVE_DATE_UPDATE';

/**
 * Return the texts a company writes about intense heat, in their display order.
 *
 * Each text has the constant that stores it, one measure per line, its article of the labour code and its suggestion,
 * the translation key of its name followed by "Default". The levels carry the colour of the Météo-France vigilance.
 *
 * @return array{levels: array<string, array{const: string, label: string, meaning: string, color: int[], ink: int[]}>, topics: array<string, array{const: string, label: string, article: string}>} Texts
 */
function digiriskdolibarr_heatwave_fields(): array
{
    return [
        'levels' => [
            'yellow' => ['const' => 'DIGIRISKDOLIBARR_HEATWAVE_YELLOW', 'label' => 'HeatWaveYellow', 'meaning' => 'HeatWaveYellowMeaning', 'color' => [255, 214, 64], 'ink' => [70, 52, 0]],
            'orange' => ['const' => 'DIGIRISKDOLIBARR_HEATWAVE_ORANGE', 'label' => 'HeatWaveOrange', 'meaning' => 'HeatWaveOrangeMeaning', 'color' => [240, 140, 40], 'ink' => [60, 30, 0]],
            'red'    => ['const' => 'DIGIRISKDOLIBARR_HEATWAVE_RED', 'label' => 'HeatWaveRed', 'meaning' => 'HeatWaveRedMeaning', 'color' => [204, 40, 40], 'ink' => [255, 255, 255]],
        ],
        'topics' => [
            'water'      => ['const' => 'DIGIRISKDOLIBARR_HEATWAVE_WATER', 'label' => 'HeatWaveWater', 'article' => 'R. 4463-4'],
            'vulnerable' => ['const' => 'DIGIRISKDOLIBARR_HEATWAVE_VULNERABLE', 'label' => 'HeatWaveVulnerable', 'article' => 'R. 4463-5'],
            'alert'      => ['const' => 'DIGIRISKDOLIBARR_HEATWAVE_ALERT', 'label' => 'HeatWaveAlert', 'article' => 'R. 4463-6'],
            'rescue'     => ['const' => 'DIGIRISKDOLIBARR_HEATWAVE_RESCUE', 'label' => 'HeatWaveRescue', 'article' => 'R. 4463-6'],
        ],
    ];
}

/**
 * Split a text into its measures, one per line, without the bullet the user may have typed.
 *
 * @param  string   $text Text of a constant
 * @return string[]       Measures
 */
function digiriskdolibarr_heatwave_lines(string $text): array
{
    $lines = [];
    foreach (preg_split('/\R/u', $text) ?: [] as $line) {
        // A dash or a star only is a bullet when a space follows it: "-5 °C" stays as typed
        $line = trim((string) preg_replace('/^\s*(?:[•·]\s*|[-–*]\s+)/u', '', $line));
        if ($line !== '') {
            $lines[] = $line;
        }
    }

    return $lines;
}

/**
 * Return the emergency numbers saved in the security settings of the company, for the rescue instructions.
 *
 * @param  DoliDB                                     $db Database handler
 * @return array<int, array{label: string, phone: string}> Translation key of the name and phone number, only those that have one
 */
function digiriskdolibarr_heatwave_contacts(DoliDB $db): array
{
    require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
    require_once __DIR__ . '/../class/digiriskresources.class.php';

    $resources = (new DigiriskResources($db))->fetchDigiriskResources();
    $contacts  = [];
    foreach (['SAMU' => 'SAMU', 'Pompiers' => 'Pompiers', 'AllEmergencies' => 'AllEmergencies', 'LabourDoctorSociety' => 'LabourDoctor'] as $ref => $label) {
        $thirdPartyId = (int) ($resources[$ref]->id[0] ?? 0);
        $thirdParty   = new Societe($db);
        if ($thirdPartyId > 0 && $thirdParty->fetch($thirdPartyId) > 0 && dol_strlen((string) $thirdParty->phone) > 0) {
            $contacts[] = ['label' => $label, 'phone' => (string) $thirdParty->phone];
        }
    }

    return $contacts;
}

<?php
/* Copyright (C) 2026 EVARISK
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
 * \file    core/modules/digiriskdolibarr/digiriskdolibarrdocuments/workunitdocument/pdf_workunitdocumentpdf.modules.php
 * \ingroup digiriskdolibarr
 * \brief   Document unique d'une unite de travail en PDF A4 portrait
 */

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../modules_digiriskdolibarrelementpdfdocument.php';

/**
 * Document unique d'une unite de travail en PDF.
 */
class pdf_workunitdocumentpdf extends ModelePDFDigiriskDolibarrElementDu
{
    /**
     * @var string Document type
     */
    public string $document_type = 'workunitdocument';
}

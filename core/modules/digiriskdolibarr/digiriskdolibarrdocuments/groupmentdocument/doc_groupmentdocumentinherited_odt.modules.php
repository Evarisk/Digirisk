<?php
/* Copyright (C) 2021-2025 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 * or see https://www.gnu.org/
 */

/**
 * \file    core/modules/digiriskdolibarr/digiriskdolibarrdocuments/groupmentdocument/doc_groupmentdocumentinherited_odt.modules.php
 * \ingroup digiriskdolibarr
 * \brief   File of class to build ODT groupment document listing inherited (and children) risks
 */

// Load DigiriskDolibarr libraries
require_once __DIR__ . '/../modules_digiriskdolibarrdocument.php';

/**
 * Class to build documents using ODF templates generator
 *
 * Generation logic is shared with the "shared risks" sheet (doc_groupmentdocumentshared_odt): both compute the
 * inherited/children and shared risk tables. The category actually rendered depends only on the ODT template,
 * which contains a single segment set (inheritedRisks1..4 here, sharedRisks1..4 for the shared sheet).
 */
class doc_groupmentdocumentinherited_odt extends ModeleODTDigiriskDolibarrDocument
{
    /**
     * @var string Document type
     *
     * Kept identical to the standard groupment document so numbering, storage directory and the card
     * file listing are reused. The dedicated ODT template is resolved from the document model row
     * description (the *_ADDON_ODT_PATH constant), not from this property.
     */
    public string $document_type = 'groupmentdocument';

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        parent::__construct($db, $this->module, $this->document_type);
    }

    /**
     * Fill all odt tags for segments lines
     *
     * @param  Odf       $odfHandler  Object builder odf library
     * @param  Translate $outputLangs Lang object to use for output
     * @param  array     $moreParam   More param (Object/user/etc)
     *
     * @return int                    1 if OK, <=0 if KO
     * @throws Exception
     */
    public function fillTagsLines(Odf $odfHandler, Translate $outputLangs, array $moreParam): int
    {
        // Load DigiriskDolibarr libraries
        require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_ticket.lib.php';

        $moreParam['filterEvaluator']           = ' AND t.fk_parent = ' . $moreParam['object']->id;
        $moreParam['filterTicket']              = digiriskdolibarr_ticket_service_filter((int) $moreParam['object']->id);
        $moreParam['filter']                    = ' AND t.fk_element = ' . $moreParam['object']->id;
        $moreParam['includeInheritedAndShared'] = true;

        return parent::fillTagsLines($odfHandler, $outputLangs, $moreParam);
    }

    /**
     * Function to build a document on disk
     *
     * @param  SaturneDocuments $objectDocument  Object source to build document
     * @param  Translate        $outputLangs     Lang object to use for output
     * @param  string           $srcTemplatePath Full path of source filename for generator using a template file
     * @param  int              $hideDetails     Do not show line details
     * @param  int              $hideDesc        Do not show desc
     * @param  int              $hideRef         Do not show ref
     * @param  array            $moreParam       More param (Object/user/etc)
     * @return int                               1 if OK, <=0 if KO
     * @throws Exception
     */
    public function write_file(SaturneDocuments $objectDocument, Translate $outputLangs, string $srcTemplatePath, int $hideDetails = 0, int $hideDesc = 0, int $hideRef = 0, array $moreParam = []): int
    {
        global $conf;

        // Load DigiriskDolibarr libraries
        require_once __DIR__ . '/../../../../../class/digiriskresources.class.php';
        require_once __DIR__ . '/../../../../../lib/digiriskdolibarr_ticket.lib.php';

        $digiriskResources = new DigiriskResources($this->db);
        $userTmp           = new User($this->db);

        $moreParam = self::getMoreParam($objectDocument, $moreParam);

        $object = $moreParam['object'];

        // The core leaves out the empty properties of the object: an empty description stayed "{object_description}" on the
        // sheet (#5935). A space keeps the cell blank: setTmpArrayVars() prints "N/A" for an empty value (#6145)
        $tmpArray['object_description'] = (string) $object->description !== '' ? (string) $object->description : ' ';

        if (!empty($object->photo)) {
            $path              = $conf->digiriskdolibarr->multidir_output[$conf->entity] . '/' . $object->element_type . '/' . $object->ref;
            $fileSmall         = saturne_get_thumb_name($object->photo);
            $image             = $path . '/thumbs/' . $fileSmall;
            $tmpArray['photo'] = $image;
        } else {
            $noPhoto           = '/public/theme/common/nophoto.png';
            $tmpArray['photo'] = DOL_DOCUMENT_ROOT . $noPhoto;
        }

        // Public ticket interface: its QR code is drawn for each document, from the address configured now
        $ticketPublicInterfaceUrl = digiriskdolibarr_ticket_public_interface_url();

        $responsibleId = $digiriskResources->getSecurityResponsibleId();
        if ($responsibleId > 0) {
            $userTmp->fetch($responsibleId);
        }

        // @todo The keyword "signature" is needed because we want the image to be cropped to fit in the table
        // The address printed above the QR code goes without its scheme, as on the sheet shown in the risk assessment document
        $tmpArray['helpUrl']               = preg_replace('#^https?://#i', '', $ticketPublicInterfaceUrl);
        $tmpArray['signatureQRCodeTicket'] = digiriskdolibarr_ticket_qrcode_file($ticketPublicInterfaceUrl, $this);
        $tmpArray['securityResponsible']   = $userTmp->id > 0 ? dol_strtoupper($userTmp->lastname) . ' ' . ucfirst($userTmp->firstname) : '';

        // People present in the GP/UT (#5933) and its exposed headcount, from its exposure groups (#5837)
        $tmpArray += $this->peoplePresentTags($object, $outputLangs);
        $tmpArray += $this->exposureTags($object->id, $outputLangs);

        $moreParam['tmparray'] = $tmpArray;

        return parent::write_file($objectDocument, $outputLangs, $srcTemplatePath, $hideDetails, $hideDesc, $hideRef, $moreParam);
    }
}

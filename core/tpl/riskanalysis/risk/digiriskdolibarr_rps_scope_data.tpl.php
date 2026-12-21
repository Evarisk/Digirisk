<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       core/tpl/riskanalysis/risk/digiriskdolibarr_rps_scope_view.tpl.php
 * \ingroup    digiriskdolibarr
 * \brief      Donnees du perimetre RPS : referentiels, risques psychosociaux
 *             deja enregistres et qualification de chaque unite de travail.
 *
 *             Inclus par la liste des risques avant le tableau : le bloc de qualification
 *             ne s affiche qu au niveau de l entite, et la ligne du risque psychosocial
 *             n apparait sur une unite de travail que si elle est declaree concernee.
 *
 *             Qualification : RpsScope ; reponses des evaluations consolidees : RpsAnswer.
 *             Referentiels : Risk::getDangerSubCategories() et Risk::getPsychosocialRiskGrid()
 *             (outil RPS-DU de l INRS, ED 6403).
 *
 * Variables attendues : $activeDigiriskElementList, $langs, $db
 * Variables produites  : $rpsLines (unites de travail), $rpsGroupmentLines (groupements, quand la configuration
 *                       les fait evaluer, #6146), $rpsStateByUnit (etat de chaque ligne des deux), $rpsScale,
 *                       $rpsSubCategories, $rpsJsLabels
 *
 * Une ligne couverte par l'evaluation d'un groupement porte 'coveredBy' (id, ref, label du groupement).
 */

global $conf, $db, $langs;

// Les 6 facteurs de risque psychosocial (positions 0 a 5 du referentiel du module).
// Les positions 6 et 7 decrivent le contexte de prevention et l'impact, pas une exposition.
$rpsSubCategories    = [];
$rpsSubCategoriesAll = [];
$rpsAllSub           = Risk::getDangerSubCategories();
foreach (($rpsAllSub[Risk::PSYCHOSOCIAL_CATEGORY_POSITION] ?? []) as $sub) {
    $rpsSubCategoriesAll[(int) $sub['position']] = $sub;
    if ($sub['position'] <= 5) {
        $rpsSubCategories[(int) $sub['position']] = $sub;
    }
}

// Les 4 reponses de la grille tombent sur les 4 paliers de cotation Digirisk, avec leurs couleurs
// (css/scss/page/_page-rps.scss). Les bornes restent celles de Risk::$cotations.
$rpsScale = [
    1 => ['label' => $langs->trans('Weak'),     'range' => '0-47'],
    2 => ['label' => $langs->trans('Moderate'), 'range' => '48-50'],
    3 => ['label' => $langs->trans('High'),     'range' => '51-79'],
    4 => ['label' => $langs->trans('Extreme'),  'range' => '80-100'],
];

// Libelles des paliers lus par js/modules/psychosocialScope.js pour recalculer la cotation
$rpsScaleLabels = [];
foreach ($rpsScale as $rpsScaleLevel => $rpsScaleMeta) {
    $rpsScaleLabels[$rpsScaleLevel] = $rpsScaleMeta['range'] . ' · ' . $rpsScaleMeta['label'];
}

// Messages de js/modules/psychosocialScope.js, deposes en data-labels sur les blocs .rps-scope.
// Sans entites HTML, le JS les ecrit en texte ; les %s restent pour lui.
$rpsJsLabels = [];
$rpsJsKeys   = [
    'notRated'              => 'PsychosocialRatingNone',
    'stateConcerned'        => 'PsychosocialStateConcerned',
    'stateNotConcerned'     => 'PsychosocialStateNotConcerned',
    'stateToQualify'        => 'PsychosocialStateToQualify',
    'unitSelected'          => 'PsychosocialUnitSelected',
    'unitsSelected'         => 'PsychosocialUnitsSelected',
    'unitsCount'            => 'PsychosocialUnitsCount',
    'qualificationNotSaved' => 'PsychosocialQualificationNotSaved',
    'reasonSaved'           => 'PsychosocialReasonSaved',
    'reasonTitle'           => 'PsychosocialNonExposureReason',
    'reasonPlaceholder'     => 'PsychosocialReasonPlaceholder',
    'cancel'                => 'Cancel',
    'validate'              => 'Validate',
    'undo'                  => 'PsychosocialUndo',
    'rateAtLeastOne'        => 'PsychosocialRateAtLeastOneCriterion',
    'saveFailed'            => 'PsychosocialSaveFailed',
    'gridImporting'         => 'PsychosocialGridImporting',
    'gridImportFailed'      => 'PsychosocialGridImportFailed',
    'gridImportUnanswered'  => 'PsychosocialGridImportUnanswered',
    'gridImportAmbiguous'   => 'PsychosocialGridImportAmbiguous',
    'consolidating'         => 'PsychosocialConsolidating',
    'consolidationFailed'   => 'PsychosocialConsolidationFailed',
    'consolidateNoneSelected' => 'PsychosocialConsolidateNoneSelected',
    'updateFailed'          => 'PsychosocialUpdateFailed',
    'actions'               => 'PsychosocialActions',
    'actionsDone'           => 'PsychosocialActionsDone',
    'actionNotSaved'        => 'PsychosocialActionNotSaved',
    'noLinkableAction'      => 'PsychosocialNoLinkableAction',
    // Fenetre de confirmation (digiriskdolibarr_rps_confirm_modal.tpl.php, #6229)
    'consolidate'               => 'PsychosocialConsolidateSelection',
    'consolidateTitle'          => 'PsychosocialConsolidateConfirmTitle',
    'consolidateText'           => 'PsychosocialConsolidateConfirmText',
    'consolidateRatedAverage'   => 'PsychosocialConsolidateRatedAverage',
    'consolidateRatedWorst'     => 'PsychosocialConsolidateRatedWorst',
    'consolidateAllTitle'       => 'PsychosocialConsolidateAllConfirmTitle',
    'consolidateAllText'        => 'PsychosocialConsolidateAllConfirmText',
    'consolidateAllRatedAverage' => 'PsychosocialConsolidateAllRatedAverage',
    'consolidateAllRatedWorst'  => 'PsychosocialConsolidateAllRatedWorst',
    'consolidateUnitRisks'      => 'PsychosocialConsolidateUnitRisks',
    'consolidateIrreversible'   => 'PsychosocialConsolidateIrreversible',
    'notConcernedTitle'         => 'PsychosocialAssessNotConcernedTitle',
    'notConcernedConfirm'       => 'PsychosocialAssessNotConcernedButton',
    'deleteActionTitle'         => 'PsychosocialDeleteAction',
    'confirmDeleteAction'       => 'PsychosocialConfirmDeleteAction',
    'unlinkActionTitle'         => 'PsychosocialUnlinkAction',
    'confirmUnlinkAction'       => 'PsychosocialConfirmUnlinkAction',
    'unlink'                    => 'PsychosocialUnlink',
    'deleteCriterionTitle'      => 'PsychosocialCustomCriterionConfirmDeleteTitle',
    'confirmDeleteCriterion'    => 'PsychosocialCustomCriterionConfirmDelete',
    'delete'                    => 'Delete',
];
foreach ($rpsJsKeys as $rpsJsKey => $rpsLangKey) {
    $rpsJsLabels[$rpsJsKey] = $langs->transnoentities($rpsLangKey, '%s', '%s', '%s');
}

if (!function_exists('rps_scope_level')) {
    /**
     * Traduit une cotation Digirisk (0 a 100) en palier de la grille RPS (1 a 4).
     *
     * @param  int $cotation Cotation enregistree sur l'evaluation
     * @return int           Palier de 1 a 4
     */
    function rps_scope_level(int $cotation): int
    {
        if ($cotation >= 80) {
            return 4;
        }
        if ($cotation >= 51) {
            return 3;
        }
        if ($cotation >= 48) {
            return 2;
        }
        return 1;
    }

    /**
     * Traduit une moyenne de paliers (1 a 4) en palier consolide.
     *
     * @param  float $average Moyenne des facteurs evalues
     * @return int            Palier de 1 a 4
     */
    function rps_scope_band(float $average): int
    {
        if ($average >= 3.5) {
            return 4;
        }
        if ($average >= 2.5) {
            return 3;
        }
        if ($average >= 1.5) {
            return 2;
        }
        return 1;
    }

    /**
     * Dit si un element descend d'un autre, en remontant les parents.
     *
     * @param  array $elements   Elements actifs indexes par identifiant
     * @param  int   $childId    Element teste
     * @param  int   $ancestorId Ancetre recherche
     * @return bool              Vrai si l'element descend de l'ancetre
     */
    function rps_is_descendant(array $elements, int $childId, int $ancestorId): bool
    {
        $guard   = 0;
        $current = $elements[$childId] ?? null;
        while ($current && $guard++ < 50) {
            if ((int) $current->fk_parent === $ancestorId) {
                return true;
            }
            $current = $elements[$current->fk_parent] ?? null;
        }
        return false;
    }
}

/* --------------------------------------------------------------------------
 * Risques psychosociaux deja enregistres, regroupes par element puis par facteur
 * ----------------------------------------------------------------------- */

if (!isset($rpsExistingByElement)) {
    $rpsExistingByElement = [];
    $rpsExistingRefs      = [];
    $rpsExistingDate      = [];
    $rpsExistingTotal     = 0;
    // Risques de l'ancienne methode, un par facteur, qu'une consolidation archive (#5883) : ce que sa fenetre de
    // confirmation en montre (#6229), et nombre de ceux qui portent un facteur d'exposition, sans lesquels il n'y
    // a rien a consolider
    $rpsLegacyByElement = [];
    $rpsLegacyFactors   = [];

    $sqlRps = 'SELECT r.rowid, r.ref, r.fk_element, r.sub_category, r.description,';
    $sqlRps .= ' (SELECT ra.cotation FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment ra';
    $sqlRps .= '   WHERE ra.fk_risk = r.rowid AND ra.status > 0 ORDER BY ra.rowid DESC LIMIT 1) AS cotation,';
    $sqlRps .= ' (SELECT ra.date_riskassessment FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment ra';
    $sqlRps .= '   WHERE ra.fk_risk = r.rowid AND ra.status > 0 ORDER BY ra.rowid DESC LIMIT 1) AS dt,';
    $sqlRps .= ' (SELECT ra.comment FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_riskassessment ra';
    $sqlRps .= '   WHERE ra.fk_risk = r.rowid AND ra.status > 0 ORDER BY ra.rowid DESC LIMIT 1) AS comment';
    $sqlRps .= ' FROM ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk r';
    $sqlRps .= ' WHERE r.category = ' . (int) Risk::PSYCHOSOCIAL_CATEGORY_POSITION;
    // Les risques archives, ceux d'une unite deja consolidee notamment, n'en font plus partie
    $sqlRps .= ' AND r.status > 0 AND r.status <> ' . Risk::STATUS_ARCHIVED . ' AND r.entity IN (' . getEntity('digiriskelement') . ')';

    $resRps = $db->query($sqlRps);
    if ($resRps) {
        while ($o = $db->fetch_object($resRps)) {
            $rpsExistingTotal++;
            $rpsExistingRefs[$o->fk_element][] = $o->ref;
            $rpsExistingDate[$o->fk_element]   = max($rpsExistingDate[$o->fk_element] ?? '', (string) $o->dt);

            // Rattrapage des risques crees avant que sub_category soit renseignee : le facteur se lit
            // sur la description, par les libelles traduits des facteurs (#5884)
            $subCategory = ($o->sub_category !== null && $o->sub_category !== '')
                ? (int) $o->sub_category
                : Risk::guessPsychosocialFactor((string) $o->description);

            // Le contexte de prevention et l'impact (6, 7) partent aux archives avec les facteurs, comme le fait
            // Risk::consolidatePsychosocialRisks()
            if ($subCategory !== null && $subCategory >= 0 && $subCategory <= 7) {
                $rpsLegacyByElement[$o->fk_element][] = [
                    'ref'    => $o->ref,
                    'factor' => $subCategory,
                    // Le contexte et l'impact n'entrent pas dans la cotation de l'unite
                    'level'  => $subCategory <= 5 ? rps_scope_level((int) $o->cotation) : 0,
                    'date'   => (string) $o->dt,
                    'texts'  => [(string) $o->description, (string) $o->comment],
                ];
                if ($subCategory <= 5) {
                    $rpsLegacyFactors[$o->fk_element] = ($rpsLegacyFactors[$o->fk_element] ?? 0) + 1;
                }
            }

            // Un risque sans facteur (-1) n'est pas un facteur de l'ancienne methode, ni le contexte et l'impact (6, 7)
            if ($subCategory === null || $subCategory < 0 || $subCategory > 5) {
                continue;
            }

            // Plusieurs risques peuvent porter le meme facteur : leurs niveaux sont gardes, le facteur
            // prend leur moyenne ou le plus eleve selon la configuration, comme dans le document unique.
            $rpsExistingByElement[$o->fk_element][$subCategory][] = rps_scope_level((int) $o->cotation);
        }
    }
}

/* --------------------------------------------------------------------------
 * Evaluations consolidees : la derniere grille saisie par unite de travail
 * ----------------------------------------------------------------------- */

if (!isset($rpsAssessmentByElement)) {
    // Un facteur prend la moyenne de ses criteres, ou le plus eleve selon la configuration
    $rpsAssessmentByElement = RpsAnswer::fetchLatestByElement($db);
}

/* --------------------------------------------------------------------------
 * Actions de prevention rattachees au risque psychosocial de chaque unite
 * ----------------------------------------------------------------------- */

if (!isset($rpsTasksByElement)) {
    $rpsTasksByElement = [];

    // Une action creee pour un facteur porte son nom en tete de libelle ("Autonomie : ...") :
    // c'est ce qui la rattache au facteur, sans colonne dediee sur la tache
    $rpsFactorPrefixes = [];
    foreach ($rpsSubCategories as $rpsPosition => $rpsSub) {
        $rpsFactorPrefixes[$rpsPosition] = $langs->transnoentities($rpsSub['label']) . ' : ';
    }

    // Les actions du risque psychosocial (fk_risk), puis celles qui lui sont liees sans lui appartenir, une
    // action commune a plusieurs unites par exemple (llx_element_element, #5878) : celles-ci se delient
    $rpsTaskSources = [
        'own'    => ' FROM ' . MAIN_DB_PREFIX . 'projet_task_extrafields te'
            . ' INNER JOIN ' . MAIN_DB_PREFIX . 'digiriskdolibarr_risk r ON r.rowid = te.fk_risk'
            . ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task t ON t.rowid = te.fk_object',
        'linked' => ' FROM ' . MAIN_DB_PREFIX . 'element_element ee'
            . ' INNER JOIN ' . MAIN_DB_PREFIX . "digiriskdolibarr_risk r ON r.rowid = ee.fk_target AND ee.targettype = 'digiriskdolibarr_risk'"
            . " AND ee.sourcetype = '" . $db->escape(Risk::LINKED_TASK_SOURCETYPE) . "'"
            . ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task t ON t.rowid = ee.fk_source',
    ];

    foreach ($rpsTaskSources as $rpsTaskSource => $rpsTaskFrom) {
        // Le responsable d'une tache est son contact interne "TASKEXECUTIVE" : c'est la
        // convention Dolibarr, celle qu'affiche la fiche de la tache.
        $sqlTasks  = 'SELECT r.fk_element, t.rowid, t.ref, t.label, t.fk_statut, t.progress, t.datee,';
        $sqlTasks .= ' u.rowid AS fk_user, u.lastname, u.firstname';
        $sqlTasks .= $rpsTaskFrom;
        $sqlTasks .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'element_contact ec ON ec.element_id = t.rowid';
        $sqlTasks .= '   AND ec.fk_c_type_contact = (SELECT rowid FROM ' . MAIN_DB_PREFIX . 'c_type_contact';
        $sqlTasks .= "      WHERE element = 'project_task' AND source = 'internal' AND code = 'TASKEXECUTIVE' LIMIT 1)";
        $sqlTasks .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'user u ON u.rowid = ec.fk_socpeople';
        $sqlTasks .= ' WHERE r.category = ' . (int) Risk::PSYCHOSOCIAL_CATEGORY_POSITION;
        $sqlTasks .= ' AND r.status > 0 AND r.entity IN (' . getEntity('digiriskelement') . ')';
        $sqlTasks .= ' ORDER BY t.rowid ASC';

        $resTasks = $db->query($sqlTasks);
        if (!$resTasks) {
            continue;
        }

        while ($o = $db->fetch_object($resTasks)) {
            $rpsTaskFactor = null;
            $rpsTaskText   = (string) $o->label;
            foreach ($rpsFactorPrefixes as $rpsPosition => $rpsPrefix) {
                if (mb_stripos($rpsTaskText, $rpsPrefix) === 0) {
                    $rpsTaskFactor = $rpsPosition;
                    $rpsTaskText   = mb_substr($rpsTaskText, mb_strlen($rpsPrefix));
                    break;
                }
            }

            $rpsTasksByElement[(int) $o->fk_element][] = [
                'id'       => (int) $o->rowid,
                'ref'      => (string) $o->ref,
                'label'    => (string) $o->label,
                // Facteur vise et libelle sans son prefixe, quand l'action a ete creee pour un facteur
                'factor'   => $rpsTaskFactor,
                'text'     => $rpsTaskText,
                'progress' => (int) $o->progress,
                'done'     => ((int) $o->progress >= 100 || (int) $o->fk_statut == 3),
                'due'      => $o->datee,
                'owner'    => $o->fk_user ? trim($o->firstname . ' ' . $o->lastname) : '',
                'owner_id' => (int) $o->fk_user,
                // Liee au risque sans lui appartenir : elle se delie, elle ne se supprime pas d'ici
                'linked'   => $rpsTaskSource == 'linked',
            ];
        }
    }
}

/* --------------------------------------------------------------------------
 * Utilisateurs proposables comme responsable d'une action
 * ----------------------------------------------------------------------- */

if (!isset($rpsUsers)) {
    $rpsUsers = [];

    $sqlUsers  = 'SELECT rowid, lastname, firstname FROM ' . MAIN_DB_PREFIX . 'user';
    $sqlUsers .= ' WHERE statut = 1 AND entity IN (0, ' . (int) $conf->entity . ')';
    $sqlUsers .= ' ORDER BY lastname ASC, firstname ASC';

    $resUsers = $db->query($sqlUsers);
    if ($resUsers) {
        while ($o = $db->fetch_object($resUsers)) {
            $rpsUsers[(int) $o->rowid] = trim($o->firstname . ' ' . $o->lastname);
        }
    }
}

/* --------------------------------------------------------------------------
 * Qualification du perimetre : une ligne par unite de travail dans rpsscope.
 * -1 = a qualifier (defaut), 0 = non concernee (motif obligatoire), 1 = concernee.
 * ----------------------------------------------------------------------- */

if (!isset($rpsScopeRows)) {
    $rpsScopeRows = RpsScope::getStatesByElement($db);
}

/* --------------------------------------------------------------------------
 * Perimetre : toutes les unites de travail de l'entite, et les groupements quand
 * la configuration les fait evaluer (#6146).
 * La qualification, prise au niveau 0 ou sur la liste des risques de l'unite,
 * commande ensuite l'affichage du risque psychosocial sur chaque unite.
 * ----------------------------------------------------------------------- */

$rpsGroupmentAssessment = Risk::isPsychosocialGroupmentAssessment();

$rpsLines          = [];
// Groupements evalues a part : leurs lignes ne rejoignent pas $rpsLines, que ses lecteurs (niveau 0, synthese,
// document unique) comptent comme des unites de travail
$rpsGroupmentLines = [];
$rpsStateByUnit    = [];
if (is_array($activeDigiriskElementList)) {
    foreach ($activeDigiriskElementList as $elementId => $element) {
        $rpsIsGroupment = $element->element_type == 'groupment';
        if ($element->element_type != 'workunit' && !($rpsIsGroupment && $rpsGroupmentAssessment)) {
            continue;
        }

        $scope = $rpsScopeRows[$elementId] ?? ['state' => RpsScope::STATE_TO_QUALIFY, 'reason' => '', 'date' => null];
        $line  = [
            'id'      => $elementId,
            'ref'     => $element->ref,
            'label'   => $element->label,
            'parent'  => (int) $element->fk_parent,
            'state'   => $scope['state'],
            'reason'  => $scope['reason'],
            // Date de la derniere qualification, attendue par le DU pour une unite non concernee
            'scopeDate' => $scope['date'],
            'date'    => '',
            'levels'  => [],
            'orphans' => $rpsExistingRefs[$elementId] ?? [],
            // Anciens risques a consolider, et combien portent un facteur d'exposition (#5883)
            'legacy'        => $rpsLegacyByElement[$elementId] ?? [],
            'legacyFactors' => $rpsLegacyFactors[$elementId] ?? 0,
            'tasks'   => $rpsTasksByElement[$elementId] ?? [],
            // Une action se rattache au risque de l'evaluation consolidee : sans elle, rien a quoi la lier
            'assessed' => !empty($rpsAssessmentByElement[$elementId]),
        ];

        if (!empty($rpsAssessmentByElement[$elementId])) {
            // Grille consolidee : une evaluation, un niveau par facteur
            $line['levels'] = $rpsAssessmentByElement[$elementId]['factors'];
            $line['date']   = $rpsAssessmentByElement[$elementId]['date'];
            if ($line['state'] !== 0) {
                $line['state'] = 1;
            }
        } elseif ($line['state'] !== 0 && !empty($rpsExistingRefs[$elementId])) {
            // Ancienne methode : un risque par facteur, repris en lecture le temps de la migration.
            // Une unite declaree non concernee le reste, ses risques sont signales comme a archiver.
            $line['state'] = 1;
            $line['date']  = $rpsExistingDate[$elementId];
            foreach (($rpsExistingByElement[$elementId] ?? []) as $position => $rpsExistingLevels) {
                $line['levels'][$position] = Risk::getPsychosocialRatingLevel($rpsExistingLevels);
            }
        }

        $line['done'] = $line['state'] === 1 && count($line['levels']) > 0;
        if ($line['done']) {
            // La cotation suit le chiffre affiche, et le palier lui correspond : la moyenne des
            // facteurs, ou le facteur le plus eleve si la configuration le demande. 'average' garde
            // son nom pour les lecteurs de la ligne (vue d'ensemble, document unique).
            $line['average'] = Risk::getPsychosocialRatingValue($line['levels']);
            $line['band']    = rps_scope_band($line['average']);
            $line['worst']   = max($line['levels']);

            // Un facteur cote Eleve ou Extreme appelle une action de prevention
            $line['toTreat'] = [];
            foreach ($line['levels'] as $rpsFactorPosition => $rpsFactorLevel) {
                if ($rpsFactorLevel >= 3) {
                    $line['toTreat'][] = $rpsFactorPosition;
                }
            }

            // Facteurs a traiter sans aucune action. Une action sans facteur reconnu peut en couvrir
            // n'importe lequel : l'unite n'est alors pas signalee, faute de pouvoir le dire
            $line['untreated'] = [];
            $rpsTaskFactors    = array_column($line['tasks'], 'factor');
            if (!in_array(null, $rpsTaskFactors, true)) {
                $line['untreated'] = array_values(array_diff($line['toTreat'], $rpsTaskFactors));
            }
        }

        if ($rpsIsGroupment) {
            $rpsGroupmentLines[(int) $elementId] = $line;
        } else {
            $rpsLines[] = $line;
        }
    }
}

// Un groupement evalue couvre les elements en dessous de lui qui n'ont pas d'evaluation propre, comme ils heritent
// de ses autres risques : ils prennent ses facteurs, sa cotation et sa date, et comptent comme evalues. Une unite
// evaluee elle-meme garde son evaluation, une unite declaree non concernee reste hors perimetre (#6146)
if ($rpsGroupmentAssessment && !empty($rpsGroupmentLines)) {
    $rpsParents = [];
    foreach ($activeDigiriskElementList as $elementId => $element) {
        $rpsParents[(int) $elementId] = (int) $element->fk_parent;
    }

    // Les groupements evalues eux-memes : un groupement couvert par un autre ne couvre rien a son tour
    $rpsAssessedGroupments = [];
    foreach ($rpsGroupmentLines as $groupmentId => $groupmentLine) {
        if ($groupmentLine['done']) {
            $rpsAssessedGroupments[$groupmentId] = true;
        }
    }

    $rpsCoverLine = function (array $line) use ($rpsParents, $rpsAssessedGroupments, $rpsGroupmentLines): array {
        if ($line['done'] || $line['state'] === 0) {
            return $line;
        }

        $groupmentId = Risk::getPsychosocialCoveringGroupment((int) $line['id'], $rpsParents, $rpsAssessedGroupments);
        if ($groupmentId <= 0) {
            return $line;
        }

        $groupmentLine = $rpsGroupmentLines[$groupmentId];
        foreach (['levels', 'date', 'average', 'band', 'worst', 'toTreat'] as $key) {
            $line[$key] = $groupmentLine[$key];
        }
        $line['state'] = 1;
        $line['done']  = true;
        // Les actions de prevention restent celles du groupement : elles se suivent sur lui, pas sur chaque unite
        $line['untreated'] = [];
        $line['coveredBy'] = ['id' => $groupmentId, 'ref' => $groupmentLine['ref'], 'label' => $groupmentLine['label']];

        return $line;
    };

    foreach ($rpsLines as $index => $line) {
        $rpsLines[$index] = $rpsCoverLine($line);
    }
    foreach ($rpsGroupmentLines as $groupmentId => $groupmentLine) {
        $rpsGroupmentLines[$groupmentId] = $rpsCoverLine($groupmentLine);
    }
}

foreach (array_merge($rpsLines, array_values($rpsGroupmentLines)) as $line) {
    $rpsStateByUnit[(int) $line['id']] = $line['state'];
}

usort($rpsLines, function ($a, $b) {
    return strnatcmp($a['ref'], $b['ref']);
});


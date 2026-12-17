<?php
$allRisks             = $allRisks ?? 0;
// Archive tab of an element: same list, restricted to the archived risks, without the creation
// buttons and with Unarchive as the only mass action
$archivedRiskList     = $archivedRiskList ?? 0;
// Review the last assessment of the risk is due for (Risk::REVIEW_*), empty for none
$searchReview         = $searchReview ?? '';
$selectedfields_label = 'risklist_selectedfields';
// Selection of new fields
require __DIR__ . '/../../../../class/actions_changeselectedfields.php';

// risk-list-simplified: same look as the simplified risk list of DigiBoard, see theme/_risk-list.scss
print '<div class="fichecenter risklist risk-list-simplified wpeo-wrap">';
print '<form method="POST" id="searchFormListRisks" enctype="multipart/form-data" action="' . $_SERVER["PHP_SELF"] . ($object->element == 'digiriskelement' ? '?id=' . $object->id : '?mainmenu=digiriskdolibarr') . '">' . "\n";
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="formfilteraction" id="formfilteraction" value="list">';
print '<input type="hidden" name="action" value="list">';
print '<input type="hidden" name="id" value="' . $id . '">';
print '<input type="hidden" name="sortfield" value="' . $sortfield . '">';
print '<input type="hidden" name="sortorder" value="' . $sortorder . '">';
//print '<input type="hidden" name="page" value="'.$page.'">';
print '<input type="hidden" name="contextpage" value="' . $contextpage . '">';

// NOTICES FOR ACTIONS
?>
    <!--	RISK ASSESSMENT-->
    <div class="messageSuccessEvaluationCreate notice hidden">
        <div class="wpeo-notice notice-success riskassessment-create-success-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('RiskAssessmentWellCreated') ?></div>
                <a href="">
                    <div class="notice-subtitle"><?php echo $langs->trans('TheRiskAssessment') . ' ' . $refEvaluationMod->getLastValue($evaluation) . ' ' . $langs->trans('HasBeenCreatedF') ?></div>
                </a>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageErrorEvaluationCreate notice hidden">
        <div class="wpeo-notice notice-warning riskassessment-create-error-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('RiskAssessmentNotCreated') ?></div>
                <a href="">
                    <div class="notice-subtitle"><?php echo $langs->trans('TheRiskAssessment') . ' ' . $refEvaluationMod->getLastValue($evaluation) . ' ' . $langs->trans('HasNotBeenCreatedF') ?></div>
                </a>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageSuccessEvaluationEdit notice hidden">
        <input type="hidden" class="valueForEditEvaluation1" value="<?php echo $langs->trans('TheRiskAssessment') . ' ' ?>">
        <input type="hidden" class="valueForEditEvaluation2" value="<?php echo ' ' . $langs->trans('HasBeenEditedF') ?>">
        <div class="wpeo-notice notice-success riskassessment-edit-success-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('RiskAssessmentWellEdited') ?></div>
                <div class="notice-subtitle">
                    <a href="">
                        <span class="text"></span>
                    </a>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageErrorEvaluationEdit notice hidden">
        <input type="hidden" class="valueForEditEvaluation1" value="<?php echo $langs->trans('TheRiskAssessment') . ' ' ?>">
        <input type="hidden" class="valueForEditEvaluation2" value="<?php echo ' ' . $langs->trans('HasNotBeenEditedF') ?>">
        <div class="wpeo-notice notice-warning riskassessment-edit-error-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('RiskAssessmentNotEdited') ?></div>
                <div class="notice-subtitle">
                    <a href="">
                        <span class="text"></span>
                    </a>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageSuccessEvaluationDelete notice hidden">
        <input type="hidden" class="valueForDeleteEvaluation1" value="<?php echo $langs->trans('TheRiskAssessment') . ' ' ?>">
        <input type="hidden" class="valueForDeleteEvaluation2" value="<?php echo ' ' . $langs->trans('HasBeenDeletedF') ?>">
        <div class="wpeo-notice notice-success riskassessment-delete-success-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('RiskAssessmentWellDeleted') ?></div>
                <div class="notice-subtitle">
                    <a href="">
                        <span class="text"></span>
                    </a>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageErrorEvaluationDelete notice hidden">
        <input type="hidden" class="valueForDeleteEvaluation1" value="<?php echo $langs->trans('TheRiskAssessment') . ' ' ?>">
        <input type="hidden" class="valueForDeleteEvaluation2" value="<?php echo ' ' . $langs->trans('HasNotBeenDeletedF') ?>">
        <div class="wpeo-notice notice-warning riskassessment-delete-error-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('RiskAssessmentNotDeleted') ?></div>
                <div class="notice-subtitle">
                    <a href="">
                        <span class="text"></span>
                    </a>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>

    <!--	RISK -->
    <div class="messageSuccessRiskCreate notice hidden">
        <div class="wpeo-notice notice-success risk-create-success-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('RiskWellCreated') ?></div>
                <div class="notice-subtitle">
                    <a href="#<?php echo $refRiskMod->getLastValue($risk) ?>">
                        <?php echo $langs->trans('TheRisk') . ' <strong><u> ' . $refRiskMod->getLastValue($risk) . ' </u></strong> ' . $langs->trans('HasBeenCreatedM') ?>
                    </a>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageErrorRiskCreate notice hidden">
        <div class="wpeo-notice notice-warning risk-create-error-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('RiskNotCreated') ?></div>
                <div class="notice-subtitle"><?php echo $langs->trans('TheRisk') . $langs->trans('HasNotBeenCreatedM') ?></div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageSuccessRiskEdit notice hidden">
        <div class="wpeo-notice notice-success risk-edit-success-notice">
            <input type="hidden" class="valueForEditRisk1" value="<?php echo $langs->trans('TheRisk') . ' ' ?>">
            <input type="hidden" class="valueForEditRisk2" value="<?php echo ' ' . $langs->trans('HasBeenEditedM') ?>">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('RiskWellEdited') ?></div>
                <div class="notice-subtitle">
                    <a href="">
                        <span class="text"></span>
                    </a>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageErrorRiskEdit notice hidden">
        <div class="wpeo-notice notice-warning risk-edit-error-notice">
            <input type="hidden" class="valueForEditRisk1" value="<?php echo $langs->trans('TheRisk') . ' ' ?>">
            <input type="hidden" class="valueForEditRisk2" value="<?php echo ' ' . $langs->trans('HasNotBeenEditedM') ?>">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('RiskNotEdited') ?></div>
                <div class="notice-subtitle">
                    <a href="">
                        <span class="text"></span>
                    </a>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>

    <!--	RISKASSESSMENT TASKS -->
    <div class="messageSuccessTaskCreate notice hidden">
        <div class="wpeo-notice notice-success task-create-success-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('TaskWellCreated') ?></div>
                <div class="notice-subtitle">
                    <?php echo $langs->trans('TheTask') . ' ' . $langs->trans('HasBeenCreatedF') ?>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageErrorTaskCreate notice hidden">
        <input type="hidden" class="valueForCreateTask1" value="<?php echo $langs->trans('TheTask') . ' ' ?>">
        <input type="hidden" class="valueForCreateTask2" value="<?php echo ' ' . $langs->trans('HasNotBeenCreatedF') ?>">
        <div class="wpeo-notice notice-warning task-create-error-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('TaskNotCreated') ?></div>
                <div class="notice-subtitle">
                    <a href="">
                        <span class="text"></span>
                    </a>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageSuccessTaskEdit notice hidden">
        <input type="hidden" class="valueForEditTask1" value="<?php echo $langs->trans('TheTask') . ' ' ?>">
        <input type="hidden" class="valueForEditTask2" value="<?php echo ' ' . $langs->trans('HasBeenEditedF') ?>">
        <div class="wpeo-notice notice-success riskassessment-task-edit-success-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('TaskWellEdited') ?></div>
                <div class="notice-subtitle">
                    <a href="">
                        <span class="text"></span>
                    </a>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageErrorTaskEdit notice hidden">
        <input type="hidden" class="valueForEditTask1" value="<?php echo $langs->trans('TheTask') . ' ' ?>">
        <input type="hidden" class="valueForEditTask2" value="<?php echo ' ' . $langs->trans('HasNotBeenEditedF') ?>">
        <div class="wpeo-notice notice-warning riskassessment-task-edit-error-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('TaskNotEdited') ?></div>
                <div class="notice-subtitle">
                    <a href="">
                        <span class="text"></span>
                    </a>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <!-- A task of the risk just done: its row offers to assess the risk again (#5644), see task.js. Not once the
         setting asks for no more offers (#6110): task.js finds no template -->
    <?php if (!getDolGlobalInt('DIGIRISKDOLIBARR_RISKASSESSMENT_NO_REASSESS_PROPOSAL')) : ?>
    <template id="riskReassessProposal">
        <?php
        $reassessRiskId = 0;
        $reassessReview = Risk::REVIEW_ACTION_DONE;
        require __DIR__ . '/digiriskdolibarr_riskreassessproposal_view.tpl.php';
        ?>
    </template>
    <?php endif; ?>
    <!-- Notices of the list, set by digiriskdolibarr_risk_actions.tpl.php: an assessment confirmed from its row (#6063),
         see riskAssessment.js, or a mass action (#6063, #6066), shown at once in the list form.js puts back. A message of
         setEventMessages() would never show there: form.js keeps the form of the answer only -->
    <div class="messageSuccessRiskList notice<?php echo (!empty($riskListNoticeShown) && !empty($riskListNotice)) ? '' : ' hidden'; ?>">
        <div class="wpeo-notice notice-success risklist-success-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo dol_escape_htmltag($riskListNoticeTitle ?? ''); ?></div>
                <div class="notice-subtitle"><?php echo dol_escape_htmltag($riskListNotice ?? ''); ?></div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageErrorRiskList notice<?php echo (!empty($riskListNoticeShown) && !empty($riskListError)) ? '' : ' hidden'; ?>">
        <div class="wpeo-notice notice-warning risklist-error-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo dol_escape_htmltag($riskListNoticeTitle ?? ''); ?></div>
                <div class="notice-subtitle"><?php echo dol_escape_htmltag($riskListError ?? ''); ?></div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageSuccessTaskDelete notice hidden">
        <input type="hidden" class="valueForDeleteTask1" value="<?php echo $langs->trans('TheTask') . ' ' ?>">
        <input type="hidden" class="valueForDeleteTask2" value="<?php echo ' ' . $langs->trans('HasBeenDeletedF') ?>">
        <div class="wpeo-notice notice-success riskassessment-task-delete-success-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('TaskWellDeleted') ?></div>
                <div class="notice-subtitle">
                    <a href="">
                        <span class="text"></span>
                    </a>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageErrorTaskDelete notice hidden">
        <input type="hidden" class="valueForDeleteTask1" value="<?php echo $langs->trans('TheTask') . ' ' ?>">
        <input type="hidden" class="valueForDeleteTask2" value="<?php echo ' ' . $langs->trans('HasNotBeenDeletedF') ?>">
        <div class="wpeo-notice notice-warning riskassessment-task-delete-error-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('TaskNotDeleted') ?></div>
                <div class="notice-subtitle">
                    <a href="">
                        <span class="text"></span>
                    </a>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>

    <!--	RISKASSESSMENT TASKS TIME SPENT -->
    <div class="messageSuccessTaskTimeSpentEdit notice hidden">
        <input type="hidden" class="valueForEditTaskTimeSpent1" value="<?php echo $langs->trans('TheTaskTimeSpent') . ' ' . $langs->trans('OnTheTask') . ' ' ?>">
        <input type="hidden" class="valueForEditTaskTimeSpent2" value="<?php echo ' ' . $langs->trans('HasBeenEditedM') ?>">
        <div class="wpeo-notice notice-success riskassessment-task-timespent-edit-success-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('TaskTimeSpentWellEdited') ?></div>
                <div class="notice-subtitle">
                    <span class="text"></span>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageErrorTaskTimeSpentEdit notice hidden">
        <input type="hidden" class="valueForEditTaskTimeSpent1" value="<?php echo $langs->trans('TheTaskTimeSpent') . ' ' . $langs->trans('OnTheTask') . ' ' ?>">
        <input type="hidden" class="valueForEditTaskTimeSpent2" value="<?php echo ' ' . $langs->trans('HasNotBeenEditedM') ?>">
        <div class="wpeo-notice notice-warning riskassessment-task-timespent-edit-error-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('TaskTimeSpentNotEdited') ?></div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageSuccessTaskTimeSpentDelete notice hidden">
        <input type="hidden" class="valueForDeleteTaskTimeSpent1" value="<?php echo $langs->trans('TheTaskTimeSpent') . ' ' . $langs->trans('OnTheTask') . ' ' ?>">
        <input type="hidden" class="valueForDeleteTaskTimeSpent2" value="<?php echo ' ' . $langs->trans('HasBeenDeletedM') ?>">
        <div class="wpeo-notice notice-success riskassessment-task-timespent-delete-success-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('TaskTimeSpentWellDeleted') ?></div>
                <div class="notice-subtitle">
                    <span class="text"></span>
                </div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>
    <div class="messageErrorTaskTimeSpentDelete notice hidden">
        <input type="hidden" class="valueForDeleteTaskTimeSpent1" value="<?php echo $langs->trans('TheTaskTimeSpent') . ' ' . $langs->trans('OnTheTask') . ' ' ?>">
        <input type="hidden" class="valueForDeleteTaskTimeSpent2" value="<?php echo ' ' . $langs->trans('HasNotBeenDeletedM') ?>">
        <div class="wpeo-notice notice-warning riskassessment-task-timespent-delete-error-notice">
            <div class="notice-content">
                <div class="notice-title"><?php echo $langs->trans('TaskTimeSpentNotDeleted') ?></div>
            </div>
            <div class="notice-close"><i class="fas fa-times"></i></div>
        </div>
    </div>

<?php

$advancedCotationMethodJson  = file_get_contents(dol_buildpath('/digiriskdolibarr/js/json/default.json', 0));
$advancedCotationMethodArray = json_decode($advancedCotationMethodJson, true);
$digiriskelement             = new DigiriskElement($db);
$riskAssessment              = new RiskAssessment($db);
$digiriskTask                = new SaturneTask($db);
$extrafields                 = new Extrafields($db);
$usertmp                     = new User($db);
$project                     = new Project($db);
$DUProject                   = new Project($db);

$DUProject->fetch($riskType == 'risk' ? $conf->global->DIGIRISKDOLIBARR_DU_PROJECT : $conf->global->DIGIRISKDOLIBARR_ENVIRONMENT_PROJECT);
$extrafields->fetch_name_optionals_label($digiriskTask->table_element);

$activeDigiriskElementList = $digiriskelement->getActiveDigiriskElements();
$riskAssessmentNextValue   = $refEvaluationMod->getNextValue($evaluation);
$riskAssessmentTaskList    = $risk->getTasksWithFkRisk();
$taskNextValue             = $refTaskMod->getNextValue('', $task);
$timeSpentSortedByTasks    = $digiriskTask->fetchAllTimeSpentAllUsers('AND fk_element > 0', 'element_datehour', 'DESC', 1);
$dangerCategories          = Risk::getDangerCategories($riskType);

// Protection column: the protections of the element of each risk. Not one of the selectable fields: a user who saved
// his own selection would never see it, as Dolibarr unchecks every field missing from that selection
require_once __DIR__ . '/../../../../class/riskanalysis/risksign.class.php';
$riskSign    = new RiskSign($db);
$protections = $riskSign->getProtectionsByElement($allRisks ? [] : [(int) $id]);

// The list is paginated and both collections are only read by id, so they load their entries
// on demand instead of instantiating every user and every risk assessment of the database
$usersList                    = digirisk_get_user_list();
$riskAssessmentsOrderedByRisk = digirisk_get_risk_assessments_by_risk();
// Their row asks to assess them again, or to confirm an outdated assessment, see digiriskdolibarr_riskassessment_view.tpl.php.
// An action done asks nothing once the setting says so (#6110): the list filter and the dashboards still count them
$risksWithActionDone          = getDolGlobalInt('DIGIRISKDOLIBARR_RISKASSESSMENT_NO_REASSESS_PROPOSAL') ? [] : array_flip($risk->getRiskIdsForReview(Risk::REVIEW_ACTION_DONE));
$risksOutdated                = array_flip($risk->getRiskIdsForReview(Risk::REVIEW_OUTDATED));

$deletedElements = $digiriskelement->getMultiEntityTrashList();
if (empty($deletedElements)) {
    $deletedElements = [0];
}

// RPS : la qualification d'une unite de travail se prend sur sa ligne ci-dessous, ou pour plusieurs
// unites au niveau 0 (onglet Risques psychosociaux de la societe, view/digiriskstandard/
// digiriskstandard_psychosocial.php), et commande ensuite l'affichage du risque psychosocial de l'unite.
require __DIR__ . '/digiriskdolibarr_rps_scope_data.tpl.php';

// RPS : lignes psychosociales retirees de la liste. Elles sont ecartees par la requete elle-meme,
// pour que la pagination et le total ne comptent que les lignes affichees.
// - Un risque portant un facteur - un par critere avec la grille RPS-DU, un par facteur avec
//   "Faire le point" - est le detail d'une evaluation : il se lit dans le bloc psychosocial.
// - Le risque consolide d'une unite n'apparait que si l'unite est declaree concernee, et une seule
//   fois : les doublons nes de clics repetes ne reviennent pas encombrer la liste.
// - Les risques psychosociaux saisis avant le bloc consolide, chacun avec sa description et sa
//   cotation standard ou avancee, sont des risques comme les autres : ils restent listes.
$rpsHiddenRiskIds = [];
$sqlRpsHidden     = 'SELECT r.rowid, r.fk_element, r.sub_category,';
$sqlRpsHidden    .= ' CASE WHEN ' . Risk::getConsolidatedPsychosocialSqlCondition('r') . ' THEN 1 ELSE 0 END AS consolidated';
$sqlRpsHidden    .= ' FROM ' . MAIN_DB_PREFIX . $risk->table_element . ' as r';
$sqlRpsHidden    .= ' WHERE r.entity IN (' . getEntity($risk->element) . ')';
$sqlRpsHidden    .= ' AND r.category = ' . (int) Risk::PSYCHOSOCIAL_CATEGORY_POSITION;
$sqlRpsHidden    .= " AND r.type = '" . $db->escape($riskType) . "'";
$sqlRpsHidden    .= ' AND r.status <> ' . Risk::STATUS_DELETED;
if ($search['status'] === '' || $search['status'] == -1) {
    $sqlRpsHidden .= ' AND r.status <> ' . Risk::STATUS_ARCHIVED;
}
if (!$allRisks) {
    $sqlRpsHidden .= ' AND r.fk_element = ' . (int) $id;
}
// Le plus ancien risque consolide est celui que le bloc psychosocial reprend a chaque evaluation
$sqlRpsHidden .= ' ORDER BY r.rowid ASC';

$resqlRpsHidden = $db->query($sqlRpsHidden);
if ($resqlRpsHidden) {
    $rpsRowShownFor = [];
    while ($objRpsHidden = $db->fetch_object($resqlRpsHidden)) {
        $rpsElementId   = (int) $objRpsHidden->fk_element;
        $rpsSubCategory = ($objRpsHidden->sub_category === null || $objRpsHidden->sub_category === '') ? Risk::SUB_CATEGORY_NOT_SPECIFIED : (int) $objRpsHidden->sub_category;

        if ($rpsSubCategory < 0 && empty($objRpsHidden->consolidated)) {
            continue;
        }

        // Le tableau n'est renseigne que pour les unites de travail : un groupement n'est pas filtre
        if ($rpsSubCategory >= 0 || (isset($rpsStateByUnit[$rpsElementId]) && $rpsStateByUnit[$rpsElementId] !== 1) || !empty($rpsRowShownFor[$rpsElementId])) {
            $rpsHiddenRiskIds[] = (int) $objRpsHidden->rowid;
            continue;
        }
        $rpsRowShownFor[$rpsElementId] = 1;
    }
    $db->free($resqlRpsHidden);
}

// Build and execute select
// --------------------------------------------------------------------
// A sort on a field of the assessments joins the last validated assessment of each risk, see Risk::getListSortSql()
$listSortSql = $risk->getListSortSql($sortfield, $sortorder);

$sql = 'SELECT DISTINCT ';
foreach ($risk->fields as $key => $val) {
    $sql .= 'r.' . $key . ', ';
}
$sql .= $listSortSql['select'];
// Add fields from extrafields
if ( ! empty($extrafields->attributes[$risk->table_element]['label'])) {
    foreach ($extrafields->attributes[$risk->table_element]['label'] as $key => $val) $sql .= ($extrafields->attributes[$risk->table_element]['type'][$key] != 'separate' ? "ef." . $key . ' as options_' . $key . ', ' : '');
}
// Add fields from hooks
$parameters                                                                                                                                    = array();
$reshook                                                                                                                                       = $hookmanager->executeHooks('printFieldListSelect', $parameters, $risk); // Note that $action and $risk may have been modified by hook
$sql                                                                                                                                          .= preg_replace('/^,/', '', $hookmanager->resPrint);
$sql                                                                                                                                           = preg_replace('/,\s*$/', '', $sql);
$sql                                                                                                                                          .= " FROM " . MAIN_DB_PREFIX . $risk->table_element . " as r";
$sql                                                                                                                                          .= " LEFT JOIN " . MAIN_DB_PREFIX . $digiriskelement->table_element . " as e on (r.fk_element = e.rowid)";
if (isset($extrafields->attributes[$risk->table_element]) && is_array($extrafields->attributes[$risk->table_element]['label']) && count($extrafields->attributes[$risk->table_element]['label'])) $sql .= " LEFT JOIN " . MAIN_DB_PREFIX . $risk->table_element . "_extrafields as ef on (r.rowid = ef.fk_object)";
$sql .= $listSortSql['join'];
if (!empty($conf->categorie->enabled) && getDolGlobalInt('DIGIRISKDOLIBARR_CATEGORY_ON_RISK') > 0)                                  $sql .= Categorie::getFilterJoinQuery('risk', "r.rowid");
if ($risk->ismultientitymanaged == 1) $sql                                                                                                    .= " WHERE r.entity IN (" . getEntity($risk->element) . ")";
else $sql                                                                                                                                     .= " WHERE 1 = 1";

if ( ! $allRisks) {
    $sql .= " AND fk_element = " . $id;
} else {
    if (is_array($activeDigiriskElementList) && !empty($activeDigiriskElementList)) {
        $digiriskElementSqlFilter = '(';
        foreach (array_keys($activeDigiriskElementList) as $elementId) {
            $digiriskElementSqlFilter .= $elementId . ', ';
        }
        if (preg_match('/, /', $digiriskElementSqlFilter)) {
            $digiriskElementSqlFilter = rtrim($digiriskElementSqlFilter, ', ');
        }
        $digiriskElementSqlFilter .= ')';
        $sql .= " AND r.fk_element IN " . $digiriskElementSqlFilter;
    }
    $sql .= " AND fk_element IN " . $digiriskElementSqlFilter;
    $sql .= " AND fk_element > 0 ";
    $sql .= " AND e.entity IN (" . $conf->entity . ") ";
}
$sql .= ' AND r.type = "' . $riskType . '"';
// Deleting a risk is a soft delete (SaturneObject::delete()): the row stays with STATUS_DELETED
$sql .= ' AND r.status <> ' . Risk::STATUS_DELETED;
// Archived risks live in the archive tab of the element, they are out of the active list
// unless the status filter explicitly asks for them
if ($search['status'] === '' || $search['status'] == -1) {
    $sql .= ' AND r.status <> ' . Risk::STATUS_ARCHIVED;
}
if (!empty($rpsHiddenRiskIds)) {
    $sql .= ' AND r.rowid NOT IN (' . implode(',', $rpsHiddenRiskIds) . ')';
}

foreach ($search as $key => $val) {
    if ($key == 'status' && $search[$key] == -1) continue;
    $mode_search = (($risk->isInt($risk->fields[$key]) || $risk->isFloat($risk->fields[$key])) ? 1 : 0);
    if (strpos($risk->fields[$key]['type'], 'integer:') === 0) {
        if ($search[$key] == '-1') $search[$key] = '';
        $mode_search                             = 2;
    }
    if ($key == 'category') {
        $mode_search = 1;
    }
    if($search[$key] == '-1') {
        $search[$key] = '';
    }
    if ($search[$key] != '') {
        if ($key == 'ref') {
            $sql .= " AND (r.ref = '" . $db->escape($search[$key]) . "')";
        } else {
            $sql .= natural_search('r.'.$key, $search[$key], (($key == 'status') ? 2 : $mode_search));
        }
    }
}
if ($search_all) $sql .= $risk->getSearchAllSqlFilter($fieldstosearchall, $search_all);
if (!empty($conf->categorie->enabled) && getDolGlobalInt('DIGIRISKDOLIBARR_CATEGORY_ON_RISK') > 0) {
    $sql .= Categorie::getFilterSelectQuery('risk', 'r.rowid', $search_category_array);
}
$sql .= $risk->getCotationSqlFilter($searchCotation);
$sql .= $risk->getReviewSqlFilter($searchReview);
// Add where from extra fields
include DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_list_search_sql.tpl.php';
// Add where from hooks
$parameters = array();
$reshook    = $hookmanager->executeHooks('printFieldListWhere', $parameters, $risk); // Note that $action and $risk may have been modified by hook
$sql       .= $hookmanager->resPrint;

$sql .= $listSortSql['order'];

// Count total nb of records
$nbtotalofrecords = '';
if (empty($conf->global->MAIN_DISABLE_FULL_SCANLIST)) {
    $resql = $db->query($sql);

    $nbtotalofrecords = $db->num_rows($resql);

    if (($page * $limit) > $nbtotalofrecords) {	// if total of record found is smaller than page * limit, goto and load page 0
        $page   = 0;
        $offset = 0;
    }
}

// if total of record found is smaller than limit, no need to do paging and to restart another select with limits set.
if (is_numeric($nbtotalofrecords) && ($limit > $nbtotalofrecords || empty($limit))) {
    $num = $nbtotalofrecords;
} else {
    if ($limit) $sql .= $db->plimit($limit + 1, $offset);

    $resql = $db->query($sql);
    if ( ! $resql) {
        dol_print_error($db);
        exit;
    }

    $num = $db->num_rows($resql);
}

// Direct jump if only one record found, out of reach once the page header has been printed : the redirect
// would only raise a "headers already sent" warning and leave the list truncated
if ($num == 1 && !headers_sent() && ! empty($conf->global->MAIN_SEARCH_DIRECT_OPEN_IF_ONLY_ONE) && $search_all && ! $page) {
    $obj = $db->fetch_object($resql);
    $id  = $obj->rowid;
    header("Location: " . dol_buildpath('/digiriskdolibarr/view/digiriskelement/digiriskelement_risk.php', 1) . '?id=' . $id);
    exit;
}

$arrayofselected = is_array($toselect) ? $toselect : array();

$param                                                                      = '';
if ( ! empty($contextpage) && $contextpage != $_SERVER["PHP_SELF"]) $param .= '&contextpage=' . urlencode($contextpage);
$param                                                                     .= '&id=' . $id;
// The page falls back on professional risks without it: sorting or paging an environmental list would switch lists
$param                                                                     .= '&risk_type=' . urlencode($riskType);
if ($limit > 0 && $limit != $conf->liste_limit) $param                     .= '&limit=' . urlencode($limit);
foreach ($search as $key => $val) {
    if (is_array($search[$key]) && count($search[$key])) foreach ($search[$key] as $skey) $param .= '&search_' . $key . '[]=' . urlencode($skey);
    else $param                                                                                  .= '&search_' . $key . '=' . urlencode($search[$key]);
}
if ($searchCotation > 0 || $searchCotation == Risk::COTATION_NOT_ASSESSED) $param .= '&search_cotation=' . urlencode($searchCotation);
if ($risk->getReviewSqlFilter($searchReview) !== '') {
    $param .= '&search_review=' . urlencode($searchReview);
}
foreach ($search_category_array ?? [] as $searchCategory) {
    $param .= '&search_category_digiriskrisk_list[]=' . ((int) $searchCategory);
}
// Add $param from extra fields
include DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_list_search_param.tpl.php';

// List of mass actions available
$arrayofmassactions = [];
if ($archivedRiskList) {
    if ($permissiontoadd) {
        $arrayofmassactions['unarchive'] = '<span class="fa fa-box-open paddingrightonly"></span>' . $langs->trans('Unarchive');
    }
} else {
    if ($permissiontoadd) {
        $arrayofmassactions['archive'] = '<span class="fa fa-archive paddingrightonly"></span>' . $langs->trans('Archive');
        // Confirm the last assessment of each risk still holds (#6063)
        $arrayofmassactions['stillrelevant'] = '<span class="fa fa-history paddingrightonly"></span>' . $langs->trans('RiskStillRelevantMassAction');
    }
    if ($permissiontodelete) {
        $arrayofmassactions['predelete'] = '<span class="fa fa-trash paddingrightonly"></span>' . $langs->trans("Delete");
    }
}

$massactionbutton = $form->selectMassAction('', $arrayofmassactions);

?>
<?php if (!$allRisks && !$archivedRiskList) : ?>
    <!-- BUTTON MODAL RISK ADD -->
    <?php if ($permissiontoadd) {
        $newcardbutton = '<div class="risk-add wpeo-button button-square-40 button-blue wpeo-tooltip-event modal-open"  aria-label="' . $langs->trans('AddRisk') . '"  value="' . $object->id . '">';
        $newcardbutton .= '<i class="fas fa-exclamation-triangle button-icon"></i><i class="fas fa-plus-circle button-add animated"></i>';
        $newcardbutton .= '	<input type="hidden" class="modal-options" data-modal-to-open="risk_add'. $object->id .'" data-from-id="'. $object->id .'" data-from-type="digiriskelement" data-from-subtype="photo" data-from-subdir="photos"/>';
        $newcardbutton .= '</div>';

        // Bouton pour les risques psychosociaux
        if (!getDolGlobalInt('DIGIRISKDOLIBARR_RPS_SCOPE_BLOCK', 1) && getDolGlobalInt('DIGIRISKDOLIBARR_PSYCHOSOCIAL_RISK_METHOD', 1)) {
            $newcardbutton .= '<div class="psychosocial-risk-add wpeo-button button-square-40 button-blue wpeo-tooltip-event modal-open" style="margin-left: 10px;" aria-label="' . $langs->trans('AddPsychosocialRisk') . '" value="' . $object->id . '">';
            $newcardbutton .= '<i class="fas fa-brain button-icon"></i><i class="fas fa-plus-circle button-add animated"></i>';
            $newcardbutton .= '	<input type="hidden" class="modal-options" data-modal-to-open="psychosocial_risk_add" data-from-id="'. $object->id .'" data-from-type="digiriskelement" data-from-subtype="photo" data-from-subdir="photos"/>';
            $newcardbutton .= '</div>';
        }

        // Bouton de la grille RPS-DU de l'INRS, la seconde méthode d'évaluation des risques
        // psychosociaux : elle n'a pas de sens sur l'onglet des risques environnementaux
        if (!getDolGlobalInt('DIGIRISKDOLIBARR_RPS_SCOPE_BLOCK', 1) && $riskType == 'risk' && getDolGlobalInt('DIGIRISKDOLIBARR_PSYCHOSOCIAL_RISK_GRID_METHOD', 1)) {
            $newcardbutton .= '<div class="psychosocial-risk-grid-add wpeo-button button-square-40 button-blue wpeo-tooltip-event modal-open" aria-label="' . $langs->trans('AddPsychosocialRiskGrid') . '" value="' . $object->id . '">';
            $newcardbutton .= '<i class="fas fa-clipboard-list button-icon"></i><i class="fas fa-plus-circle button-add animated"></i>';
            $newcardbutton .= '	<input type="hidden" class="modal-options" data-modal-to-open="psychosocial_risk_grid_add" data-from-id="'. $object->id .'"/>';
            $newcardbutton .= '</div>';
        }

        // Bouton importer des risques partagés : icône seule + texte en tooltip, à côté des boutons d'ajout (id conservé pour déclencher la popup de confirmation)
        if (!empty($conf->global->DIGIRISKDOLIBARR_SHOW_SHARED_RISKS)) {
            $newcardbutton .= '<div class="import-shared-risks wpeo-button button-square-40 button-secondary wpeo-tooltip-event" id="actionButtonImportSharedRisks" style="margin-left: 10px;" aria-label="' . digirisk_trans_risk_type('ImportShared', $riskType, 's') . '" value="' . $object->id . '">';
            $newcardbutton .= '<i class="fas fa-file-import button-icon"></i>';
            $newcardbutton .= '</div>';
        }
    } else {
        $newcardbutton = '<div class="wpeo-button button-square-40 button-grey wpeo-tooltip-event" aria-label="' . $langs->trans('PermissionDenied') . '" data-direction="left" value="' . $object->id . '"><i class="fas fa-exclamation-triangle button-icon"></i><i class="fas fa-plus-circle button-add animated"></i></div>';

        // Bouton désactivé pour les risques psychosociaux
        if (!getDolGlobalInt('DIGIRISKDOLIBARR_RPS_SCOPE_BLOCK', 1) && getDolGlobalInt('DIGIRISKDOLIBARR_PSYCHOSOCIAL_RISK_METHOD', 1)) {
            $newcardbutton .= '<div class="wpeo-button button-square-40 button-grey wpeo-tooltip-event" style="margin-left: 10px;" aria-label="' . $langs->trans('PermissionDenied') . '" data-direction="left" value="' . $object->id . '"><i class="fas fa-brain button-icon"></i><i class="fas fa-plus-circle button-add animated"></i></div>';
        }

        // Bouton désactivé pour la grille RPS-DU
        if (!getDolGlobalInt('DIGIRISKDOLIBARR_RPS_SCOPE_BLOCK', 1) && $riskType == 'risk' && getDolGlobalInt('DIGIRISKDOLIBARR_PSYCHOSOCIAL_RISK_GRID_METHOD', 1)) {
            $newcardbutton .= '<div class="psychosocial-risk-grid-add wpeo-button button-square-40 button-grey wpeo-tooltip-event" aria-label="' . $langs->trans('PermissionDenied') . '" data-direction="left" value="' . $object->id . '"><i class="fas fa-clipboard-list button-icon"></i><i class="fas fa-plus-circle button-add animated"></i></div>';
        }
    } ?>
    <!-- RISK ADD MODAL-->
    <div class="risk-add-modal" value="<?php echo $object->id ?>">
        <div class="wpeo-modal modal-risk-0 modal-risk" id="risk_add<?php echo $object->id ?>" value="new">
            <div class="modal-container wpeo-modal-event">
                <!-- Modal-Header -->
                <div class="modal-header">
                    <h2 class="modal-title"><?php print digirisk_trans_risk_type('Add', $riskType, 'Title') . ' ' . $refRiskMod->getNextValue($risk); ?></h2>
                    <div class="modal-close"><i class="fas fa-times"></i></div>
                </div>
                <!-- Modal-ADD Risk Content : chaque étape du fil d'Ariane précède sa section, la grille les met en face -->
                <div class="modal-content" id="#modalContent">
                    <!-- PHOTO -->
                    <div class="messageSuccessSavePhoto notice hidden">
                        <div class="wpeo-notice notice-success save-photo-success-notice">
                            <div class="notice-content">
                                <div class="notice-title"><?php echo $langs->trans('PhotoWellSaved') ?></div>
                            </div>
                            <div class="notice-close"><i class="fas fa-times"></i></div>
                        </div>
                    </div>
                    <div class="messageErrorSavePhoto notice hidden">
                        <div class="wpeo-notice notice-warning save-photo-error-notice">
                            <div class="notice-content">
                                <div class="notice-title"><?php echo $langs->trans('PhotoNotSaved') ?></div>
                            </div>
                            <div class="notice-close"><i class="fas fa-times"></i></div>
                        </div>
                    </div>
                    <!-- Étape du danger : il se choisit ici, la description reste dans le formulaire -->
                    <div class="risk-add-step risk-add-step-danger current" data-step="risk" data-section=".risk-content" data-panel="1" data-required="1" data-auto-advance="1">
                        <input class="input-hidden-danger" type="hidden" name="risk_category_id" value="undefined" />
                        <input class="input-risk-description-prefill" type="hidden" name="risk_description_prefill" value="<?php echo getDolGlobalInt('DIGIRISKDOLIBARR_RISK_DESCRIPTION_PREFILL'); ?>" />
                        <button type="button" class="risk-add-step-button">
                            <span class="risk-add-step-marker"><i class="fas fa-exclamation-triangle risk-add-step-icon-todo"></i><img class="risk-add-step-danger-pic" alt=""/></span>
                            <span class="risk-add-step-text">
                                <span class="risk-add-step-label"><?php echo $langs->trans('Risk'); ?><required>*</required></span>
                                <span class="risk-add-step-summary" data-hint="<?php echo dol_escape_htmltag($langs->trans('RiskAddStepDangerHint')); ?>"><?php echo $langs->trans('RiskAddStepDangerHint'); ?></span>
                            </span>
                            <i class="fas fa-chevron-right risk-add-step-chevron"></i>
                        </button>
                    </div>
                    <?php if ($conf->global->DIGIRISKDOLIBARR_RISK_DESCRIPTION) : ?>
                        <div class="risk-content">
                            <div class="risk-description">
                                <span class="title"><?php echo $langs->trans('Description'); ?></span>
                                <?php print '<textarea name="riskComment" rows="' . ROWS_2 . '">' . ('') . '</textarea>' . "\n"; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($conf->categorie->enabled) && getDolGlobalInt('DIGIRISKDOLIBARR_CATEGORY_ON_RISK') > 0) : ?>
                        <div class="risk-add-step" data-step="categories" data-section=".risk-categories">
                            <button type="button" class="risk-add-step-button">
                                <span class="risk-add-step-marker"><i class="fas fa-tags risk-add-step-icon-todo"></i><i class="fas fa-check risk-add-step-icon-done"></i></span>
                                <span class="risk-add-step-text">
                                    <span class="risk-add-step-label"><?php echo $langs->trans('Categories'); ?></span>
                                    <span class="risk-add-step-summary" data-hint="<?php echo dol_escape_htmltag($langs->trans('RiskAddStepOptional')); ?>" data-done="<?php echo dol_escape_htmltag($langs->trans('RiskAddStepCategoriesDone')); ?>"><?php echo $langs->trans('RiskAddStepOptional'); ?></span>
                                </span>
                            </button>
                        </div>
                        <div class="risk-categories"><span class="title"><?php echo $langs->trans("Categories"); ?></span>
                            <?php $categoryArborescence = $form->select_all_categories('digiriskrisk', '', 'parent', 64, 0, 1);
                            print img_picto('', 'category', 'class="pictofixedwidth"').$form->multiselectarray('categories', $categoryArborescence, GETPOST('categories', 'array'), '', 0, 'minwidth100imp widthcentpercentminusxx maxwidth400'); ?>
                            <a class="butActionNew" href="<?php echo DOL_URL_ROOT . '/categories/index.php?type=risk&backtopage=' . urlencode($_SERVER['PHP_SELF'] . '?action=create'); ?>" target="_blank">
                                <span class="fa fa-plus-circle valignmiddle paddingleft" title="<?php echo $langs->trans('AddCategories'); ?>"></span>
                            </a>
                        </div><hr>
                    <?php endif; ?>
                    <div class="risk-add-step<?php echo $conf->global->DIGIRISKDOLIBARR_TASK_MANAGEMENT ? '' : ' risk-add-step-last'; ?>" data-step="evaluation" data-section=".risk-evaluation-container" data-required="1" data-auto-advance="1">
                        <button type="button" class="risk-add-step-button">
                            <span class="risk-add-step-marker"><i class="fas fa-chart-line risk-add-step-icon-todo"></i><i class="fas fa-check risk-add-step-icon-done"></i></span>
                            <span class="risk-add-step-text">
                                <span class="risk-add-step-label"><?php echo $langs->trans('RiskAssessment'); ?><required>*</required></span>
                                <span class="risk-add-step-summary" data-hint="<?php echo dol_escape_htmltag($langs->trans('RiskAddStepAssessmentHint')); ?>"><?php echo $langs->trans('RiskAddStepAssessmentHint'); ?></span>
                            </span>
                        </button>
                    </div>
                    <div class="risk-evaluation-container standard">
                        <div class="risk-evaluation-header risk-evaluation-header-split">
                            <div class="risk-evaluation-header-left">
                                <?php if ($conf->global->DIGIRISKDOLIBARR_ADVANCED_RISKASSESSMENT_METHOD) : ?>
                                    <div class="wpeo-button evaluation-standard select-evaluation-method selected button-blue button-radius-2">
                                        <span><?php echo $langs->trans('SimpleEvaluation') ?></span>
                                    </div>
                                    <div class="wpeo-button evaluation-advanced select-evaluation-method button-grey button-radius-2">
                                        <span><?php echo $langs->trans('AdvancedEvaluation') ?></span>
                                    </div>
                                    <?php if (!getDolGlobalInt('DIGIRISKDOLIBARR_MULTIPLE_RISKASSESSMENT_METHOD')) : ?>
                                        <i class="fas fa-info-circle wpeo-tooltip-event" aria-label="<?php echo $langs->trans("HowToSetMultipleRiskAssessmentMethod") ?>"></i>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <input class="risk-evaluation-method" type="hidden" value="standard">
                                <input class="risk-evaluation-multiple-method" type="hidden" value="1">
                            </div>
                            <div class="risk-evaluation-header-right riskassessment-medias">
                                <?php // The risk does not exist yet: its creation moves these photos into its first assessment
                                print digiriskRiskAssessmentMediaBlock(digiriskRiskAssessmentWorkDir()); ?>
                            </div>
                        </div>

                        <div class="risk-evaluation-content-wrapper">
                            <div class="risk-evaluation-content">
                                <div class="cotation-container">
                                    <div class="cotation-standard">
                                        <span class="title"><i class="fas fa-chart-line"></i><?php echo ' ' . $langs->trans('RiskAssessment'); ?><required>*</required></span>
                                        <div class="cotation-listing wpeo-gridlayout grid-4 grid-gap-0">
                                            <?php
                                            $defaultCotation = array(0 => '0-47', 48 => '48-50', 51 => '51-79', 100 => '80-100');
                                            if ( ! empty($defaultCotation)) :
                                                foreach ($defaultCotation as $cotation => $shownCotation) :
                                                    $evaluation->cotation = $cotation; ?>
                                                    <div data-id="<?php echo 0; ?>"
                                                         data-evaluation-method="standard"
                                                         data-evaluation-id="<?php echo $cotation; ?>"
                                                         data-variable-id="<?php echo 152 + $cotation; ?>"
                                                         data-seuil="<?php echo  $evaluation->getEvaluationScale(); ?>"
                                                         data-scale="<?php echo  $evaluation->getEvaluationScale(); ?>"
                                                         class="risk-evaluation-cotation cotation"><?php echo $shownCotation; ?></div>
                                                <?php endforeach;
                                            endif; ?>
                                        </div>
                                    </div>
                                    <input class="risk-evaluation-seuil" type="hidden" value="undefined">
                                    <?php
                                    $evaluationMethod       = $advancedCotationMethodArray[0];
                                    $evaluationMethodSurvey = $evaluationMethod['option'][$risk->type . '_variable'];
                                    ?>
                                    <div class="wpeo-gridlayout cotation-advanced" style="display:none">
                                        <input type="hidden" class="digi-method-evaluation-id" value="<?php echo $risk->id ; ?>" />
                                        <textarea style="display: none" name="evaluation_variables" class="tmp_evaluation_variable"><?php echo '{}'; ?></textarea>
                                        <span class="title"><i class="fas fa-info-circle"></i> <?php echo $langs->trans('SelectEvaluation') ?><required>*</required></span>
                                        <div class="wpeo-table evaluation-method table-flex table-<?php echo count($evaluationMethodSurvey) + 1; ?> <?php echo $riskType; ?>">
                                            <div class="table-row table-header">
                                                <div class="table-cell">
                                                    <span></span>
                                                </div>
                                                <?php for ( $l = 0; $l < count($evaluationMethodSurvey); $l++ ) : ?>
                                                    <div class="table-cell">
                                                        <span><?php echo $l; ?></span>
                                                    </div>
                                                <?php endfor; ?>
                                            </div>
                                            <?php $l = 0; ?>
                                            <?php foreach ($evaluationMethodSurvey as $critere) :
                                                $name = strtolower($critere['name']); ?>
                                                <div class="table-row">
                                                    <div class="table-cell"><?php echo $critere['name'] ; ?></div>
                                                    <?php foreach ($critere['option']['survey']['request'] as $request) : ?>
                                                        <div class="table-cell can-select cell-0"
                                                             data-type="<?php echo $name ?>"
                                                             data-id="0"
                                                             data-evaluation-id="0"
                                                             data-variable-id="<?php echo $l ; ?>"
                                                             data-seuil="<?php echo  $request['seuil']; ?>">
                                                            <?php echo  $request['question'] ; ?>
                                                        </div>
                                                    <?php endforeach; $l++; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="risk-evaluation-calculated-cotation" style="display: none">
                                <span class="title"><i class="fas fa-chart-line"></i> <?php echo $langs->trans('CalculatedEvaluation'); ?><required>*</required></span>
                                <div data-scale="1" class="risk-evaluation-cotation cotation">
                                    <span><?php echo 0 ?></span>
                                </div>
                            </div>
                            <div class="risk-evaluation-comment">
                                <span class="title"><i class="fas fa-comment-dots"></i> <?php echo $langs->trans('Comment'); ?></span>
                                <?php print '<textarea class="evaluation-comment-textarea" name="evaluationComment' . $risk->id . '" cols="50" rows="' . ROWS_2 . '">' . ('') . '</textarea>' . "\n"; ?>
                            </div>
                        </div>
                    </div>
                    <?php if ($conf->global->DIGIRISKDOLIBARR_TASK_MANAGEMENT) : ?>
                        <div class="risk-add-step risk-add-step-last" data-step="task" data-section=".riskassessment-task" data-focus="input[name='label']">
                            <button type="button" class="risk-add-step-button">
                                <span class="risk-add-step-marker"><i class="fas fa-tasks risk-add-step-icon-todo"></i><i class="fas fa-check risk-add-step-icon-done"></i></span>
                                <span class="risk-add-step-text">
                                    <span class="risk-add-step-label"><?php echo $langs->trans('Task'); ?></span>
                                    <span class="risk-add-step-summary" data-hint="<?php echo dol_escape_htmltag($langs->trans('RiskAddStepOptional')); ?>"><?php echo $langs->trans('RiskAddStepOptional'); ?></span>
                                </span>
                            </button>
                        </div>
                        <div class="riskassessment-task">
                            <div class="riskassessment-task-header">
                                <span class="section-title"><?php echo $langs->trans('Task'); ?></span>
                                <input type="text" class="widthcentpercent" name="label" value="" placeholder="<?php echo dol_escape_htmltag($langs->trans('Label')); ?>">
                            </div>
                            <div class="riskassessment-task-fields wpeo-gridlayout grid-4">
                                <div>
                                    <div class="riskassessment-task-field has-icon">
                                        <i class="far fa-calendar-plus fa-fw riskassessment-task-field-icon"></i>
                                        <?php print '<input type="datetime-local" id="RiskassessmentTaskDateStartModalRisk" class="widthcentpercent" name="RiskassessmentTaskDateStartModalRisk" value="' . dol_print_date(dol_now('tzuser'), '%Y-%m-%dT%H:%M:%S') . '">'; ?>
                                        <?php print '<input type="hidden" id="RiskassessmentTaskDateStartModalRiskhour" name="RiskassessmentTaskDateStartModalRiskhour" value="' . dol_print_date(dol_now('tzuser'), '%H') . '">'; ?>
                                        <?php print '<input type="hidden" id="RiskassessmentTaskDateStartModalRiskmin" name="RiskassessmentTaskDateStartModalRiskmin" value="' . dol_print_date(dol_now('tzuser'), '%M') . '">'; ?>
                                    </div>
                                </div>
                                <div>
                                    <div class="riskassessment-task-field has-icon">
                                        <i class="far fa-calendar-check fa-fw riskassessment-task-field-icon"></i>
                                        <?php print '<input type="date" id="RiskassessmentTaskDateEndModalRisk" class="widthcentpercent" name="RiskassessmentTaskDateEndModalRisk">'; ?>
                                        <?php print '<input type="hidden" id="RiskassessmentTaskDateEndModalRiskhour" name="RiskassessmentTaskDateEndModalRiskhour" value="">'; ?>
                                        <?php print '<input type="hidden" id="RiskassessmentTaskDateEndModalRiskmin" name="RiskassessmentTaskDateEndModalRiskmin" value="">'; ?>
                                    </div>
                                </div>
                                <div>
                                    <div class="riskassessment-task-executive">
                                        <i class="fas fa-user-tie fa-fw riskassessment-task-field-icon"></i>
                                        <div class="riskassessment-task-executive-select">
                                            <?php print saturne_select_users('executive_id', 0, $langs->trans('Responsible'), 'executiveSelect widthcentpercent'); ?>
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <div class="riskassessment-task-field">
                                        <input type="text" class="riskassessment-task-budget widthcentpercent" name="budget" value="" placeholder="<?php echo dol_escape_htmltag($langs->trans('Budget')); ?>">
                                        <span class="riskassessment-task-budget-currency">&euro;</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                <!-- Choix du danger, ouvert depuis la première étape du fil : il recouvre le formulaire, en tuiles
                     pictogramme + nom comme le sélecteur de l'interface mobile -->
                <div class="risk-add-danger-panel">
                    <div class="risk-add-danger-panel-header">
                        <span class="section-title"><?php echo $langs->trans('RiskAddStepDangerHint'); ?></span>
                        <div class="risk-add-danger-search-field">
                            <i class="fas fa-search"></i>
                            <input type="text" class="risk-add-danger-search" placeholder="<?php echo dol_escape_htmltag($langs->trans('RiskAddDangerSearch')); ?>" autocomplete="off">
                        </div>
                    </div>
                    <div class="risk-add-danger-grid">
                        <?php foreach ((array) $dangerCategories as $dangerCategory) :
                            // The name is written on the tile: only the hardship categories have more to tell in a tooltip
                            $hasDangerTooltip = !empty($dangerCategory['reference']); ?>
                            <button type="button" class="risk-add-danger-option<?php echo $hasDangerTooltip ? ' wpeo-tooltip-event' : ''; ?>" data-id="<?php echo $dangerCategory['position'] ?>" data-name="<?php echo dol_escape_htmltag($dangerCategory['name']) ?>"<?php echo $hasDangerTooltip ? ' aria-label="' . $risk->formatDangerCategoryTooltip($dangerCategory) . '"' : ''; ?>>
                                <img src="<?php echo dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $dangerCategory['thumbnail_name'] . '.png', 1)?>" alt="" loading="lazy" width="48" height="48">
                                <span><?php echo dol_escape_htmltag($dangerCategory['name']) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="risk-add-danger-empty hidden"><?php echo $langs->trans('RiskAddDangerNoMatch'); ?></div>
                </div>
                <div class="modal-footer">
                    <?php if ($permissiontoadd) : ?>
                        <div class="risk-create wpeo-button button-primary button-disable modal-close">
                            <span><i class="fas fa-plus"></i>  <?php echo $langs->trans('AddRiskButton'); ?></span>
                        </div>
                    <?php else : ?>
                        <div class="wpeo-button button-grey wpeo-tooltip-event" aria-label="<?php echo $langs->trans('PermissionDenied') ?>">
                            <span><i class="fas fa-plus"></i>  <?php echo $langs->trans('AddRiskButton'); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
    <input type="hidden" id="dol_url_root" value="<?php echo DOL_URL_ROOT; ?>">
    <?php // Module URL for the JS of the risk modals: the module may live in another root than htdocs/custom ?>
    <input type="hidden" id="digiriskdolibarr_url_root" value="<?php echo dol_escape_htmltag(dirname(dol_buildpath('/digiriskdolibarr/digiriskdolibarrindex.php', 1))); ?>">
<?php $title = $archivedRiskList ? $langs->trans('ArchivedRisks') : digirisk_trans_risk_type('DigiriskElement', $riskType, 'sList');
print '<div class="div-title-and-table-responsive">';
print_barre_liste($title, $page, $_SERVER["PHP_SELF"], $param, $sortfield, $sortorder, $massactionbutton, $num, $nbtotalofrecords, $risk->picto, 0, $newcardbutton ?? '', '', $limit, 0, 0, 1);

// The shared risks have a list of their own under this one, easy to miss: both counts, the second one leading to it
if (!$archivedRiskList && getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_SHARED_RISKS') && is_numeric($nbtotalofrecords)) {
    $sharedRisksSqlFilter = $risk->getSharedRisksSqlFilter($riskType, $allRisks ? 0 : (int) $id, $search);
    if ($search_all) {
        $sharedRisksSqlFilter .= $risk->getSearchAllSqlFilter($fieldstosearchall, $search_all);
    }
    $nbSharedRisks = $risk->countSharedRisks($sharedRisksSqlFilter);

    print '<div class="risk-list-counts opacitymedium marginbottomonly">';
    print $langs->trans($allRisks ? 'NbRisksOfSite' : 'NbRisksOfElement', $nbtotalofrecords);
    if ($nbSharedRisks >= 0) {
        print ', <a href="#shared_risk_list">' . $langs->trans('NbSharedRisks', $nbSharedRisks) . '</a>';
    }
    print '</div>';
}

$corruptedRisks = saturne_fetch_all_object_type('Risk', '', '', 0, 0, ['customsql' => 't.category NOT BETWEEN 0 AND ' . count($dangerCategories) . ' AND t.type = "' . $riskType . '"']);

if (is_array($corruptedRisks) && !empty($corruptedRisks)) {
    print '<div class="wpeo-notice notice-warning notice-red">';
    print '<div class="notice-content">';
    print '<a href="' . dol_buildpath('/digiriskdolibarr/view/digirisktools.php', 2) . '">' . '<div class="notice-subtitle"><b>' . $langs->trans('NumberOfRisksCorrupted', count($corruptedRisks)) . ' : ' . $langs->trans('RepairRisks') . '</b></div></a>';
    print '</div>';
    print '</div>';
}

include DOL_DOCUMENT_ROOT . '/core/tpl/massactions_pre.tpl.php';

if ($search_all) {
    foreach ($fieldstosearchall as $key => $val) $fieldstosearchall[$key] = $langs->trans($val);
    print '<div class="divsearchfieldfilter">' . $langs->trans("FilterOnInto", $search_all) . join(', ', $fieldstosearchall) . '</div>';
}

$moreforfilter                       = '';
$parameters                          = array();
$reshook                             = $hookmanager->executeHooks('printFieldPreListTitle', $parameters, $risk); // Note that $action and $risk may have been modified by hook
if (empty($reshook)) $moreforfilter .= $hookmanager->resPrint;
else $moreforfilter                  = $hookmanager->resPrint;

// Filter on danger categories
$moreforfilter .= $risk->getDangerCategoryFilter(Risk::DANGER_CATEGORY_FILTERS['risklist'], $search['category'], $riskType);

// Filter on categories
if (!empty($conf->categorie->enabled) && $user->hasRight('categorie', 'lire') && getDolGlobalInt('DIGIRISKDOLIBARR_CATEGORY_ON_RISK') > 0) {
    $formcategory   = new FormCategory($db);
    $moreforfilter .= $formcategory->getFilterBox('digiriskrisk', $search_category_array);
}

if ( ! empty($moreforfilter)) {
    print '<div class="liste_titre liste_titre_bydiv centpercent">';
    print $moreforfilter;
    print '</div>';
}

$varpage  = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;

$selectedfields  = $form->multiSelectArrayWithCheckbox('risklist_selectedfields', $arrayfields, $varpage); // This also change content of $arrayfields
$selectedfields .= (count($arrayofmassactions) ? $form->showCheckAddButtons('checkforselect', 1) : '');

// RPS : $rpsLines et $rpsStateByUnit viennent de digiriskdolibarr_rps_scope_data.tpl.php, inclus avant la requete
if (isset($object) && $object->element == 'digiriskelement' && isset($rpsStateByUnit[(int) $object->id]) && digiriskdolibarr_feature_enabled('psychosocial')) {
    // Unite de travail : sa ligne psychosociale, evaluable sur place si elle est concernee,
    // sinon un bandeau de sa qualification, modifiable sur place. Un groupement a la sienne quand
    // la configuration fait evaluer les groupements (#6146)
    $rpsUnitLine = $rpsGroupmentLines[(int) $object->id] ?? null;
    foreach ($rpsLines as $rpsCandidate) {
        if ((int) $rpsCandidate['id'] === (int) $object->id) {
            $rpsUnitLine = $rpsCandidate;
        }
    }
    require __DIR__ . '/digiriskdolibarr_rps_unit_view.tpl.php';
    if ($rpsStateByUnit[(int) $object->id] === 1) {
        require __DIR__ . '/digiriskdolibarr_rps_eval_modal.tpl.php';
    }
}

print '<div class="div-table-responsive">'; // You can use div-table-responsive-no-min if you dont need reserved height for your table
?>
<?php
print '<table class="tagtable nobottomiftotal liste' . ($moreforfilter ? " listwithfilterbefore" : "") . '">' . "\n";

// Fields title search
// --------------------------------------------------------------------
print '<tr class="liste_titre">';
foreach ($risk->fields as $key => $val) {
    $cssforfield                        = (empty($val['csslist']) ? (empty($val['css']) ? '' : $val['css']) : $val['csslist']);
    if ($key == 'status') $cssforfield .= ($cssforfield ? ' ' : '') . 'center';
    if ( ! empty($arrayfields['r.' . $key]['checked'])) {
        print '<td class="liste_titre' . ($cssforfield ? ' ' . $cssforfield : '') . '">';
        if (isset($val['arrayofkeyval']) && is_array($val['arrayofkeyval'])) print $form->selectarray('search_' . $key, $val['arrayofkeyval'], $search[$key], $val['notnull'], 0, 0, '', 1, 0, 0, '', 'maxwidth75');
        elseif (strpos($val['type'], 'integer:') === 0) {
            print $risk->showInputField($val, $key, $search[$key] ?? '', '', '', 'search_', 'maxwidth150', 1);
        } elseif ($key == 'fk_element') {
            print $digiriskelement->selectDigiriskElementList($search['fk_element'] ?? '', 'search_fk_element', ['customsql' => 'rowid NOT IN (' . implode(',', $deletedElements) . ')'], 1, 0, [], 0, 0, 'minwidth100 maxwidth300', 0, false, 1);
        } elseif ( ! preg_match('/^(date|timestamp)/', $val['type']) && $key != 'category') print '<input type="text" class="flat maxwidth75" name="search_' . $key . '" value="' . dol_escape_htmltag($search[$key] ?? '') . '">';
        print '</td>';
    }
}

foreach ($evaluation->fields as $key => $val) {
    $cssforfield                        = (empty($val['csslist']) ? (empty($val['css']) ? '' : $val['css']) : $val['csslist']);
    if ($key == 'status') $cssforfield .= ($cssforfield ? ' ' : '') . 'center';
    if ( ! empty($arrayfields['evaluation.' . $key]['checked'])) {
        print '<td class="liste_titre' . '">';
        if ($key == 'cotation') {
            $cotationLabels = [];
            foreach ($risk->getCotations() as $cotationLevel => $cotation) {
                $cotationLabels[$cotationLevel] = $cotation['label'];
            }
            $cotationLabels[Risk::COTATION_NOT_ASSESSED] = $langs->trans('RisksNotAssessed');
            print $form->selectarray('search_cotation', $cotationLabels, $searchCotation, 1, 0, 0, '', 0, 0, 0, '', 'maxwidth100');
            // Risks due for a review (#6017), also reached from the dashboard above the list
            $reviewLabels = [
                Risk::REVIEW_ACTION_DONE => $langs->trans('RisksToReassessActionDone'),
                Risk::REVIEW_OUTDATED    => $langs->trans('RisksNotReassessedForMonths', Risk::getReviewDelay()),
            ];
            print '<br>' . $form->selectarray('search_review', $reviewLabels, $searchReview, $langs->trans('RiskReview'), 0, 0, '', 0, 0, 0, '', 'maxwidth100');
        }
        print '</td>';
    }
    if ($key == 'cotation') {
        print '<td class="liste_titre"></td>';
    }
}

// Extra fields
include DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_list_search_input.tpl.php';

// Fields from hook
$parameters = array('arrayfields' => $arrayfields);
$reshook    = $hookmanager->executeHooks('printFieldListOption', $parameters, $risk); // Note that $action and $risk may have been modified by hook
print $hookmanager->resPrint;

// Action column
print '<td class="liste_titre maxwidthsearch">';
$searchpicto = $form->showFilterButtons();
print $searchpicto;
print '</td>';
print '</tr>' . "\n";

// Fields title label
// --------------------------------------------------------------------
print '<tr class="liste_titre">';
foreach ($risk->fields as $key => $val) {
    $cssforfield                        = (empty($val['csslist']) ? (empty($val['css']) ? '' : $val['css']) : $val['csslist']);
    if ($key == 'status') $cssforfield .= ($cssforfield ? ' ' : '') . 'center';
    if ( ! empty($arrayfields['r.' . $key]['checked'])) {
        print getTitleFieldOfList($arrayfields['r.' . $key]['label'], 0, $_SERVER['PHP_SELF'], 'r.' . $key, '', $param, ($cssforfield ? 'class="' . $cssforfield . '"' : ''), $sortfield, $sortorder, ($cssforfield ? $cssforfield . ' ' : '')) . "\n";
    }
}

foreach ($evaluation->fields as $key => $val) {
    if ($key == 'status') $cssforfield .= ($cssforfield ? ' ' : '') . 'center';
    if ( ! empty($arrayfields['evaluation.' . $key]['checked'])) {
        print getTitleFieldOfList($arrayfields['evaluation.' . $key]['label'], 0, $_SERVER['PHP_SELF'], 'evaluation.' . $key, '', $param, ($cssforfield ? 'class="' . $cssforfield . '"' : ''), $sortfield, $sortorder, ($cssforfield ? $cssforfield . ' ' : '')) . "\n";
    }
    if ($key == 'cotation') {
        print getTitleFieldOfList('Protection', 0, $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder, 'risk-protection ') . "\n";
    }
}

// Extra fields
include DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_list_search_title.tpl.php';

// Hook fields
$parameters = array('arrayfields' => $arrayfields, 'param' => $param, 'sortfield' => $sortfield, 'sortorder' => $sortorder);
$reshook    = $hookmanager->executeHooks('printFieldListTitle', $parameters, $risk); // Note that $action and $risk may have been modified by hook
print $hookmanager->resPrint;

// Action column
print getTitleFieldOfList($selectedfields, 0, $_SERVER["PHP_SELF"], '', '', '', '', $sortfield, $sortorder, 'center maxwidthsearch ') . "\n";
print '</tr>' . "\n";

// Loop on record
// --------------------------------------------------------------------

// contenu
$i               = 0;
$totalarray      = array('nbfield' => 0);

while ($i < ($limit ? min($num, $limit) : $num)) {
    $obj = $db->fetch_object($resql);

    if (empty($obj)) break; // Should not happen

    // Store properties in $risk
    $risk->setVarsFromFetchObj($obj);

    // Les lignes psychosociales a ne pas lister sont deja ecartees par la requete ($rpsHiddenRiskIds)

    // Show here line of result
    print '<tr class="oddeven risk-row risk_row_' . $risk->id . ' risk-row-content-' . $risk->id . '" id="risk_row_' . $risk->id . '">';
    foreach ($risk->fields as $key => $val) {
        $cssforfield                                 = (empty($val['csslist']) ? (empty($val['css']) ? '' : $val['css']) : $val['csslist']);
        if ($key == 'status') $cssforfield          .= ($cssforfield ? ' ' : '') . 'center';
        elseif ($key == 'ref') $cssforfield         .= ($cssforfield ? ' ' : '') . 'nowrap';
        elseif ($key == 'category') $cssforfield    .= ($cssforfield ? ' ' : '') . 'risk-category';
        elseif ($key == 'description') $cssforfield .= ($cssforfield ? ' ' : '') . 'risk-description-' . $risk->id;
        if ( ! empty($arrayfields['r.' . $key]['checked'])) {
            print '<td' . ($cssforfield ? ' class="' . $cssforfield . '"' : '') . ' style="width:2%">';
            if ($key == 'status') print $risk->getLibStatut(5);
            elseif ($key == 'fk_element') {
                if (is_object($activeDigiriskElementList[$risk->fk_element])) {
                    // Display either parent element or every parent elements of the risk according to conf
                    if (!getDolGlobalInt('DIGIRISKDOLIBARR_RISK_LIST_PARENT_VIEW')) {
                        print $activeDigiriskElementList[$risk->fk_element]->getNomUrl(1, 'blank', 0, '', -1, 1);
                    } else {
                        $digiriskElementIds = $activeDigiriskElementList[$risk->fk_element]->getBranch($risk->fk_element);

                        if (!empty($digiriskElementIds)) {
                            $digiriskElementIds = array_reverse($digiriskElementIds);

                            foreach ($digiriskElementIds as $key => $digiriskElementId) {
                                if ($activeDigiriskElementList[$digiriskElementId]) {
                                    print str_repeat(' &#160', $key + 1) . '&#x21B3' . $activeDigiriskElementList[$digiriskElementId]->getNomUrl(1, 'blank', 0, '', -1, 1) . '<br>';
                                }
                            }
                        }
                    }
                }
            } elseif ($key == 'category') { ?>
                <div class="table-cell table-50 cell-risk" data-title="Risque">
                    <div class="wpeo-dropdown dropdown-large category-danger padding wpeo-tooltip-event" aria-label="<?php echo $risk->getDangerCategoryTooltip($risk, $riskType) ?>">
                        <img class="danger-category-pic hover" src="<?php echo dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $risk->getDangerCategory($risk, $riskType) . '.png', 1) ; ?>"/>
                    </div>
                </div>
                <?php
            } elseif ($key == 'ref') {
                ?>
                <div class="risk-container" value="<?php echo $risk->id ?>">
                    <!-- BUTTON MODAL RISK EDIT -->
                    <?php if ($permissiontoadd) : ?>
                        <div><?php
                            echo $risk->getNomUrl(1); ?>
                            <i class="risk-edit wpeo-tooltip-event modal-open fas fa-pencil-alt" aria-label="<?php echo $langs->trans('EditRisk'); ?>" value="<?php echo $risk->id; ?>" id="<?php echo $risk->ref; ?>">
                                <input type="hidden" class="modal-options" data-modal-to-open="risk_edit<?php echo $risk->id ?>" data-from-id="<?php echo $risk->id ?>" data-from-type="risk" data-from-subtype="" data-from-subdir=""/>
                            </i>
                        </div>
                    <?php else : ?>
                        <div class="risk-edit-no-perm" value="<?php echo $risk->id ?>"><?php echo $risk->getNomUrl(1); ?></div>
                    <?php endif; ?>
                    <!-- RISK EDIT MODAL -->
                    <div id="risk_edit<?php echo $risk->id ?>" class="wpeo-modal modal-risk-<?php echo $risk->id ?>">
                        <div class="modal-container wpeo-modal-event">
                            <!-- Modal-Header -->
                            <div class="modal-header">
                                <h2 class="modal-title"><?php echo $langs->trans('EditRisk') . ' ' . $risk->ref ?></h2>
                                <div class="modal-close"><i class="fas fa-times"></i></div>
                            </div>
                            <!-- MODAL RISK EDIT CONTENT -->
                            <div class="modal-content" id="#modalContent">
                                <div class="risk-content">
                                    <div class="risk-category">
										<span class="title">
										<?php if ( ! $conf->global->DIGIRISKDOLIBARR_RISK_CATEGORY_EDIT) {
                                            $htmltooltip  = '';
                                            $htmltooltip .= $langs->trans("HowToEnableRiskCategoryEdit");
                                        } else {
                                            $htmltooltip  = '';
                                            $htmltooltip .= $langs->trans("HowToEditRiskCategory");
                                        }
                                        print '<span class="center">';
                                        print $form->textwithpicto($langs->trans('Risk'), $htmltooltip, 1, 0);
                                        print '</span>';
                                        ?>
										</span>
                                        <div class="wpeo-dropdown dropdown-large dropdown-grid category-danger padding">

                                            <input class="input-hidden-danger" type="hidden" name="risk_category_id" value=<?php echo $risk->category ?> />
                                            <div class="dropdown-toggle dropdown-add-button button-cotation">
                                                <img class="danger-category-pic tooltip wpeo-tooltip-event hover" src="<?php echo dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $risk->getDangerCategory($risk, $riskType) . '.png', 1)?>" aria-label="<?php echo $risk->getDangerCategoryTooltip($risk, $riskType) ?>">
                                            </div>

                                            <?php if ($conf->global->DIGIRISKDOLIBARR_RISK_CATEGORY_EDIT) : ?>
                                                <ul class="saturne-dropdown-content wpeo-gridlayout grid-5 grid-gap-0">
                                                    <?php
                                                    if ( ! empty($dangerCategories) ) :
                                                        foreach ($dangerCategories as $dangerCategory) : ?>
                                                            <li class="item dropdown-item wpeo-tooltip-event classfortooltip" data-is-preset="<?php echo ''; ?>" data-id="<?php echo $dangerCategory['position'] ?>" data-name="<?php echo dol_escape_htmltag($dangerCategory['name']) ?>" aria-label="<?php echo $risk->formatDangerCategoryTooltip($dangerCategory) ?>">
                                                                <img src="<?php echo dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $dangerCategory['thumbnail_name'] . '.png', 1)?>" class="attachment-thumbail size-thumbnail photo photowithmargin" alt="" loading="lazy" width="48" height="48">
                                                            </li>
                                                        <?php endforeach;
                                                    endif; ?>
                                                </ul>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php if ($conf->global->DIGIRISKDOLIBARR_RISK_DESCRIPTION) : ?>
                                        <div class="risk-description">
                                            <span class="title"><?php echo $langs->trans('Description'); ?></span>
                                            <?php print '<textarea name="riskComment" rows="' . ROWS_2 . '">' . $risk->description . '</textarea>' . "\n"; ?>
                                        </div>
                                    <?php else : ?>
                                        <div class="risk-description">
											<span class="title">
												<?php
                                                $htmltooltip  = '';
                                                $htmltooltip .= $langs->trans("HowToEnableRiskDescription");

                                                print '<span class="center">';
                                                print $form->textwithpicto($langs->trans('Description'), $htmltooltip, 1, 0);
                                                print '</span>'; ?>
											</span>
                                            <?php echo $langs->trans('RiskDescriptionNotEnabled'); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <?php
                                // Tags-Categories
                                if ($conf->categorie->enabled && getDolGlobalInt('DIGIRISKDOLIBARR_CATEGORY_ON_RISK') > 0) {
                                    print '<div class="risk-categories"><span class="title">'.$langs->trans("Categories").'</span>';
                                    $categoryArborescence = $form->select_all_categories('digiriskrisk', '', 'parent', 64, 0, 1);
                                    $c                    = new Categorie($db);
                                    $cats                 = $c->containing($risk->id, 'digiriskrisk');
                                    $arrayselected        = [];
                                    if (is_array($cats)) {
                                        foreach ($cats as $cat) {
                                            $arrayselected[] = $cat->id;
                                        }
                                    }
                                    print img_picto('', 'category', 'class="pictofixedwidth"').$form->multiselectarray('categories_risk' . $risk->id, $categoryArborescence, $arrayselected, '', 0, 'minwidth100imp widthcentpercentminusxx maxwidth400');
                                    print '<a class="butActionNew" href="' . DOL_URL_ROOT . '/categories/index.php?type=risk&backtopage=' . urlencode($_SERVER['PHP_SELF'] . '?action=create') . '" target="_blank"><span class="fa fa-plus-circle valignmiddle paddingleft" title="' . $langs->trans('AddCategories') . '"></span></a>';
                                    print '</div><hr>';
                                } ?>
                                <div class="move-risk <?php echo $conf->global->DIGIRISKDOLIBARR_MOVE_RISKS ? '' : 'move-disabled'?>">
                                    <span class="title"><?php echo $langs->trans('MoveRisk'); ?></span>
                                    <?php if (is_object($activeDigiriskElementList[$risk->fk_element])) {
                                        if ($conf->global->DIGIRISKDOLIBARR_MOVE_RISKS) : ?>
                                            <input type="hidden" class="current-element-ref" value="<?php echo $activeDigiriskElementList[$risk->fk_element]->ref; ?>">
                                            <?php print $activeDigiriskElementList[$risk->fk_element]->selectDigiriskElementList($activeDigiriskElementList[$risk->fk_element]->id, 'socid', [], 0, 0, array(), 0, 0, 'disabled maxwidth300', 0, false, 1); ?>
                                        <?php else : ?>
                                            <?php print '<span class="opacitymedium">' . '<a href="' . dol_buildpath('/digiriskdolibarr/admin/config/riskassessmentdocument.php', 1) . '" target="_blank">' . $langs->trans('SetConfToMoveRisk') . '</a>' . "</span><br>\n"; ?>
                                        <?php endif; ?>
                                    <?php } ?>

                                </div>
                            </div>
                            <!-- Modal-Footer -->
                            <div class="modal-footer">
                                <?php if ($permissiontoadd) : ?>
                                    <div class="risk-save wpeo-button button-green save modal-close" value="<?php echo $risk->id ?>">
                                        <span><i class="fas fa-save"></i>  <?php echo $langs->trans('UpdateData'); ?></span>
                                    </div>
                                <?php else : ?>
                                    <div class="wpeo-button button-grey wpeo-tooltip-event" aria-label="<?php echo $langs->trans('PermissionDenied') ?>">
                                        <i class="fas fa-plus"></i> <?php echo $langs->trans('UpdateData'); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php
            } elseif ($key == 'description') {
                if ($conf->global->DIGIRISKDOLIBARR_RISK_DESCRIPTION == 0 ) {
                    print $langs->trans('RiskDescriptionNotActivated');
                } else {
                    print '<div class="risk-description-text">' . dol_escape_htmltag(dol_trunc($risk->description, 120), 0, 1) . '</div>';
                    // The picto of the previous column only names its danger category on hover
                    $dangerCategoryName = $risk->getDangerCategoryName($risk, $riskType);
                    if ($dangerCategoryName !== -1) {
                        print '<div class="risk-description-category">' . dol_escape_htmltag($dangerCategoryName) . '</div>';
                    }
                }
            } else print $risk->showOutputField($val, $key, $risk->$key, '');
            print '</td>';
            if ( ! $i) $totalarray['nbfield']++;
            if ( ! empty($val['isameasure'])) {
                if ( ! $i) $totalarray['pos'][$totalarray['nbfield']] = 'r.' . $key;
                $totalarray['val']['r.' . $key]                      += $risk->$key;
            }
        }
    }

    // Store properties in $lastEvaluation
    foreach ($evaluation->fields as $key => $val) {
        $cssforfield                              = (empty($val['csslist']) ? (empty($val['css']) ? '' : $val['css']) : $val['csslist']);
        if ($key == 'status') $cssforfield       .= ($cssforfield ? ' ' : '') . 'center';
        elseif ($key == 'ref') $cssforfield      .= ($cssforfield ? ' ' : '') . 'nowrap';
        elseif ($key == 'cotation') $cssforfield .= ($cssforfield ? ' ' : '') . 'risk-evaluation-list-container-' . $risk->id;
        elseif ($key == 'has_tasks') $cssforfield .= ($cssforfield ? ' ' : '') . 'tasks-list-container-' . $risk->id;
        // Read before the cotation cell: the assessment edit modal it includes reuses $key
        $protectionAfterCell = ($key == 'cotation');
        if ( ! empty($arrayfields['evaluation.' . $key]['checked'])) {
            print '<td' . ($cssforfield ? ' class="' . $cssforfield . '"' : '') . ' style="vertical-align: top;">';
            if ($key == 'cotation') {
                require './../../core/tpl/riskanalysis/riskassessment/digiriskdolibarr_riskassessment_view.tpl.php';
            } elseif ($key == 'has_tasks' && $conf->global->DIGIRISKDOLIBARR_TASK_MANAGEMENT) {
                require './../../core/tpl/riskanalysis/riskassessmenttask/digiriskdolibarr_riskassessment_task_view.tpl.php';
            } elseif ($conf->global->DIGIRISKDOLIBARR_TASK_MANAGEMENT == 0) {
                print $langs->trans('TaskManagementNotActivated');
            } else print $lastEvaluation->showOutputField($val, $key, $lastEvaluation->$key, '');
            print '</td>';
            if ( ! $i) $totalarray['nbfield']++;
            if ( ! empty($val['isameasure'])) {
                if ( ! $i) $totalarray['pos'][$totalarray['nbfield']] = 'r.' . $key;
                $totalarray['val']['r.' . $key]                      += $lastEvaluation->$key;
            }
        }
        if ($protectionAfterCell) {
            require __DIR__ . '/digiriskdolibarr_riskprotection_view.tpl.php';
        }
    }

    // Extra fields
    include DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_list_print_fields.tpl.php';

    // Fields from hook
    $parameters = array('arrayfields' => $arrayfields, 'object' => $risk, 'obj' => $obj, 'i' => $i, 'totalarray' => &$totalarray);
    $reshook    = $hookmanager->executeHooks('printFieldListValue', $parameters, $risk); // Note that $action and $risk may have been modified by hook
    print $hookmanager->resPrint;

    // Action column
    print '<td class="nowrap center">';
    if ($massactionbutton || $massaction) {   // If we are in select mode (massactionbutton defined) or if we have already selected and sent an action ($massaction) defined
        $selected                                            = 0;
        if (in_array($risk->id, $arrayofselected)) $selected = 1;
        print '<input id="cb' . $risk->id . '" class="flat checkforselect" type="checkbox" name="toselect[]" value="' . $risk->id . '"' . ($selected ? ' checked="checked"' : '') . '>';
    }

    print '</td>';
    if ( ! $i) $totalarray['nbfield']++;
    print '</tr>' . "\n";
    $i++;
}

// If no record found
if ($num == 0) {
    $colspan = 2; // The action column and the protection one, which are not selectable fields
    foreach ($arrayfields as $key => $val) { if ( ! empty($val['checked'])) $colspan++; }
    print '<tr><td colspan="' . $colspan . '" class="opacitymedium">' . $langs->trans("NoRecordFound") . '</td></tr>';
}

$db->free($resql);

$parameters = array('arrayfields' => $arrayfields, 'sql' => $sql);
$reshook    = $hookmanager->executeHooks('printFieldListFooter', $parameters, $risk); // Note that $action and $risk may have been modified by hook
print $hookmanager->resPrint; ?>

<?php print '</table>' . "\n";
print '<!-- End table -->';
print '</div>' . "\n";
print '<!-- End div class="div-table-responsive" -->';
print '</div>' . "\n";
print '<!-- End div class="div-title-and-table-responsive" -->';
// Navigation under the list too (#4181), by Saturne: one without it shows the one of the title bar only
if (function_exists('saturne_print_list_bottom_navigation')) {
    saturne_print_list_bottom_navigation((int) $page, (string) $param, (string) $sortfield, (string) $sortorder, (int) $num, $nbtotalofrecords, (int) $limit);
}
print '</form>' . "\n";
print '<!-- End form -->';
print '</div>' . "\n";
print '<!-- End div class="fichecenter" -->';

// List of the users actions.js copies into the card of a task to edit its responsible or its contributors: outside the
// form and the list, which the scripts reload
if ($permissiontoadd && getDolGlobalInt('DIGIRISKDOLIBARR_TASK_MANAGEMENT')) {
    print '<div id="digirisk-actions-editors" class="hideobject">';
    print $form->select_dolusers('', 'digirisk_actions_editor_assignee', 1, null, 0, '', '', 0, 0, 0, '', 0, '', 'digirisk-actions-cell__select', 0, 0, false, 1);
    print '</div>';
}

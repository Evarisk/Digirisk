<?php

require_once __DIR__ . '/../../../../lib/digiriskdolibarr_risk.lib.php';
require_once __DIR__ . '/../../../../lib/digiriskdolibarr_task.lib.php';

// Photos of the risk modals, posted by their Saturne media block
if ( ! $error && $permissiontoadd) {
	digiriskRiskAssessmentMediaActions($action);
}

if ( ! $error && $action == 'add' && $permissiontoadd) {
	$data = json_decode(file_get_contents('php://input'), true);

	$fk_element  = GETPOST('id');
	$riskComment = $data['description'];
	$cotation    = $data['cotation'];
	$method      = $data['method'];
	$category    = $data['category'];
	$photo       = $data['photo'] ?? null;

	if ($riskComment !== 'undefined') {
		$risk->description = $riskComment;
	}

	$risk->fk_element = $fk_element ?: 0;
	$risk->fk_projet  = $riskType == 'risk' ? $conf->global->DIGIRISKDOLIBARR_DU_PROJECT : $conf->global->DIGIRISKDOLIBARR_ENVIRONMENT_PROJECT;
	$risk->category   = $category;
	$risk->ref        = $refRiskMod->getNextValue($risk);
	$risk->status     = 1;

	if ( ! $error) {
		$result = $risk->create($user);

		if ($result > 0) {
            if (isModEnabled('categorie') && getDolGlobalInt('DIGIRISKDOLIBARR_CATEGORY_ON_RISK') > 0) {
                $categories = $data['categories'];
                if (method_exists($risk, 'setCategories')) {
                    $risk->setCategories($categories);
                }
            }

			$evaluationComment  = $data['comment'];
			$riskAssessmentDate = $data['date'] ?? '';

			$evaluation->photo               = $photo;
			$evaluation->cotation            = $cotation;
			$evaluation->fk_risk             = $risk->id;
			$evaluation->status              = 1;
			$evaluation->method              = $method;
			$evaluation->ref                 = $refEvaluationMod->getNextValue($evaluation);
			$evaluation->comment             = $evaluationComment;
			$evaluation->date_riskassessment = $riskAssessmentDate != 'undefined' ? strtotime(preg_replace('/\//', '-', $riskAssessmentDate)) : dol_now();

			if ($method == 'advanced') {
				$formation  = $data['criteres']['formation'];
				$protection = $data['criteres']['protection'];
				$occurrence = $data['criteres']['occurrence'];
				$gravite    = $data['criteres']['gravite'];
				$exposition = $data['criteres']['exposition'];

				$evaluation->formation  = $formation;
				$evaluation->protection = $protection;
				$evaluation->occurrence = $occurrence;
				$evaluation->gravite    = $gravite;
				$evaluation->exposition = $exposition;
			}

			digiriskRiskAssessmentMovePhotos($conf->digiriskdolibarr->multidir_output[$conf->entity] . '/' . digiriskRiskAssessmentWorkDir(), $evaluation);

			$result2 = $evaluation->create($user, false);

			if ($result2 > 0) {
				$tasktitle = $data['task'];
				$dateStart = dol_stringtotime($data['dateStart']);
                $dateEnd   = digiriskTaskDeadlineToTimestamp((string) ($data['dateEnd'] ?? ''));
				$budget    = $data['budget'];
				$executive_id = isset($data['executiveId']) ? $data['executiveId'] : 0;
				if ( ! empty($tasktitle) && $tasktitle !== 'undefined') {
					$extrafields->fetch_name_optionals_label($task->table_element);

					$task->ref                              = $refTaskMod->getNextValue('', $task);
					$task->label                            = $tasktitle;
					$task->fk_project                       = $riskType == 'risk' ? $conf->global->DIGIRISKDOLIBARR_DU_PROJECT : $conf->global->DIGIRISKDOLIBARR_ENVIRONMENT_PROJECT;
					$task->date_c                           = dol_now();
					if (!empty($dateStart)) {
						$task->date_start = $dateStart;
					} else {
						$task->date_start = dol_now('tzuser');
					}
					if (!empty($dateEnd)) {
                        $task->date_end = $dateEnd;
					}
					$task->budget_amount                    = $budget;
					$task->array_options['options_fk_risk'] = $risk->id;

					$result3 = $task->create($user, true);

					if ($result3 > 0) {
						if (!empty($conf->global->DIGIRISKDOLIBARR_MAIN_AGENDA_ACTIONAUTO_TASK_CREATE)) {
							$task->call_trigger('TASK_CREATE', $user);
						}

						$DUProject->add_contact($user->id, $conf->global->DIGIRISKDOLIBARR_DEFAULT_PROJECT_CONTACT_TYPE, 'internal');
						
						if ($executive_id > 0) {
							$task->add_contact($executive_id, 'TASKEXECUTIVE', 'internal');
						} else {
							$task->add_contact($user->id, $conf->global->DIGIRISKDOLIBARR_DEFAULT_TASK_CONTACT_TYPE, 'internal');
						}

						// Creation risk + evaluation + task OK
						$urltogo = str_replace('__ID__', $result3, $backtopage);
						$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
						header("Location: " . $urltogo);
					} else {
						// Creation task KO
						if ( ! empty($task->errors)) setEventMessages(null, $task->errors, 'errors');
						else setEventMessages($task->error, null, 'errors');
					}
				}
			} else {
				// Creation evaluation KO
				if ( ! empty($evaluation->errors)) setEventMessages(null, $evaluation->errors, 'errors');
				else setEventMessages($evaluation->error, null, 'errors');
			}
		} else {
			// Creation risk KO
			if ( ! empty($risk->errors)) setEventMessages(null, $risk->errors, 'errors');
			else setEventMessages($risk->error, null, 'errors');
		}
	}
}

if ( ! $error && $action == 'saveRisk' && $permissiontoadd) {
	$data = json_decode(file_get_contents('php://input'), true);

	$riskID      = $data['riskID'];
	$description = $data['comment'];
	$category    = $data['category'];

	$risk->fetch($riskID);
	if ($data['newParent'] > 0) {
		$risk->fk_element = $data['newParent'];
	}
	$risk->description = $description;
	$risk->category    = $category;

	$result = $risk->update($user);

	if ($result > 0) {
        if (isModEnabled('categorie') && getDolGlobalInt('DIGIRISKDOLIBARR_CATEGORY_ON_RISK') > 0) {
            $categories = $data['categories'];
            if (method_exists($risk, 'setCategories')) {
                $risk->setCategories($categories);
            }
        }
		// Update risk OK
		$urltogo = str_replace('__ID__', $result, $backtopage);
		$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
		header("Location: " . $urltogo);
	} else {
		// Update risk KO
		if ( ! empty($risk->errors)) setEventMessages(null, $risk->errors, 'errors');
		else setEventMessages($risk->error, null, 'errors');
	}
}

// Archiving keeps the risk and its assessments, it only moves them to the archive tab of the element; restoring puts
// it back into the active list. The list is posted by form.js, which keeps the form of the answer only: no redirect,
// the list drawn after the action holds the notice, shown at once (#6066), a message of setEventMessages() would wait
// in the session for the next page
if (!$error && ($massaction == 'archive' || $massaction == 'unarchive') && $permissiontoadd && !empty($toselect)) {
	$archiving       = $massaction == 'archive';
	$archivedCount   = 0;
	$archivingErrors = [];

	foreach ($toselect as $toSelectedId) {
		if ($risk->fetch($toSelectedId) <= 0) {
			continue;
		}

		if (($archiving ? $risk->setArchived($user, 1) : $risk->setUnarchived($user, 1)) > 0) {
			$archivedCount++;
		} else {
			$archivingErrors[] = $risk->ref . ' : ' . (!empty($risk->errors) ? implode(', ', $risk->errors) : $langs->trans($risk->error ?: 'Error'));
		}
	}

	// Read by digiriskdolibarr_risklist_view.tpl.php
	$riskListNoticeTitle = $langs->trans($archiving ? 'Archive' : 'Unarchive');
	$riskListNotice      = $archivedCount > 0 ? $langs->trans($archiving ? 'RisksArchived' : 'RisksUnarchived', $archivedCount) : '';
	$riskListError       = implode(', ', $archivingErrors);
	$riskListNoticeShown = 1;
	$massaction          = '';
	$toselect            = [];
}

if ( ! $error && ($massaction == 'delete' || ($action == 'delete' && $confirm == 'yes')) && $permissiontodelete) {
	if ( ! empty($toselect)) {

		foreach ($toselect as $toselectedid) {
			$riskAssessmentList = $evaluation->fetchFromParent($toselectedid, 0);
			$risk->fetch($toselectedid);

			if (is_array($riskAssessmentList) && ! empty($riskAssessmentList)) {
				foreach ($riskAssessmentList as $riskRiskAssessment) {
					$pathToEvaluationPhoto = $conf->digiriskdolibarr->multidir_output[$conf->entity] . '/riskassessment/' . $riskRiskAssessment->ref;

					if ( file_exists($pathToEvaluationPhoto) && ! (empty($riskRiskAssessment->ref))) {
						$files = dol_dir_list($pathToEvaluationPhoto);
						if ( ! empty($files)) {
							foreach ($files as $file) {
								if (is_file($file['fullname'])) {
									unlink($file['fullname']);
								}
							}
						}

						$files = dol_dir_list($pathToEvaluationPhoto . '/thumbs');
						if ( ! empty($files)) {
							foreach ($files as $file) {
								unlink($file['fullname']);
							}
						}
						// thumbs/ is absent when the evaluation has no thumbnail: no PHP warning, as the other calls of the module
						dol_delete_dir($pathToEvaluationPhoto . '/thumbs', 1);
						dol_delete_dir($pathToEvaluationPhoto, 1);

                    }
                    $riskRiskAssessment->delete($user, true);
                }
			}
            $result = $risk->delete($user);

            if ($result > 0) {
				setEventMessages($langs->trans('RiskDeleted', $risk->ref), null);
			} else {
				// Delete risk KO
				if ( ! empty($risk->errors)) setEventMessages(null, $risk->errors, 'errors');
				else setEventMessages($risk->error, null, 'errors');
			}
		}

		// Delete risk OK
		$urltogo = str_replace('__ID__', $result, $backtopage);
		$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
		header("Location: " . $urltogo);
		exit;
	}
}

if ( ! $error && $action == 'addEvaluation' && $permissiontoadd) {
	$data = json_decode(file_get_contents('php://input'), true);

	$evaluationComment  = $data['comment'];
	// Left out by the JS when the date field is hidden or the assessment has no photo: both stay empty
	$riskAssessmentDate = $data['date'] ?? '';
	$riskID             = $data['riskId'];
	$cotation           = $data['cotation'];
	$method             = $data['method'];
	$photo              = $data['photo'] ?? null;

	$risktmp = new Risk($db);
	$risktmp->fetch($riskID);
	$risk->fetch($riskID);

	$evaluation->photo               = $photo;
	$evaluation->cotation            = $cotation;
	$evaluation->fk_risk             = $risk->id;
	$evaluation->status              = 1;
	$evaluation->method              = $method;
	$evaluation->ref                 = $refEvaluationMod->getNextValue($evaluation);
	$evaluation->comment             = $evaluationComment;
	$evaluation->date_riskassessment = strtotime(preg_replace('/\//', '-', $riskAssessmentDate));

	if ($method == 'advanced') {
		$formation  = $data['criteres']['formation'];
		$protection = $data['criteres']['protection'];
		$occurrence = $data['criteres']['occurrence'];
		$gravite    = $data['criteres']['gravite'];
		$exposition = $data['criteres']['exposition'];

		$evaluation->formation  = $formation;
		$evaluation->protection = $protection;
		$evaluation->occurrence = $occurrence;
		$evaluation->gravite    = $gravite;
		$evaluation->exposition = $exposition;
	}

	digiriskRiskAssessmentMovePhotos($conf->digiriskdolibarr->multidir_output[$conf->entity] . '/' . digiriskRiskAssessmentWorkDir($risktmp->ref), $evaluation);

	$result = $evaluation->create($user);

	if ($result > 0) {
		// Creation evaluation OK
		$urltogo = str_replace('__ID__', $result, $backtopage);
		$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
		header("Location: " . $urltogo);
	} else {
		// Creation evaluation KO
		if ( ! empty($evaluation->errors)) setEventMessages(null, $evaluation->errors, 'errors');
		else setEventMessages($evaluation->error, null, 'errors');
	}
}

if ( ! $error && $action == 'saveEvaluation' && $permissiontoadd) {
	$data = json_decode(file_get_contents('php://input'), true);

	$evaluationID       = $data['evaluationID'];
	$cotation           = $data['cotation'];
	$method             = $data['method'];
	$evaluationComment  = $data['comment'];
	// Left out by the JS when the date field is hidden: the date stays empty
	$riskAssessmentDate = $data['date'] ?? '';

	$evaluation->fetch($evaluationID);

	$evaluation->cotation            = $cotation;
	$evaluation->method              = $method;
	$evaluation->comment             = $evaluationComment;
	$evaluation->date_riskassessment = strtotime(preg_replace('/\//', '-', $riskAssessmentDate));

	if ($method == 'advanced') {
		$formation  = $data['criteres']['formation'];
		$protection = $data['criteres']['protection'];
		$occurrence = $data['criteres']['occurrence'];
		$gravite    = $data['criteres']['gravite'];
		$exposition = $data['criteres']['exposition'];

		$evaluation->formation  = $formation;
		$evaluation->protection = $protection;
		$evaluation->occurrence = $occurrence;
		$evaluation->gravite    = $gravite;
		$evaluation->exposition = $exposition;
	}
	$entity = ($conf->entity > 1) ? '/' . $conf->entity : '';

	$evaluation->update($user);
}

// The last assessment of a risk still holds (#6063): an identical one, dated now, takes its place. One risk from the
// button of its row, posted by riskAssessment.js, which shows the notice of the page it gets back; several from the
// mass action of the list, posted by form.js, which puts back the list with its filters and the notice shown. Both
// notices are in the list (digiriskdolibarr_risklist_view.tpl.php): a message of setEventMessages() would never show
// in an answer read by the scripts, and would wait in the session for the next page
if (!$error && ($action == 'confirmStillRelevant' || $massaction == 'stillrelevant') && $permissiontoadd) {
    $stillRelevantRiskIds = $action == 'confirmStillRelevant' ? [GETPOSTINT('riskId')] : array_map('intval', (array) $toselect);
    $stillRelevantRefs    = [];
    $stillRelevantErrors  = [];

    foreach ($stillRelevantRiskIds as $stillRelevantRiskId) {
        $stillRelevantRisk = new Risk($db);
        // A risk of another entity, shared with this one, is assessed by its own entity only
        if ($stillRelevantRiskId <= 0 || $stillRelevantRisk->fetch($stillRelevantRiskId) <= 0 || $stillRelevantRisk->entity != $conf->entity || $stillRelevantRisk->status != Risk::STATUS_VALIDATED) {
            continue;
        }

        $lastRiskAssessments = $evaluation->fetchFromParent($stillRelevantRiskId, 1, 'DESC');
        if (!is_array($lastRiskAssessments) || empty($lastRiskAssessments)) {
            continue;
        }
        $lastRiskAssessment = array_shift($lastRiskAssessments);

        if ($lastRiskAssessment->confirmStillRelevant($user, $refEvaluationMod->getNextValue($lastRiskAssessment)) > 0) {
            $stillRelevantRefs[] = $stillRelevantRisk->ref;
        } else {
            $stillRelevantErrors[] = $stillRelevantRisk->ref . ' : ' . $langs->trans($lastRiskAssessment->error ?: 'Error');
        }
    }

    // Read by digiriskdolibarr_risklist_view.tpl.php, which shows the notices of the mass action at once
    $riskListNoticeTitle = $langs->trans('RiskStillRelevantButton');
    if (count($stillRelevantRefs) > 1) {
        $riskListNotice = $langs->trans('RiskAssessmentsStillRelevantDone', count($stillRelevantRefs));
    } else {
        $riskListNotice = !empty($stillRelevantRefs) ? $langs->trans('RiskAssessmentStillRelevantDone', $stillRelevantRefs[0]) : '';
    }
    $riskListError = !empty($stillRelevantErrors) ? implode(', ', $stillRelevantErrors) : (empty($stillRelevantRefs) ? $langs->trans('RiskAssessmentStillRelevantNone') : '');

    if ($massaction == 'stillrelevant') {
        $riskListNoticeShown = 1;
        $massaction          = '';
        $toselect            = [];
    }
}

// Stop the offers to assess a risk again once a task is done, or get them back, for the current user only (#6137): posted
// by task.js, which takes the offers from the page it gets back
if (!$error && $action == 'setReassessProposal' && $permissiontoadd) {
    require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';

    // An empty value makes dol_set_user_param delete the parameter
    dol_set_user_param($db, $conf, $user, ['DIGIRISKDOLIBARR_RISKASSESSMENT_NO_REASSESS_PROPOSAL' => GETPOSTINT('enabled') ? '' : 1]);
}

if ( ! $error && $action == "deleteEvaluation" && $permissiontodelete) {
    $evaluationId = GETPOST('deletedEvaluationId');

    $evaluation->fetch($evaluationId);

    $pathToEvaluationPhoto = $conf->digiriskdolibarr->multidir_output[$conf->entity] . '/riskassessment/' . $evaluation->ref;
    dol_delete_dir_recursive($pathToEvaluationPhoto);

    $previousEvaluation = $evaluation;
    $result             = $evaluation->delete($user, false, false);

    if ($result > 0) {
        $previousEvaluation->updatePreviousRiskAssessmentStatus($user, $evaluation->fk_risk);
        // Delete evaluation OK
        $urltogo = str_replace('__ID__', $result, $backtopage);
        $urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
        header("Location: " . $urltogo);
        exit;
    } elseif (!empty($evaluation->errors)) {
        // Delete evaluation KO
        setEventMessages('', $evaluation->errors, 'errors');
    } else {
        setEventMessages($evaluation->error, [], 'errors');
    }
}

if ( ! $error && $action == 'addRiskAssessmentTask' && $permissiontoadd) {
	$data = json_decode(file_get_contents('php://input'), true);

	$riskID        = $data['riskToAssign'];
	$tasktitle     = $data['tasktitle'];
    $dateStart     = dol_stringtotime($data['dateStart']);
    $dateEnd       = digiriskTaskDeadlineToTimestamp((string) ($data['dateEnd'] ?? ''));
	$budget        = $data['budget'];
    $executiveUser = $data['executiveId'];
	$extrafields->fetch_name_optionals_label($task->table_element);

	$task->ref        = $refTaskMod->getNextValue('', $task);
	$task->label      = $tasktitle;
	$task->fk_project = $riskType == 'risk' ? $conf->global->DIGIRISKDOLIBARR_DU_PROJECT : $conf->global->DIGIRISKDOLIBARR_ENVIRONMENT_PROJECT;
	$task->datec     = dol_now();
	if (!empty($dateStart)) {
		$task->date_start = $dateStart;
	} else {
		$task->date_start = dol_now('tzuser');
	}
	if (!empty($dateEnd)) {
		$task->date_end = $dateEnd;
	}
	$task->budget_amount                    = $budget;
	// Planned workload entered in hours in the modal (#3018), stored in seconds as everywhere in Dolibarr
	$plannedWorkload = (float) price2num((string) ($data['plannedWorkload'] ?? ''));
	if ($plannedWorkload > 0) {
		$task->planned_workload = (int) round($plannedWorkload * 3600);
	}
	$task->fk_task_parent                   = 0;
	$task->array_options['options_fk_risk'] = $riskID;

	$result = $task->create($user, true);

	if ($result > 0) {
		if (!empty($executiveUser)) {
			$task->add_contact($executiveUser, 'TASKEXECUTIVE', 'internal');
		}
		if (!empty($conf->global->DIGIRISKDOLIBARR_MAIN_AGENDA_ACTIONAUTO_TASK_CREATE)) $task->call_trigger('TASK_CREATE', $user);
		// Creation task OK
		$urltogo = str_replace('__ID__', $result, $backtopage);
		$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
		header("Location: " . $urltogo);
		exit;
	} else {
		// Delete task KO
		header('HTTP/1.1 500 Internal Server Booboo');
		die(json_encode(array('message' => html_entity_decode($langs->transnoentities($task->errorsToString())), 'code' => '1339')));
	}
}

if ( ! $error && $action == 'saveRiskAssessmentTask' && $permissiontoadd) {
	$data = json_decode(file_get_contents('php://input'), true);

	$riskAssessmentTaskID = $data['riskAssessmentTaskID'];
	$tasktitle            = $data['tasktitle'];
    $dateStart            = dol_stringtotime($data['dateStart']);
    $dateEnd              = digiriskTaskDeadlineToTimestamp((string) ($data['dateEnd'] ?? ''));
	$budget               = $data['budget'];
	$taskProgress         = $data['taskProgress'];
	$executiveUser        = $data['executiveId'];

	$task->fetch($riskAssessmentTaskID);

	$task->label         = $tasktitle;

	if (!empty($dateStart)) {
		$task->date_start = $dateStart;
	} else {
		$task->date_start = dol_now('tzuser');
	}
	if (!empty($dateEnd)) {
		$task->date_end = $dateEnd;
	}
	$task->budget_amount = is_numeric($budget) ? $budget : ($task->budget ?? 0);

	// The declared progress is only sent when the modal shows it, the calculated progress mode leaves the stored value alone
	if (is_numeric($taskProgress)) {
		$task->progress = min(100, max(0, (int) $taskProgress));
	}

	$result = $task->update($user, empty($conf->global->DIGIRISKDOLIBARR_MAIN_AGENDA_ACTIONAUTO_TASK_MODIFY));
	if ($result > 0) {
		// Here too: the trigger doing it is not called when its agenda event is turned off
		digiriskdolibarr_task_set_modifier($db, (int) $task->id, $user);
	}

	if ($result > 0 && isset($executiveUser)) {
		$existingContacts = $task->liste_contact(-1, 'internal', 0, 'TASKEXECUTIVE');
		if (!empty($existingContacts)) {
			foreach ($existingContacts as $contact) {
				$task->delete_contact($contact['rowid']);
			}
		}
		if (!empty($executiveUser)) {
			$task->add_contact($executiveUser, 'TASKEXECUTIVE', 'internal');
		}
	}

	if ($result > 0) {
		// Update task OK
		$urltogo = str_replace('__ID__', $result, $backtopage);
		$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
		header("Location: " . $urltogo);
		exit;
	} else {
		// Delete task KO
		header('HTTP/1.1 500 Internal Server Booboo');
		die(json_encode(array('message' => html_entity_decode($langs->transnoentities($task->errorsToString())), 'code' => '1338')));
	}
}

// A field of a task edited in place in its card (actions.js). Only the tasks of its risk are sent back, so the answer
// depends neither on the page nor on the filters of the list. A refusal is told in plain text
if ( ! $error && $action == 'updateActionField' && $permissiontoadd) {
	require_once __DIR__ . '/../../../../lib/digiriskdolibarr_action.lib.php';
	require_once __DIR__ . '/../../../../lib/digiriskdolibarr_task.lib.php';

	$taskId = GETPOSTINT('taskid');
	$riskId = GETPOSTINT('riskid');

	// The task must be one of the risk, its own or linked to it (#5878): any other one is not the business of this page
	$isTaskOfRisk = $risk->fetch($riskId) > 0 && $risk->entity == $conf->entity && $task->fetch($taskId) > 0
		&& (($task->array_options['options_fk_risk'] ?? 0) == $riskId || in_array($taskId, Risk::getLinkedTaskIdsByRisk($db, [$riskId])[$riskId] ?? []));

	$change = $isTaskOfRisk ? digiriskdolibarr_update_action_field($task, GETPOST('field', 'aZ09'), $user) : null;
	if ($change === null) {
		http_response_code(400);
		print dol_escape_htmltag($isTaskOfRisk ? $task->errorsToString() : $langs->trans('ErrorRecordNotFound'));
		exit;
	}
	digiriskdolibarr_task_log_field_change($task, null, $change['label'], $change['old'], $change['new']);

	// Read by digiriskdolibarr_riskassessment_task_view.tpl.php, as digiriskdolibarr_risklist_view.tpl.php sets them
	$form      = new Form($db);
	$DUProject = new Project($db);
	$DUProject->fetch($risk->type == 'risk' ? getDolGlobalInt('DIGIRISKDOLIBARR_DU_PROJECT') : getDolGlobalInt('DIGIRISKDOLIBARR_ENVIRONMENT_PROJECT'));
	$contextpage            = 'risklist';
	$riskAssessmentTaskList = $risk->getTasksWithFkRisk();
	$taskNextValue          = $refTaskMod->getNextValue('', new Task($db));
	$timeSpentSortedByTasks = $task->fetchAllTimeSpentAllUsers('AND fk_element > 0', 'element_datehour', 'DESC', 1);
	$usersList              = digirisk_get_user_list();

	require __DIR__ . '/../riskassessmenttask/digiriskdolibarr_riskassessment_task_view.tpl.php';
	exit;
}

if ( ! $error && $action == "deleteRiskAssessmentTask" && $permissiontodelete) {
	$deleteRiskAssessmentTaskId = GETPOST('deletedRiskAssessmentTaskId');

	$task->fetch($deleteRiskAssessmentTaskId);

	$result = $task->delete($user, empty($conf->global->DIGIRISKDOLIBARR_MAIN_AGENDA_ACTIONAUTO_TASK_DELETE));

	if ($result > 0) {
		// Delete task OK
		$urltogo = str_replace('__ID__', $result, $backtopage);
		$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
		header("Location: " . $urltogo);
		exit;
	} else {
		// Delete task KO
		header('HTTP/1.1 500 Internal Server Booboo');
		die(json_encode(array('message' => $langs->transnoentities($task->error), 'code' => '1337')));
	}
}

if ( ! $error && $action == 'addRiskAssessmentTaskTimeSpent' && $permissiontoadd) {
	$data = json_decode(file_get_contents('php://input'), true);

	$taskID   = $data['taskID'];
	$date     = $data['date'];
	$hour     = $data['hour'];
	$min      = $data['min'];
	$comment  = $data['comment'];
	$duration = $data['duration'];

	$task->fetch($taskID);

	if (!empty($date)) {
		$task->timespent_date = strtotime(preg_replace('/\//', '-', $date));
		$task->timespent_date = dol_time_plus_duree($task->timespent_date, $hour, 'h');
		$task->timespent_date = dol_time_plus_duree($task->timespent_date, $min, 'i');
	} else {
		// GMT timestamp, like the dates of the form: dol_now('tzuser') shifted it by the timezone of the user
		$task->timespent_date = dol_now();
	}
	// The time spent always carries its start hour: saved as such, an edit from the core page keeps it on 24.0.2+
	$task->timespent_withhour = 1;
	$task->timespent_note     = $comment;
	$task->timespent_duration = $duration * 60;
	$task->timespent_fk_user  = $user->id;

	$result = $task->addTimeSpent($user, empty($conf->global->DIGIRISKDOLIBARR_MAIN_AGENDA_ACTIONAUTO_TASK_TIMESPENT_CREATE));

	if ($result > 0) {
		// Creation task time spent OK
		$urltogo = str_replace('__ID__', $result, $backtopage);
		$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
		header("Location: " . $urltogo);
		exit;
	} else {
		// Creation task time spent KO
		if ( ! empty($task->errors)) setEventMessages(null, $task->errors, 'errors');
		else setEventMessages($task->error, null, 'errors');
	}
}

if ( ! $error && $action == 'saveRiskAssessmentTaskTimeSpent' && $permissiontoadd) {
	$data = json_decode(file_get_contents('php://input'), true);

	$taskID 					   = $data['taskID'];
	$riskAssessmentTaskTimeSpentID = $data['riskAssessmentTaskTimeSpentID'];
	$date                          = $data['date'];
	$hour                          = $data['hour'];
	$min                           = $data['min'];
	$comment                       = $data['comment'];
	$duration                      = $data['duration'];

	$task->fetchTimeSpent($riskAssessmentTaskTimeSpentID);
	$task->fetch($taskID);

	if (!empty($date)) {
		$timeSpentStart = strtotime(preg_replace('/\//', '-', $date));
		$timeSpentStart = dol_time_plus_duree($timeSpentStart, $hour, 'h');
		$timeSpentStart = dol_time_plus_duree($timeSpentStart, $min, 'i');

		// Task::updateTimeSpent() puts timespent_date back in place of timespent_datehour as soon as they differ (up to
		// Dolibarr 24.0.1), or when timespent_withhour is empty (24.0.2+, Dolibarr#39580): with the new start in datehour
		// only, the date was lost. The start is given as the day too, with its hour, as projet/tasks/time.php does
		$task->timespent_date     = $timeSpentStart;
		$task->timespent_datehour = $timeSpentStart;
		$task->timespent_withhour = 1;
	}
	$task->timespent_note     =  $comment;
	$task->timespent_duration = $duration * 60;

	$result = $task->updateTimeSpent($user, empty($conf->global->DIGIRISKDOLIBARR_MAIN_AGENDA_ACTIONAUTO_TASK_TIMESPENT_MODIFY));

	if ($result > 0) {
		// Update task time spent OK
		$urltogo = str_replace('__ID__', $result, $backtopage);
		$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
		header("Location: " . $urltogo);
		exit;
	} else {
		// Update task time spent KO
		if ( ! empty($task->errors)) setEventMessages(null, $task->errors, 'errors');
		else setEventMessages($task->error, null, 'errors');
	}
}

if ( ! $error && $action == "deleteRiskAssessmentTaskTimeSpent" && $permissiontodelete) {
	$deleteRiskAssessmentTaskTimeSpentId = GETPOST('deletedRiskAssessmentTaskTimeSpentId');

	$task->fetchTimeSpent($deleteRiskAssessmentTaskTimeSpentId);
	$task->fetch($task->id);

	$result = $task->delTimeSpent($user, false);

	if ($result > 0) {
		// Delete task time spent OK
		$urltogo = str_replace('__ID__', $result, $backtopage);
		$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
		header("Location: " . $urltogo);
		exit;
	} else {
		// Delete task time spent KO
		if ( ! empty($task->errors)) setEventMessages(null, $task->errors, 'errors');
		else setEventMessages($task->error, null, 'errors');
	}
}

if ( ! $error && $action == 'checkTaskProgress' && $permissiontoadd) {
	$data = json_decode(file_get_contents('php://input'), true);

	$riskAssessmentTaskID = $data['riskAssessmentTaskID'];
	$taskProgress         = $data['taskProgress'];

	$task->fetch($riskAssessmentTaskID);

	if ($taskProgress == 1) {
		$task->progress = 100;
	} else {
		$task->progress = 0;
	}

	$result = $task->update($user, empty($conf->global->DIGIRISKDOLIBARR_MAIN_AGENDA_ACTIONAUTO_TASK_TIMESPENT_DELETE));
	if ($result > 0) {
		digiriskdolibarr_task_set_modifier($db, (int) $task->id, $user);
	}

	if ($result > 0) {
		// Update task OK
		$urltogo = str_replace('__ID__', $result, $backtopage);
		$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
		header("Location: " . $urltogo);
		exit;
	} else {
		// Update task KO
		if ( ! empty($task->errors)) setEventMessages(null, $task->errors, 'errors');
		else setEventMessages($task->error, null, 'errors');
	}
}

// Action import shared risks
if ($action == 'confirm_import_shared_risks' && $confirm == 'yes') {

	$digiriskelementtmp = new DigiriskElement($db);

//	$AllSharingsRisks = $mc->sharings['risk'];
//
//	foreach ($AllSharingsRisks as $Allsharingsrisk) {
//		$filter .= $Allsharingsrisk . ',';
//	}
//
//	$filter = rtrim($filter, ',');

	$allrisks = $risk->fetchAll('', '', 0, 0, array('customsql' => 'status > 0 AND type = "' . $riskType . '" AND entity NOT IN (' . $conf->entity . ') AND fk_element > 0'));

	foreach ($allrisks as $key => $risks) {
		$digiriskelementtmp->fetch($risks->fk_element);
		$options['import_shared_risks'][$risks->id] = GETPOST($risks->id);

		if ($options['import_shared_risks'][$risks->id] == 'on') {
			if ($object->id > 0) {
				$object->element = $digiriskelementtmp->element;
				$result = $object->add_object_linked('digiriskdolibarr_' . $risk->element, $risks->id);
				if ($result > 0) {
					$risks->applied_on = $object->id;
					$risks->call_trigger('RISK_IMPORT', $user);
					continue;
				} else {
					setEventMessages($object->error, $object->errors, 'errors');
					$action = '';
				}
			}
		}
	}

	$urltogo = str_replace('__ID__', $object->id, $backtopage);
	$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
	header("Location: " . $urltogo);
	exit;
}

if (! $error && $action == 'unlinkSharedRisk' && $permissiontodelete) {
	$data = json_decode(file_get_contents('php://input'), true);

	$risk_id = $data['riskID'];

	$risk            = new Risk($db);
	$digiriskelement = new DigiriskElement($db);

	$risk->fetch($risk_id);
	$digiriskelement->fetch($risk->fk_element);

	$result = deleteObjectLinkedDigirisk($digiriskelement, $risk->id, 'digiriskdolibarr_' . $risk->element, $object->id, 'digiriskdolibarr_' . $digiriskelement->element);

	if ($result > 0) {
		// Unlink shared risk OK
		$risk->applied_on = $object->id;
		$risk->call_trigger('RISK_UNLINK', $user);
		$urltogo = str_replace('__ID__', $object->id, $backtopage);
		$urltogo = preg_replace('/--IDFORBACKTOPAGE--/', $id, $urltogo); // New method to autoselect project after a New on another form object creation
		header("Location: " . $urltogo);
		exit;
	} else {
		// Unlink shared risk KO
		if ( ! empty($object->errors)) setEventMessages(null, $object->errors, 'errors');
		else setEventMessages($object->error, null, 'errors');
	}
}
